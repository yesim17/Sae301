<?php
// model/personnel.php
// Profils du personnel. Aucune fonction ne supprime de profil : la désactivation conserve l'historique.

require_once __DIR__ . '/journal.php';

/**
 * Statuts du laboratoire, tels que le sujet les liste (§3, acteur « Personnel »).
 * Un profil existant garde son statut actuel même s'il n'est pas dans cette liste
 * (voir statutsProposes() dans controller/personnel.php).
 */
const STATUTS_PERSONNEL = [
    'Doctorant',
    'Post-doctorant',
    'Chargé de recherche',
    'Directeur de recherche',
    'Professeur des universités',
    'Maître de conférences',
    'Titulaire de chaire',
    'Ingénieur de recherche',
    "Ingénieur d'études",
    'Technicien',
];

function listerPersonnels(PDO $pdo): array
{
    return $pdo->query(
        "SELECT p.id, p.nom, p.nom_usage, p.prenom, p.statut, p.identifiant_scientifique, p.est_actif,
                s.nom AS structure_nom,
                COALESCE(string_agg(r.libelle, ', '), '') AS roles
         FROM personnel p
         LEFT JOIN structure s ON s.id = p.structure_id
         LEFT JOIN personnel_role pr ON pr.personnel_id = p.id
         LEFT JOIN role r ON r.id = pr.role_id
         GROUP BY p.id, s.nom
         ORDER BY p.est_actif DESC, LOWER(p.nom), LOWER(p.prenom)"
    )->fetchAll();
}

/** Personnels actifs pour les listes déroulantes, en excluant éventuellement une personne. */
function personnelsActifs(PDO $pdo, int $sauf = 0): array
{
    $requete = $pdo->prepare(
        'SELECT id, nom, nom_usage, prenom, identifiant_scientifique
         FROM personnel WHERE est_actif AND id <> :sauf
         ORDER BY LOWER(nom), LOWER(prenom)'
    );
    $requete->execute(['sauf' => $sauf]);
    return $requete->fetchAll();
}

