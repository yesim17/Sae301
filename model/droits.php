<?php
// model/droits.php
// Grille de permissions (rôles x permissions) et délégations temporaires.

require_once __DIR__ . '/journal.php';

/**
 * Règle fixe, qui ne dépend pas de la grille : le titulaire de l'un de ces rôles (gestionnaire RH)
 * n'accède jamais au contenu scientifique des activités, même s'il détient un autre rôle
 * ou reçoit une délégation qui le permettrait.
 */
const ROLES_SANS_CONTENU_SCIENTIFIQUE = ['RESPONSABLE_RH'];

/**
 * Permissions qui ouvrent l'accès au contenu scientifique des activités.
 * Le journal en fait partie : il conserve les anciennes valeurs des activités.
 */
const PERMISSIONS_SCIENTIFIQUES = ['ACTIVITE_COMPARE', 'JOURNAL_VIEW'];

/** Message affiché au gestionnaire RH quand une page lui montrerait le contenu scientifique d'une activité. */
function messageContenuScientifiqueRefuse(): string
{
    return "Accès refusé : le gestionnaire RH n'a jamais accès au contenu scientifique des activités.";
}

/**
 * Structure dont la personne peut consulter les activités collectives (page détail d'une activité).
 * Renvoie null pour le gestionnaire RH : il ne voit alors que les activités qu'il a lui-même
 * déclarées ou auxquelles il participe, jamais celles de ses collègues.
 */
function structureConsultable(array $utilisateur): ?int
{
    if (!$utilisateur['acces_scientifique'] || $utilisateur['structure_id'] === null) {
        return null;
    }
    return (int) $utilisateur['structure_id'];
}

/** Vrai si la case de la grille est interdite par la règle ci-dessus (elle ne peut pas être cochée). */
function caseInterdite(string $codeRole, string $codePermission): bool
{
    return in_array($codeRole, ROLES_SANS_CONTENU_SCIENTIFIQUE, true)
        && in_array($codePermission, PERMISSIONS_SCIENTIFIQUES, true);
}

/**
 * Applique la règle du contenu scientifique aux droits calculés d'une personne.
 * Ajoute la clé 'acces_scientifique' et retire les permissions scientifiques si besoin.
 */
function appliquerRegleScientifique(array $personnel): array
{
    $personnel['acces_scientifique'] = !array_intersect($personnel['roles_titulaires'], ROLES_SANS_CONTENU_SCIENTIFIQUE);
    if (!$personnel['acces_scientifique']) {
        $personnel['permissions'] = array_values(array_diff($personnel['permissions'], PERMISSIONS_SCIENTIFIQUES));
    }
    return $personnel;
}

/**
 * Message affiché quand une page est refusée : il nomme le droit manquant et indique quoi faire.
 * $droit suit le format de config/routes.php.
 */
function messageRefus(PDO $pdo, string $droit): string
{
    if (strpos($droit, 'titulaire:') === 0) {
        $code = substr($droit, strlen('titulaire:'));
        $requete = $pdo->prepare('SELECT libelle FROM role WHERE code = :code');
        $requete->execute(['code' => $code]);
        $libelle = $requete->fetchColumn() ?: $code;
        return "Accès refusé : cette page est réservée aux titulaires du rôle « $libelle ». "
            . 'Un rôle reçu par délégation ne suffit pas.';
    }

    $requete = $pdo->prepare('SELECT libelle FROM permission WHERE code = :code');
    $requete->execute(['code' => $droit]);
    $libelle = $requete->fetchColumn() ?: $droit;

    $utilisateur = moi();
    if (in_array($droit, PERMISSIONS_SCIENTIFIQUES, true) && $utilisateur !== null && !$utilisateur['acces_scientifique']) {
        return rtrim(messageContenuScientifiqueRefuse(), '.') . " (permission « $libelle »).";
    }
    return "Action refusée : la matrice des droits n'accorde pas la permission « $libelle » à votre rôle. "
        . "Demandez-la à un administrateur fonctionnel, ou une délégation à un collègue qui la détient.";
}

/**
 * Charge un personnel actif avec ses droits effectifs : ceux de ses rôles,
 * plus ceux des délégations en cours, plus le rôle Responsable s'il a une responsabilité en cours (US-04).
 * Renvoie null si le profil est absent ou désactivé.
 *
 * Une délégation ne compte que si le donneur est actif et détient encore le rôle.
 * La règle du contenu scientifique est appliquée en dernier : aucune source de droits n'y échappe.
 */
