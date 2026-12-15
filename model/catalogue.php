<?php
// model/catalogue.php
// US-23 : catalogue d'activités paramétrable par l'administrateur fonctionnel.
//
// - les catégories et les types d'activité se créent et se modifient depuis l'application ;
// - un type déjà utilisé ne se supprime pas, il se désactive ;
// - l'administrateur peut ajouter des champs à un type (table type_activite_champ), en plus des champs de base
//   du code (CHAMPS_PAR_TYPE). Un champ a une date d'effet : un champ obligatoire ne s'impose qu'aux déclarations
//   créées à partir de cette date, donc les déclarations déjà enregistrées restent valides ;
// - chaque modification d'un type ou de ses champs crée une nouvelle version (table catalogue_version), et les
//   anciennes versions restent consultables.

require_once __DIR__ . '/activite.php';
require_once __DIR__ . '/journal.php';

/** Formats possibles pour un champ ajouté (mêmes valeurs que CHAMPS_PAR_TYPE). */
const FORMATS_CHAMP = [
    'texte'  => 'Texte',
    'nombre' => 'Nombre positif',
    'date'   => 'Date',
];

/**
 * Tables qui pointent vers un type d'activité : tant qu'une ligne s'y trouve, le type est « utilisé »
 * (nom de la table, nom de la colonne). Ces noms sont écrits ici, jamais reçus d'un formulaire.
 */
const REFERENCES_TYPE_ACTIVITE = [
    ['activite', 'type_activite_id'],
    ['fusion_activite', 'type_activite_id'],
    ['import_ligne', 'type_activite_id'],
    ['import_ligne', 'ancien_type_activite_id'],
];

/** Une valeur booléenne lue en base (true avec PostgreSQL, 1 avec SQLite) devient un vrai booléen. */
function versBooleen($valeur): bool
{
    return $valeur === true || $valeur === 1 || $valeur === '1' || $valeur === 't' || $valeur === 'true';
}

/** Date et heure du moment, au format de la base. $maintenant permet de fixer l'heure dans les tests. */
function horodatage(?string $maintenant = null): string
{
    return $maintenant ?? date('Y-m-d H:i:s');
}