function trouverPersonnel(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare('SELECT * FROM personnel WHERE id = :id');
    $requete->execute(['id' => $id]);
    $personnel = $requete->fetch();

    if (!$personnel) {
        return null;
    }

    // Charger les rôles titulaires
    $reqRoles = $pdo->prepare('
        SELECT r.code 
        FROM role r 
        JOIN personnel_role pr ON pr.role_id = r.id 
        WHERE pr.personnel_id = :id
    ');
    $reqRoles->execute(['id' => $id]);
    $personnel['roles_titulaires'] = $reqRoles->fetchAll(PDO::FETCH_COLUMN);

    // Charger toutes les permissions associées à ses rôles
    $reqPerms = $pdo->prepare('
        SELECT DISTINCT p.code 
        FROM permission p 
        JOIN role_permission rp ON rp.permission_id = p.id 
        JOIN personnel_role pr ON pr.role_id = rp.role_id 
        WHERE pr.personnel_id = :id
    ');
    $reqPerms->execute(['id' => $id]);
    $personnel['permissions'] = $reqPerms->fetchAll(PDO::FETCH_COLUMN);

    return $personnel;
}

/**
 * Cherche les homonymes exacts : même prénom, et même nom ou nom d'usage (sans tenir compte de la casse).
 * Les profils désactivés comptent aussi, car leur historique reste consultable.
 */
function chercherHomonymes(PDO $pdo, string $nom, string $nomUsage, string $prenom, int $sauf = 0): array
{
    $autreNom = $nomUsage !== '' ? $nomUsage : $nom;
    $requete = $pdo->prepare(
        'SELECT id, nom, nom_usage, prenom, identifiant_scientifique
         FROM personnel
         WHERE id <> :sauf
           AND LOWER(prenom) = LOWER(:prenom)
           AND (LOWER(nom) IN (LOWER(:nom1), LOWER(:autre1))
                OR LOWER(nom_usage) IN (LOWER(:nom2), LOWER(:autre2)))'
    );
    $requete->execute([
        'sauf' => $sauf,
        'prenom' => $prenom,
        'nom1' => $nom,
        'autre1' => $autreNom,
        'nom2' => $nom,
        'autre2' => $autreNom,
    ]);
    return $requete->fetchAll();
}

function identifiantDejaPris(PDO $pdo, string $identifiant, int $sauf = 0): bool
{
    $requete = $pdo->prepare(
        'SELECT 1 FROM personnel WHERE identifiant_scientifique = :identifiant AND id <> :sauf'
    );
    $requete->execute(['identifiant' => trim($identifiant), 'sauf' => $sauf]);
    return (bool) $requete->fetchColumn();
}

function colonnesPersonnel(array $d): array
{
    $identifiant = isset($d['identifiant_scientifique']) ? trim($d['identifiant_scientifique']) : '';
    return [
        'nom' => trim($d['nom']),
        'nom_usage' => trim($d['nom_usage']) !== '' ? trim($d['nom_usage']) : null,
        'prenom' => trim($d['prenom']),
        'statut' => trim($d['statut']),
        'identifiant' => $identifiant !== '' ? $identifiant : null,
        'structure' => (int) ($d['structure_id'] ?? 0) !== 0 ? (int) $d['structure_id'] : null,
    ];
}

/**
 * Ouvre une période de statut dans l'historique. Avec $changement, la période encore ouverte
 * (statut actuel) est d'abord clôturée à la date du jour.
 */
function enregistrerStatut(PDO $pdo, int $personnelId, string $nouveauStatut, bool $changement = false): void
{
    if ($changement) {
        cloturerPeriodeEnCours($pdo, 'personnel_statut_historique', $personnelId);
    }

    $requete = $pdo->prepare(
        'INSERT INTO personnel_statut_historique (personnel_id, statut, date_debut)
         VALUES (:personnel, :statut, CURRENT_DATE)
         RETURNING id'
    );
    $requete->execute(['personnel' => $personnelId, 'statut' => $nouveauStatut]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'personnel_statut_historique', ['id' => $id], null);
}

/**
 * Clôture à la date du jour la période encore ouverte (date_fin vide) d'un historique
 * (personnel_statut_historique ou personnel_nom_usage_historique), et l'enregistre dans le journal.
 */
function cloturerPeriodeEnCours(PDO $pdo, string $table, int $personnelId): void
{
    // $table vient du code, jamais de l'utilisateur : on n'accepte que les deux tables d'historique.
    if (!in_array($table, ['personnel_statut_historique', 'personnel_nom_usage_historique'], true)) {
        throw new InvalidArgumentException("Table d'historique inconnue : $table");
    }
    $ouvertes = $pdo->prepare("SELECT id FROM $table WHERE personnel_id = :personnel AND date_fin IS NULL");
    $ouvertes->execute(['personnel' => $personnelId]);
    $cloture = $pdo->prepare("UPDATE $table SET date_fin = CURRENT_DATE WHERE id = :id");
    foreach ($ouvertes->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $avant = ligneJournal($pdo, $table, ['id' => (int) $id]);
        $cloture->execute(['id' => $id]);
        journaliserChangement($pdo, $table, ['id' => (int) $id], $avant);
    }
}

/**
 * Ouvre une période de nom d'usage dans l'historique (null = la personne utilise son nom de naissance).
 * Avec $changement, la période encore ouverte (nom d'usage actuel) est d'abord clôturée à la date du jour :
 * l'ancien nom d'usage n'est jamais effacé.
 */
function enregistrerNomUsage(PDO $pdo, int $personnelId, ?string $nomUsage, bool $changement = false): void
{
    if ($changement) {
        cloturerPeriodeEnCours($pdo, 'personnel_nom_usage_historique', $personnelId);
    }

    $requete = $pdo->prepare(
        'INSERT INTO personnel_nom_usage_historique (personnel_id, nom_usage, date_debut)
         VALUES (:personnel, :nom_usage, CURRENT_DATE)
         RETURNING id'
    );
    $requete->execute(['personnel' => $personnelId, 'nom_usage' => $nomUsage]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'personnel_nom_usage_historique', ['id' => $id], null);
}

/** Périodes de statut d'un profil, de la plus récente à la plus ancienne (date_fin null = en cours). */
function historiqueStatuts(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT statut, date_debut, date_fin FROM personnel_statut_historique
         WHERE personnel_id = :personnel
         ORDER BY date_debut DESC, id DESC'
    );
    $requete->execute(['personnel' => $personnelId]);
    return $requete->fetchAll();
}

/** Périodes de nom d'usage d'un profil, de la plus récente à la plus ancienne (date_fin null = en cours). */
function historiqueNomsUsage(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT nom_usage, date_debut, date_fin FROM personnel_nom_usage_historique
         WHERE personnel_id = :personnel
         ORDER BY date_debut DESC, id DESC'
    );
    $requete->execute(['personnel' => $personnelId]);
    return $requete->fetchAll();
}