function chargerUtilisateur(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, nom, nom_usage, prenom, statut, structure_id
         FROM personnel WHERE id = :id AND est_actif'
    );
    $requete->execute(['id' => $id]);
    $personnel = $requete->fetch();
    if (!$personnel) {
        return null;
    }

    $requete = $pdo->prepare(
        "SELECT r.code AS role, p.code AS permission, re.titulaire
         FROM (
             SELECT role_id, TRUE AS titulaire
             FROM personnel_role WHERE personnel_id = :id1
             UNION ALL
             SELECT d.role_id, FALSE
             FROM delegation_droit d
             JOIN personnel donneur ON donneur.id = d.donneur_ordre_id AND donneur.est_actif
             JOIN personnel_role pr ON pr.personnel_id = d.donneur_ordre_id AND pr.role_id = d.role_id
             WHERE d.delegataire_id = :id2 AND d.est_actif
               AND NOW() >= d.date_debut AND NOW() < d.date_fin
             UNION ALL
             SELECT ro.id, TRUE
             FROM responsabilite resp
             JOIN role ro ON ro.code = 'RESPONSABLE'
             WHERE resp.personnel_id = :id3
               AND resp.date_debut <= :jour1 AND (resp.date_fin IS NULL OR resp.date_fin >= :jour2)
         ) re
         JOIN role r ON r.id = re.role_id
         LEFT JOIN role_permission rp ON rp.role_id = re.role_id
         LEFT JOIN permission p ON p.id = rp.permission_id"
    );
    // Troisième source de droits (US-04) : une responsabilité en cours donne le rôle Responsable.
    // Il disparaît tout seul le lendemain de la fin du mandat : rien à effacer.
    $jour = date('Y-m-d');
    $requete->execute(['id1' => $id, 'id2' => $id, 'id3' => $id, 'jour1' => $jour, 'jour2' => $jour]);

    $personnel['roles_titulaires'] = [];
    $personnel['permissions'] = [];
    foreach ($requete as $ligne) {
        if ($ligne['titulaire'] && !in_array($ligne['role'], $personnel['roles_titulaires'], true)) {
            $personnel['roles_titulaires'][] = $ligne['role'];
        }
        if ($ligne['permission'] !== null && !in_array($ligne['permission'], $personnel['permissions'], true)) {
            $personnel['permissions'][] = $ligne['permission'];
        }
    }
    return appliquerRegleScientifique($personnel);
}

// ---------- Grille de permissions ----------

function permissions(PDO $pdo): array
{
    return $pdo->query('SELECT id, code, libelle FROM permission ORDER BY libelle')->fetchAll();
}

/**
 * Renvoie les cases cochées de la grille, sous la forme ['idRole-idPermission' => true].
 * Une case interdite n'est jamais renvoyée, même si elle a été insérée directement en base.
 */
function casesGrille(PDO $pdo): array
{
    $cases = [];
    $lignes = $pdo->query(
        'SELECT rp.role_id, rp.permission_id, r.code AS role, p.code AS permission
         FROM role_permission rp
         JOIN role r ON r.id = rp.role_id
         JOIN permission p ON p.id = rp.permission_id'
    );
    foreach ($lignes as $ligne) {
        if (!caseInterdite($ligne['role'], $ligne['permission'])) {
            $cases[$ligne['role_id'] . '-' . $ligne['permission_id']] = true;
        }
    }
    return $cases;
}

/**
 * Remplace la grille. $cases est une liste de couples [idRole, idPermission] déjà vérifiés.
 * Seules les cases réellement décochées sont supprimées et seules les nouvelles sont ajoutées :
 * le journal montre ainsi exactement ce qui a changé, et non toute la grille à chaque enregistrement.
 */
function enregistrerGrille(PDO $pdo, array $cases): void
{
    $voulues = [];
    foreach ($cases as [$role, $permission]) {
        $voulues[(int) $role . '-' . (int) $permission] = [(int) $role, (int) $permission];
    }

    $pdo->beginTransaction();
    $existantes = [];
    foreach ($pdo->query('SELECT role_id, permission_id FROM role_permission') as $ligne) {
        $existantes[(int) $ligne['role_id'] . '-' . (int) $ligne['permission_id']] = [(int) $ligne['role_id'], (int) $ligne['permission_id']];
    }

    $suppression = $pdo->prepare('DELETE FROM role_permission WHERE role_id = :role AND permission_id = :permission');
    foreach (array_diff_key($existantes, $voulues) as [$role, $permission]) {
        $cle = ['role_id' => $role, 'permission_id' => $permission];
        $avant = ligneJournal($pdo, 'role_permission', $cle);
        $suppression->execute(['role' => $role, 'permission' => $permission]);
        journaliserChangement($pdo, 'role_permission', $cle, $avant);
    }
    $insertion = $pdo->prepare('INSERT INTO role_permission (role_id, permission_id) VALUES (:role, :permission)');
    foreach (array_diff_key($voulues, $existantes) as [$role, $permission]) {
        $insertion->execute(['role' => $role, 'permission' => $permission]);
        journaliserChangement($pdo, 'role_permission', ['role_id' => $role, 'permission_id' => $permission], null);
    }
    $pdo->commit();
}