/** Exécute $travail dans une transaction (ou dans celle qui est déjà ouverte). */
function dansTransaction(PDO $pdo, callable $travail)
{
    if ($pdo->inTransaction()) {
        return $travail();
    }
    $pdo->beginTransaction();
    try {
        $resultat = $travail();
        $pdo->commit();
        return $resultat;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// ---------- Catégories ----------

function categoriesCatalogue(PDO $pdo): array
{
    return $pdo->query('SELECT id, libelle, ordre, est_active FROM categorie_activite ORDER BY ordre, libelle')->fetchAll();
}

function categorieParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare('SELECT id, libelle, ordre, est_active FROM categorie_activite WHERE id = :id');
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

/** Contrôle le nom d'une catégorie. Renvoie le message d'erreur, ou null. */
function erreurCategorie(PDO $pdo, string $libelle, int $id): ?string
{
    if ($libelle === '') {
        return 'Le nom de la catégorie est obligatoire.';
    }
    if (tropLong($libelle, 50)) {
        return 'Le nom de la catégorie ne doit pas dépasser 50 caractères.';
    }
    $requete = $pdo->prepare('SELECT COUNT(*) FROM categorie_activite WHERE LOWER(libelle) = LOWER(:libelle) AND id <> :id');
    $requete->execute(['libelle' => $libelle, 'id' => $id]);
    if ((int) $requete->fetchColumn() > 0) {
        return 'Une catégorie porte déjà ce nom.';
    }
    return null;
}

/**
 * Crée une catégorie ($id = 0) ou modifie son nom et son état. Renvoie le message d'erreur, ou null si c'est fait.
 * Renommer une catégorie renomme aussi celle des types qui l'utilisent (clé étrangère ON UPDATE CASCADE).
 */
function enregistrerCategorie(PDO $pdo, int $id, string $libelle, bool $active): ?string
{
    $libelle = trim($libelle);
    $erreur = erreurCategorie($pdo, $libelle, $id);
    if ($erreur !== null) {
        return $erreur;
    }

    if ($id === 0) {
        return dansTransaction($pdo, function () use ($pdo, $libelle): ?string {
            $ordre = (int) $pdo->query('SELECT COALESCE(MAX(ordre), 0) + 1 FROM categorie_activite')->fetchColumn();
            $requete = $pdo->prepare(
                'INSERT INTO categorie_activite (libelle, ordre, est_active) VALUES (:libelle, :ordre, TRUE) RETURNING id'
            );
            $requete->execute(['libelle' => $libelle, 'ordre' => $ordre]);
            $nouvelId = (int) $requete->fetchColumn();
            $requete->closeCursor();
            journaliserChangement($pdo, 'categorie_activite', ['id' => $nouvelId], null);
            return null;
        });
    }

    $avant = ligneJournal($pdo, 'categorie_activite', ['id' => $id]);
    if ($avant === null) {
        return "Cette catégorie n'existe pas.";
    }
    return dansTransaction($pdo, function () use ($pdo, $id, $libelle, $active, $avant): ?string {
        $requete = $pdo->prepare('UPDATE categorie_activite SET libelle = :libelle, est_active = :active WHERE id = :id');
        $requete->execute(['libelle' => $libelle, 'active' => $active ? 1 : 0, 'id' => $id]);
        journaliserChangement($pdo, 'categorie_activite', ['id' => $id], $avant);
        return null;
    });
}

// ---------- Types d'activité ----------

/** Tous les types, actifs ou non, dans l'ordre des catégories, avec le nombre d'activités qui les utilisent. */
function typesCatalogue(PDO $pdo): array
{
    return $pdo->query(
        'SELECT t.id, t.code, t.libelle, t.description, t.est_collectif, t.categorie, t.est_actif, t.version,
                (SELECT COUNT(*) FROM activite a WHERE a.type_activite_id = t.id) AS nb_activites
         FROM type_activite t
         LEFT JOIN categorie_activite c ON c.libelle = t.categorie
         ORDER BY c.ordre, t.categorie, t.libelle'
    )->fetchAll();
}

function typeParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, code, libelle, description, est_collectif, categorie, est_actif, version FROM type_activite WHERE id = :id'
    );
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

/**
 * Contrôle les valeurs saisies pour un type. $existant est le type modifié (null pour une création).
 * Renvoie les erreurs, une par champ du formulaire.
 */
function erreursType(PDO $pdo, array $v, ?array $existant): array
{
    $erreurs = [];

    if ($existant === null) {
        if ($v['code'] === '') {
            $erreurs['code'] = 'Le code est obligatoire.';
        } elseif (preg_match('/^[A-Z][A-Z0-9_]{1,49}$/', $v['code']) !== 1) {
            $erreurs['code'] = 'Le code doit commencer par une lettre majuscule et ne contenir que des majuscules, '
                . 'des chiffres et des tirets bas (2 à 50 caractères).';
        } else {
            $requete = $pdo->prepare('SELECT COUNT(*) FROM type_activite WHERE code = :code');
            $requete->execute(['code' => $v['code']]);
            if ((int) $requete->fetchColumn() > 0) {
                $erreurs['code'] = 'Ce code est déjà utilisé par un autre type.';
            }
        }
    }

    if ($v['libelle'] === '') {
        $erreurs['libelle'] = 'Le nom du type est obligatoire.';
    } elseif (tropLong($v['libelle'], 255)) {
        $erreurs['libelle'] = 'Le nom du type ne doit pas dépasser 255 caractères.';
    }
    if (tropLong($v['description'], 1000)) {
        $erreurs['description'] = 'La description ne doit pas dépasser 1000 caractères.';
    }

    $requete = $pdo->prepare('SELECT est_active FROM categorie_activite WHERE libelle = :libelle');
    $requete->execute(['libelle' => $v['categorie']]);
    $categorie = $requete->fetch();
    $categorieInchangee = $existant !== null && $existant['categorie'] === $v['categorie'];
    if ($categorie === false) {
        $erreurs['categorie'] = 'Choisissez une catégorie de la liste.';
    } elseif (!versBooleen($categorie['est_active']) && !$categorieInchangee) {
        $erreurs['categorie'] = 'Cette catégorie est désactivée : choisissez-en une autre.';
    }
    return $erreurs;
}

/** Copie d'un type et de ses champs ajoutés, telle qu'elle est gardée dans une version du catalogue. */
function instantaneType(PDO $pdo, int $typeId): array
{
    $type = typeParId($pdo, $typeId);
    $champs = [];
    foreach (champsAjoutesDuType($pdo, $typeId) as $champ) {
        $champs[] = [
            'nom' => $champ['nom'],
            'libelle' => $champ['libelle'],
            'format' => $champ['format'],
            'obligatoire' => versBooleen($champ['obligatoire']),
            'ordre' => (int) $champ['ordre'],
            'date_effet' => (string) $champ['date_effet'],
            'est_actif' => versBooleen($champ['est_actif']),
        ];
    }
    return [
        'code' => $type['code'],
        'libelle' => $type['libelle'],
        'description' => $type['description'],
        'categorie' => $type['categorie'],
        'est_collectif' => versBooleen($type['est_collectif']),
        'est_actif' => versBooleen($type['est_actif']),
        'champs' => $champs,
    ];
}

/**
 * Enregistre une version du type : sa copie actuelle, avec le motif de la modification.
 * $incrementer = false pour la toute première version (la colonne version vaut déjà 1).
 * Renvoie le numéro de la version.
 */
function consignerVersionType(PDO $pdo, int $typeId, string $motif, bool $incrementer = true, ?string $maintenant = null): int
{
    if ($incrementer) {
        $requete = $pdo->prepare('UPDATE type_activite SET version = version + 1 WHERE id = :id');
        $requete->execute(['id' => $typeId]);
    }
    $requete = $pdo->prepare('SELECT version FROM type_activite WHERE id = :id');
    $requete->execute(['id' => $typeId]);
    $numero = (int) $requete->fetchColumn();

    $requete = $pdo->prepare(
        'INSERT INTO catalogue_version (type_activite_id, numero, contenu, motif, auteur_id, cree_le)
         VALUES (:type, :numero, :contenu, :motif, :auteur, :date)'
    );
    $requete->execute([
        'type' => $typeId,
        'numero' => $numero,
        'contenu' => json_encode(instantaneType($pdo, $typeId), JSON_UNESCAPED_UNICODE),
        'motif' => $motif,
        'auteur' => auteurJournal(),
        'date' => horodatage($maintenant),
    ]);
    return $numero;
}

/** Crée un type d'activité (version 1). Les valeurs ont déjà été contrôlées par erreursType(). Renvoie son id. */
function creerTypeActivite(PDO $pdo, array $v, ?string $maintenant = null): int
{
    return dansTransaction($pdo, function () use ($pdo, $v, $maintenant): int {
        $requete = $pdo->prepare(
            'INSERT INTO type_activite (code, libelle, description, est_collectif, categorie, est_actif, version)
             VALUES (:code, :libelle, :description, :collectif, :categorie, TRUE, 1)
             RETURNING id'
        );
        $requete->execute([
            'code' => $v['code'],
            'libelle' => $v['libelle'],
            'description' => $v['description'] !== '' ? $v['description'] : null,
            'collectif' => $v['est_collectif'] ? 1 : 0,
            'categorie' => $v['categorie'],
        ]);
        $id = (int) $requete->fetchColumn();
        $requete->closeCursor();
        journaliserChangement($pdo, 'type_activite', ['id' => $id], null);
        consignerVersionType($pdo, $id, "Création du type", false, $maintenant);
        return $id;
    });
}

/**
 * Modifie un type (nom, description, catégorie, collectif). Une nouvelle version est créée seulement si
 * quelque chose a changé. Renvoie le numéro de la version créée, ou null si rien n'a changé.
 */
function modifierTypeActivite(PDO $pdo, int $id, array $v, string $motif, ?string $maintenant = null): ?int
{
    $avant = ligneJournal($pdo, 'type_activite', ['id' => $id]);
    $type = typeParId($pdo, $id);
    if ($avant === null || $type === null) {
        throw new InvalidArgumentException("Ce type d'activité n'existe pas.");
    }
    $description = $v['description'] !== '' ? $v['description'] : null;
    $change = $type['libelle'] !== $v['libelle']
        || (string) $type['description'] !== (string) $description
        || $type['categorie'] !== $v['categorie']
        || versBooleen($type['est_collectif']) !== (bool) $v['est_collectif'];
    if (!$change) {
        return null;
    }

    return dansTransaction($pdo, function () use ($pdo, $id, $v, $description, $avant, $motif, $maintenant): int {
        $requete = $pdo->prepare(
            'UPDATE type_activite SET libelle = :libelle, description = :description,
                                      categorie = :categorie, est_collectif = :collectif
             WHERE id = :id'
        );
        $requete->execute([
            'libelle' => $v['libelle'], 'description' => $description, 'categorie' => $v['categorie'],
            'collectif' => $v['est_collectif'] ? 1 : 0, 'id' => $id,
        ]);
        journaliserChangement($pdo, 'type_activite', ['id' => $id], $avant);
        return consignerVersionType($pdo, $id, $motif !== '' ? $motif : 'Modification du type', true, $maintenant);
    });
}

/** Nombre d'enregistrements (activités, fusions, lignes d'import) qui utilisent ce type. */
function usagesTypeActivite(PDO $pdo, int $id): int
{
    $total = 0;
    foreach (REFERENCES_TYPE_ACTIVITE as [$table, $colonne]) {
        $requete = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE $colonne = :id");
        $requete->execute(['id' => $id]);
        $total += (int) $requete->fetchColumn();
    }
    return $total;
}

/**
 * Supprime un type qui n'a jamais servi. Un type déjà utilisé n'est pas supprimé : seule la désactivation
 * est possible. Renvoie le message d'erreur, ou null si le type est supprimé.
 */
function supprimerTypeActivite(PDO $pdo, int $id): ?string
{
    $avant = ligneJournal($pdo, 'type_activite', ['id' => $id]);
    if ($avant === null) {
        return "Ce type d'activité n'existe pas.";
    }
    $usages = usagesTypeActivite($pdo, $id);
    if ($usages > 0) {
        return "Ce type est déjà utilisé ($usages enregistrement" . ($usages > 1 ? 's' : '')
            . ") : il ne peut pas être supprimé, seulement désactivé. Les déclarations existantes gardent leur type.";
    }

    return dansTransaction($pdo, function () use ($pdo, $id, $avant): ?string {
        foreach (champsAjoutesDuType($pdo, $id) as $champ) {
            $champAvant = ligneJournal($pdo, 'type_activite_champ', ['id' => (int) $champ['id']]);
            $requete = $pdo->prepare('DELETE FROM type_activite_champ WHERE id = :id');
            $requete->execute(['id' => (int) $champ['id']]);
            journaliserChangement($pdo, 'type_activite_champ', ['id' => (int) $champ['id']], $champAvant);
        }
        $requete = $pdo->prepare('DELETE FROM catalogue_version WHERE type_activite_id = :id');
        $requete->execute(['id' => $id]);
        $requete = $pdo->prepare('DELETE FROM type_activite WHERE id = :id');
        $requete->execute(['id' => $id]);
        journaliserChangement($pdo, 'type_activite', ['id' => $id], $avant);
        return null;
    });
}

/** Active ou désactive un type (il disparaît du formulaire de déclaration, ses activités restent). */
function changerEtatTypeActivite(PDO $pdo, int $id, bool $actif, ?string $maintenant = null): ?string
{
    $avant = ligneJournal($pdo, 'type_activite', ['id' => $id]);
    if ($avant === null) {
        return "Ce type d'activité n'existe pas.";
    }
    if (versBooleen($avant['est_actif']) === $actif) {
        return null;
    }
    dansTransaction($pdo, function () use ($pdo, $id, $actif, $avant, $maintenant): void {
        $requete = $pdo->prepare('UPDATE type_activite SET est_actif = :actif WHERE id = :id');
        $requete->execute(['actif' => $actif ? 1 : 0, 'id' => $id]);
        journaliserChangement($pdo, 'type_activite', ['id' => $id], $avant);
        consignerVersionType($pdo, $id, $actif ? 'Réactivation du type' : 'Désactivation du type', true, $maintenant);
    });
    return null;
}

// ---------- Champs ajoutés aux types ----------

/** Champs ajoutés par l'administrateur à un type (actifs ou non), dans l'ordre d'affichage. */
function champsAjoutesDuType(PDO $pdo, int $typeId): array
{
    $requete = $pdo->prepare(
        'SELECT id, type_activite_id, nom, libelle, format, obligatoire, ordre, date_effet, est_actif
         FROM type_activite_champ WHERE type_activite_id = :type ORDER BY ordre, id'
    );
    $requete->execute(['type' => $typeId]);
    return $requete->fetchAll();
}

/**
 * Ajoute à chaque type de la liste ses champs actifs ajoutés par l'administrateur (clé « champs_admin »).
 * À appeler après typesActivite() : la déclaration d'activité en a besoin pour son formulaire et sa validation.
 */
function chargerChampsCatalogue(PDO $pdo, array $types): array
{
    $parType = [];
    $lignes = $pdo->query(
        'SELECT id, type_activite_id, nom, libelle, format, obligatoire, ordre, date_effet, est_actif
         FROM type_activite_champ WHERE est_actif ORDER BY ordre, id'
    );
    foreach ($lignes as $ligne) {
        $parType[(int) $ligne['type_activite_id']][] = $ligne;
    }
    foreach ($types as $i => $type) {
        $types[$i]['champs_admin'] = $parType[(int) $type['id']] ?? [];
    }
    return $types;
}

/** Retire de la liste les types dont la catégorie est désactivée : ils ne sont plus proposés à la déclaration. */
function filtrerCategoriesActives(PDO $pdo, array $types): array
{
    $inactives = [];
    foreach ($pdo->query('SELECT libelle, est_active FROM categorie_activite') as $ligne) {
        if (!versBooleen($ligne['est_active'])) {
            $inactives[$ligne['libelle']] = true;
        }
    }
    return array_values(array_filter($types, fn (array $type): bool => !isset($inactives[$type['categorie'] ?? ''])));
}

/**
 * Champs d'un type pour une déclaration créée à la date donnée (aujourd'hui par défaut) : les champs de base
 * du code, puis les champs ajoutés dont la date d'effet est atteinte. Un champ ajouté plus tard ne s'impose
 * donc pas à une déclaration plus ancienne.
 * Forme : nom => ['libelle' => ..., 'format' => ..., 'obligatoire' => bool].
 */
function champsDuType(?array $type, ?string $dateCreation = null): array
{
    if ($type === null) {
        return [];
    }
    $date = $dateCreation ?? date('Y-m-d');
    $champs = CHAMPS_PAR_TYPE[$type['code'] ?? ''] ?? [];
    foreach ($type['champs_admin'] ?? [] as $champ) {
        if (!versBooleen($champ['est_actif']) || (string) $champ['date_effet'] > $date) {
            continue;
        }
        $champs[$champ['nom']] = [
            'libelle' => $champ['libelle'],
            'format' => $champ['format'],
            'obligatoire' => versBooleen($champ['obligatoire']),
        ];
    }
    return $champs;
}

/**
 * Contrôle les valeurs saisies pour un champ ajouté. $champExistant est le champ modifié (null pour un ajout).
 * Renvoie les erreurs, une par champ du formulaire.
 */
function erreursChamp(PDO $pdo, array $type, array $v, ?array $champExistant): array
{
    $erreurs = [];

    if ($champExistant === null) {
        if (preg_match('/^[a-z][a-z0-9_]{1,39}$/', $v['nom']) !== 1) {
            $erreurs['nom'] = 'Le nom technique doit commencer par une lettre minuscule et ne contenir que des minuscules, '
                . 'des chiffres et des tirets bas (2 à 40 caractères).';
        } elseif (isset((CHAMPS_PAR_TYPE[$type['code']] ?? [])[$v['nom']])) {
            $erreurs['nom'] = 'Ce nom est déjà celui d\'un champ de base de ce type.';
        } else {
            $requete = $pdo->prepare('SELECT COUNT(*) FROM type_activite_champ WHERE type_activite_id = :type AND nom = :nom');
            $requete->execute(['type' => (int) $type['id'], 'nom' => $v['nom']]);
            if ((int) $requete->fetchColumn() > 0) {
                $erreurs['nom'] = 'Ce type a déjà un champ de ce nom.';
            }
        }
    }
    if ($v['libelle'] === '') {
        $erreurs['libelle'] = 'Le libellé est obligatoire.';
    } elseif (tropLong($v['libelle'], 255)) {
        $erreurs['libelle'] = 'Le libellé ne doit pas dépasser 255 caractères.';
    }
    if (!isset(FORMATS_CHAMP[$v['format']])) {
        $erreurs['format'] = 'Choisissez un format dans la liste.';
    }
    if (!dateValide($v['date_effet'])) {
        $erreurs['date_effet'] = "La date d'effet n'est pas valide.";
    }
    if ($v['ordre'] < 0 || $v['ordre'] > 999) {
        $erreurs['ordre'] = "L'ordre doit être compris entre 0 et 999.";
    }
    return $erreurs;
}

/** Ajoute un champ à un type et crée une nouvelle version du type. Renvoie l'id du champ. */
function ajouterChampType(PDO $pdo, int $typeId, array $v, ?string $maintenant = null): int
{
    return dansTransaction($pdo, function () use ($pdo, $typeId, $v, $maintenant): int {
        $requete = $pdo->prepare(
            'INSERT INTO type_activite_champ (type_activite_id, nom, libelle, format, obligatoire, ordre, date_effet, est_actif)
             VALUES (:type, :nom, :libelle, :format, :obligatoire, :ordre, :date, TRUE)
             RETURNING id'
        );
        $requete->execute([
            'type' => $typeId, 'nom' => $v['nom'], 'libelle' => $v['libelle'], 'format' => $v['format'],
            'obligatoire' => $v['obligatoire'] ? 1 : 0, 'ordre' => $v['ordre'], 'date' => $v['date_effet'],
        ]);
        $id = (int) $requete->fetchColumn();
        $requete->closeCursor();
        journaliserChangement($pdo, 'type_activite_champ', ['id' => $id], null);
        consignerVersionType($pdo, $typeId, 'Ajout du champ « ' . $v['libelle'] . ' »', true, $maintenant);
        return $id;
    });
}

function champParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, type_activite_id, nom, libelle, format, obligatoire, ordre, date_effet, est_actif
         FROM type_activite_champ WHERE id = :id'
    );
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