// ---------- Quotité de recherche (US-04) ----------

/** Quotité de recherche en cours (période sans date de fin), ou null si elle n'a jamais été saisie. */
function quotiteEnCours(PDO $pdo, int $personnelId): ?array
{
    $requete = $pdo->prepare(
        'SELECT quotite, date_debut FROM personnel_quotite_historique
         WHERE personnel_id = :personnel AND date_fin IS NULL
         ORDER BY date_debut DESC, id DESC
         LIMIT 1'
    );
    $requete->execute(['personnel' => $personnelId]);
    $ligne = $requete->fetch();
    $requete->closeCursor();
    return $ligne ?: null;
}

/**
 * Enregistre la quotité de recherche à partir de sa date d'effet (AAAA-MM-JJ).
 * Si elle change, la période en cours est fermée à la date d'effet et une nouvelle période s'ouvre :
 * l'ancienne valeur reste dans l'historique. Si elle ne change pas, rien n'est écrit.
 * Les contrôles (0 à 100, date obligatoire) sont faits avant, dans validerProfil().
 */
function enregistrerQuotite(PDO $pdo, int $personnelId, int $quotite, string $dateEffet): void
{
    $actuelle = quotiteEnCours($pdo, $personnelId);
    if ($actuelle !== null && (int) $actuelle['quotite'] === $quotite) {
        return;
    }

    // On ferme la période en cours à la date d'effet, en gardant la trace dans le journal.
    $ouvertes = $pdo->prepare(
        'SELECT id FROM personnel_quotite_historique WHERE personnel_id = :personnel AND date_fin IS NULL'
    );
    $ouvertes->execute(['personnel' => $personnelId]);
    $cloture = $pdo->prepare('UPDATE personnel_quotite_historique SET date_fin = :date_effet WHERE id = :id');
    foreach ($ouvertes->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $avant = ligneJournal($pdo, 'personnel_quotite_historique', ['id' => (int) $id]);
        $cloture->execute(['date_effet' => $dateEffet, 'id' => $id]);
        journaliserChangement($pdo, 'personnel_quotite_historique', ['id' => (int) $id], $avant);
    }

    $requete = $pdo->prepare(
        'INSERT INTO personnel_quotite_historique (personnel_id, quotite, date_debut)
         VALUES (:personnel, :quotite, :date_effet)
         RETURNING id'
    );
    $requete->execute(['personnel' => $personnelId, 'quotite' => $quotite, 'date_effet' => $dateEffet]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'personnel_quotite_historique', ['id' => $id], null);
}