// ---------- Délégations ----------

/** Révocation automatique : toute délégation dont la date de fin est passée devient inactive. */
function revoquerDelegationsEchues(PDO $pdo): void
{
    // On repère d'abord les délégations concernées, pour garder leur valeur avant la modification dans le journal.
    $echues = $pdo->query('SELECT id FROM delegation_droit WHERE est_actif = TRUE AND date_fin <= NOW()')
        ->fetchAll(PDO::FETCH_COLUMN);
    $revocation = $pdo->prepare('UPDATE delegation_droit SET est_actif = FALSE WHERE id = :id');
    foreach ($echues as $id) {
        $avant = ligneJournal($pdo, 'delegation_droit', ['id' => (int) $id]);
        $revocation->execute(['id' => $id]);
        journaliserChangement($pdo, 'delegation_droit', ['id' => (int) $id], $avant);
    }
}

/** Rôles détenus en propre : ce sont les seuls que l'on peut déléguer. */
function rolesDelegables(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT r.id, r.code, r.libelle
         FROM personnel_role pr JOIN role r ON r.id = pr.role_id
         WHERE pr.personnel_id = :id ORDER BY r.libelle'
    );
    $requete->execute(['id' => $personnelId]);
    return $requete->fetchAll();
}

function creerDelegation(PDO $pdo, int $donneur, int $delegataire, int $role, string $debut, string $fin): void
{
    $requete = $pdo->prepare(
        'INSERT INTO delegation_droit (donneur_ordre_id, delegataire_id, role_id, date_debut, date_fin)
         VALUES (:donneur, :delegataire, :role, :debut, :fin)
         RETURNING id'
    );
    $requete->execute([
        'donneur' => $donneur,
        'delegataire' => $delegataire,
        'role' => $role,
        'debut' => $debut,
        'fin' => $fin,
    ]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'delegation_droit', ['id' => $id], null);
}

/** Délégations d'une personne. $colonne vaut 'donneur_ordre_id' ou 'delegataire_id'. */
function delegationsDe(PDO $pdo, string $colonne, int $personnelId): array
{
    $colonne = $colonne === 'donneur_ordre_id' ? 'donneur_ordre_id' : 'delegataire_id';
    $requete = $pdo->prepare(
        "SELECT d.id, d.date_debut, d.date_fin, d.est_actif, r.libelle AS role,
                dn.prenom AS donneur_prenom, dn.nom AS donneur_nom, dn.nom_usage AS donneur_nom_usage,
                dl.prenom AS delegataire_prenom, dl.nom AS delegataire_nom, dl.nom_usage AS delegataire_nom_usage,
                CASE WHEN d.est_actif AND NOW() < d.date_debut THEN 'À venir'
                     WHEN d.est_actif THEN 'En cours'
                     WHEN d.date_fin <= NOW() THEN 'Expirée'
                     ELSE 'Révoquée' END AS etat
         FROM delegation_droit d
         JOIN role r ON r.id = d.role_id
         JOIN personnel dn ON dn.id = d.donneur_ordre_id
         JOIN personnel dl ON dl.id = d.delegataire_id
         WHERE d.$colonne = :id
         ORDER BY d.est_actif DESC, d.date_fin DESC"
    );
    $requete->execute(['id' => $personnelId]);
    return $requete->fetchAll();
}

/** Seul le donneur peut révoquer sa délégation. Renvoie false si rien n'a été révoqué. */
function revoquerDelegation(PDO $pdo, int $id, int $donneur): bool
{
    $avant = ligneJournal($pdo, 'delegation_droit', ['id' => $id]);
    $requete = $pdo->prepare(
        'UPDATE delegation_droit SET est_actif = FALSE
         WHERE id = :id AND donneur_ordre_id = :donneur AND est_actif = TRUE'
    );
    $requete->execute(['id' => $id, 'donneur' => $donneur]);
    if ($requete->rowCount() === 0) {
        return false;
    }
    journaliserChangement($pdo, 'delegation_droit', ['id' => $id], $avant);
    return true;
}