/** Modifie un champ ajouté (le nom technique ne change pas) et crée une nouvelle version du type. */
function modifierChampType(PDO $pdo, int $champId, array $v, ?string $maintenant = null): void
{
    $avant = ligneJournal($pdo, 'type_activite_champ', ['id' => $champId]);
    $champ = champParId($pdo, $champId);
    if ($avant === null || $champ === null) {
        throw new InvalidArgumentException("Ce champ n'existe pas.");
    }
    dansTransaction($pdo, function () use ($pdo, $champId, $champ, $v, $avant, $maintenant): void {
        $requete = $pdo->prepare(
            'UPDATE type_activite_champ
             SET libelle = :libelle, format = :format, obligatoire = :obligatoire, ordre = :ordre, date_effet = :date
             WHERE id = :id'
        );
        $requete->execute([
            'libelle' => $v['libelle'], 'format' => $v['format'], 'obligatoire' => $v['obligatoire'] ? 1 : 0,
            'ordre' => $v['ordre'], 'date' => $v['date_effet'], 'id' => $champId,
        ]);
        journaliserChangement($pdo, 'type_activite_champ', ['id' => $champId], $avant);
        consignerVersionType($pdo, (int) $champ['type_activite_id'], 'Modification du champ « ' . $v['libelle'] . ' »', true, $maintenant);
    });
}