/** Périodes de quotité d'un profil, de la plus récente à la plus ancienne (date_fin null = en cours). */
function historiqueQuotites(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT quotite, date_debut, date_fin FROM personnel_quotite_historique
         WHERE personnel_id = :personnel
         ORDER BY date_debut DESC, id DESC'
    );
    $requete->execute(['personnel' => $personnelId]);
    return $requete->fetchAll();
}

/** Mot de passe donné à un nouveau profil. Seul son hachage est enregistré en base. */
const MOT_DE_PASSE_INITIAL = '1234';

function creerPersonnel(PDO $pdo, array $d, array $roleIds): int
{
    $pdo->beginTransaction();

    $requete = $pdo->prepare(
        'INSERT INTO personnel (nom, nom_usage, prenom, statut, identifiant_scientifique, structure_id, password_hash, est_actif)
         VALUES (:nom, :nom_usage, :prenom, :statut, :identifiant, :structure, :password_hash, TRUE)
         RETURNING id'
    );

    $colonnes = colonnesPersonnel($d);
    $colonnes['password_hash'] = password_hash(MOT_DE_PASSE_INITIAL, PASSWORD_DEFAULT);

    $requete->execute($colonnes);
    $id = (int) $requete->fetchColumn();
    // On libère le résultat avant de valider la transaction (obligatoire avec SQLite, utilisé par les tests).
    $requete->closeCursor();
    journaliserChangement($pdo, 'personnel', ['id' => $id], null);
    // Le profil démarre avec une période ouverte pour son statut et pour son nom d'usage.
    enregistrerStatut($pdo, $id, $colonnes['statut']);
    enregistrerNomUsage($pdo, $id, $colonnes['nom_usage']);
    // La quotité est facultative : elle n'est enregistrée que si elle a été saisie (avec sa date d'effet).
    if (($d['quotite'] ?? null) !== null) {
        enregistrerQuotite($pdo, $id, (int) $d['quotite'], $d['date_effet_quotite']);
    }

    // Si aucun rôle n'a été coché, attribuer le rôle PERSONNEL par défaut
    if (empty($roleIds)) {
        $reqRoleDefaut = $pdo->query("SELECT id FROM role WHERE code = 'PERSONNEL' LIMIT 1");
        $idRolePersonnel = $reqRoleDefaut->fetchColumn();
        $reqRoleDefaut->closeCursor();
        if ($idRolePersonnel) {
            $roleIds = [(int) $idRolePersonnel];
        }
    }

    remplacerRoles($pdo, $id, $roleIds);
    $pdo->commit();

    return $id;
}

/** $roleIds à null laisse les rôles inchangés. */
function modifierPersonnel(PDO $pdo, int $id, array $d, ?array $roleIds): void
{
    $pdo->beginTransaction();

    $ancien = $pdo->prepare('SELECT statut, nom_usage FROM personnel WHERE id = :id');
    $ancien->execute(['id' => $id]);
    $precedent = $ancien->fetch() ?: ['statut' => '', 'nom_usage' => null];
    $ancien->closeCursor();
    $statutPrecedent = (string) $precedent['statut'];
    $nomUsagePrecedent = $precedent['nom_usage'];

    $colonnes = colonnesPersonnel($d);
    $avant = ligneJournal($pdo, 'personnel', ['id' => $id]);
    $requete = $pdo->prepare(
        'UPDATE personnel
         SET nom = :nom, nom_usage = :nom_usage, prenom = :prenom, statut = :statut,
             identifiant_scientifique = :identifiant, structure_id = :structure, mis_a_jour_le = NOW()
         WHERE id = :id'
    );
    $requete->execute($colonnes + ['id' => $id]);
    journaliserChangement($pdo, 'personnel', ['id' => $id], $avant);

    // Un changement de statut clôt la période en cours : le gabarit de l'ancien statut reste
    // choisissable pour une période rétroactive qu'il justifie.
    if ($statutPrecedent !== '' && trim($statutPrecedent) !== $colonnes['statut']) {
        enregistrerStatut($pdo, $id, $colonnes['statut'], true);
    }

    // Un changement de nom d'usage clôt la période en cours : l'ancien nom reste dans l'historique.
    // (null et chaîne vide veulent dire la même chose : pas de nom d'usage.)
    if (trim((string) $nomUsagePrecedent) !== (string) $colonnes['nom_usage']) {
        enregistrerNomUsage($pdo, $id, $colonnes['nom_usage'], true);
    }

    // Une nouvelle quotité ferme la période en cours à sa date d'effet (rien n'est écrit si elle est identique).
    if (($d['quotite'] ?? null) !== null) {
        enregistrerQuotite($pdo, $id, (int) $d['quotite'], $d['date_effet_quotite']);
    }

    if ($roleIds !== null) {
        remplacerRoles($pdo, $id, $roleIds);
    }
    $pdo->commit();
}

function definirActivation(PDO $pdo, int $id, bool $actif): void
{
    $avant = ligneJournal($pdo, 'personnel', ['id' => $id]);
    $requete = $pdo->prepare(
        'UPDATE personnel SET est_actif = :actif, mis_a_jour_le = NOW() WHERE id = :id'
    );
    $requete->execute(['actif' => $actif ? 'true' : 'false', 'id' => $id]);
    journaliserChangement($pdo, 'personnel', ['id' => $id], $avant);
}

function rolesDuPersonnel(PDO $pdo, int $id): array
{
    $requete = $pdo->prepare('SELECT role_id FROM personnel_role WHERE personnel_id = :id');
    $requete->execute(['id' => $id]);
    return array_map('intval', $requete->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Donne exactement les rôles $roleIds au profil. Seuls les rôles retirés sont supprimés et seuls
 * les nouveaux sont ajoutés : le journal ne montre que les vrais changements.
 */
function remplacerRoles(PDO $pdo, int $id, array $roleIds): void
{
    $voulus = array_unique(array_map('intval', $roleIds));
    $actuels = rolesDuPersonnel($pdo, $id);

    $suppression = $pdo->prepare('DELETE FROM personnel_role WHERE personnel_id = :id AND role_id = :role');
    foreach (array_diff($actuels, $voulus) as $roleId) {
        $cle = ['personnel_id' => $id, 'role_id' => $roleId];
        $avant = ligneJournal($pdo, 'personnel_role', $cle);
        $suppression->execute(['id' => $id, 'role' => $roleId]);
        journaliserChangement($pdo, 'personnel_role', $cle, $avant);
    }
    $insertion = $pdo->prepare('INSERT INTO personnel_role (personnel_id, role_id) VALUES (:id, :role)');
    foreach (array_diff($voulus, $actuels) as $roleId) {
        $insertion->execute(['id' => $id, 'role' => $roleId]);
        journaliserChangement($pdo, 'personnel_role', ['personnel_id' => $id, 'role_id' => $roleId], null);
    }
}

/** Les droits ne sont pas chargés ici : ils le sont à chaque requête par chargerUtilisateur(). */
function compteParIdentifiant(PDO $pdo, string $identifiant): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, est_actif, password_hash FROM personnel
         WHERE LOWER(TRIM(identifiant_scientifique)) = LOWER(TRIM(:identifiant))
         ORDER BY id LIMIT 1'
    );
    $requete->execute(['identifiant' => $identifiant]);
    return $requete->fetch() ?: null;
}

/**
 * Remplace le hachage d'un mot de passe (mise à niveau d'un ancien algorithme ou d'un coût trop faible).
 * Pas d'entrée dans le journal : le hachage n'y est jamais recopié, il n'y aurait donc rien à montrer.
 */
function remplacerHashMotDePasse(PDO $pdo, int $id, string $hash): void
{
    $requete = $pdo->prepare('UPDATE personnel SET password_hash = :hash WHERE id = :id');
    $requete->execute(['hash' => $hash, 'id' => $id]);
}