/** Désactive ou réactive un champ ajouté (il n'est jamais supprimé : des descriptions le mentionnent). */
function changerEtatChampType(PDO $pdo, int $champId, bool $actif, ?string $maintenant = null): ?string
{
    $avant = ligneJournal($pdo, 'type_activite_champ', ['id' => $champId]);
    $champ = champParId($pdo, $champId);
    if ($avant === null || $champ === null) {
        return "Ce champ n'existe pas.";
    }
    if (versBooleen($champ['est_actif']) === $actif) {
        return null;
    }
    dansTransaction($pdo, function () use ($pdo, $champId, $champ, $actif, $avant, $maintenant): void {
        $requete = $pdo->prepare('UPDATE type_activite_champ SET est_actif = :actif WHERE id = :id');
        $requete->execute(['actif' => $actif ? 1 : 0, 'id' => $champId]);
        journaliserChangement($pdo, 'type_activite_champ', ['id' => $champId], $avant);
        consignerVersionType(
            $pdo,
            (int) $champ['type_activite_id'],
            ($actif ? 'Réactivation' : 'Désactivation') . ' du champ « ' . $champ['libelle'] . ' »',
            true,
            $maintenant
        );
    });
    return null;
}

// ---------- Versions ----------

/** Versions d'un type, de la plus récente à la plus ancienne, avec leur contenu décodé (clé « donnees »). */
function versionsType(PDO $pdo, int $typeId): array
{
    $requete = $pdo->prepare(
        'SELECT v.id, v.numero, v.contenu, v.motif, v.auteur_id, v.cree_le, p.nom AS auteur_nom, p.prenom AS auteur_prenom
         FROM catalogue_version v
         LEFT JOIN personnel p ON p.id = v.auteur_id
         WHERE v.type_activite_id = :type
         ORDER BY v.numero DESC'
    );
    $requete->execute(['type' => $typeId]);
    $versions = $requete->fetchAll();
    foreach ($versions as $i => $version) {
        $donnees = json_decode((string) $version['contenu'], true);
        $versions[$i]['donnees'] = is_array($donnees) ? $donnees : [];
    }
    return $versions;
}
