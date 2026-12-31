<?php
// model/catalogue.php
// catalogue des activités modifiable par l'admin fonctionnel
// un type déjà utilisé ne se supprime pas il se désactive
// un champ ajouté compte seulement à partir de sa date d'effet
// chaque modification crée une nouvelle version

require_once __DIR__ . '/activite.php';
require_once __DIR__ . '/journal.php';

// formats possibles pour un champ ajouté
const FORMATS_CHAMP = [
    'texte'  => 'Texte',
    'nombre' => 'Nombre positif',
    'date'   => 'Date',
];

// tables qui utilisent un type d'activité
const REFERENCES_TYPE_ACTIVITE = [
    ['activite', 'type_activite_id'],
    ['fusion_activite', 'type_activite_id'],
    ['import_ligne', 'type_activite_id'],
    ['import_ligne', 'ancien_type_activite_id'],
];

// transforme un booléen de la base en vrai booléen PHP
function versBooleen($valeur): bool
{
    return $valeur === true || $valeur === 1 || $valeur === '1' || $valeur === 't' || $valeur === 'true';
}

// date et heure du moment
// $maintenant sert pour les tests
function horodatage(?string $maintenant = null): string
{
    return $maintenant ?? date('Y-m-d H:i:s');
}

// lance $travail dans une transaction et annule tout en cas d'erreur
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

// catégories

function categoriesCatalogue(PDO $pdo): array
{
    return $pdo->query('SELECT id, libelle, ordre, est_active FROM categorie_activite ORDER BY ordre, libelle')->fetchAll();
}

// une catégorie par son id ou null
function categorieParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare('SELECT id, libelle, ordre, est_active FROM categorie_activite WHERE id = :id');
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

// vérifie le nom d'une catégorie
function erreurCategorie(PDO $pdo, string $libelle, int $id): ?string
{
    if ($libelle === '') {
        return t('catalogue.erreur.categorie_obligatoire');
    }
    if (tropLong($libelle, 50)) {
        return t('catalogue.erreur.categorie_trop_longue');
    }
    $requete = $pdo->prepare('SELECT COUNT(*) FROM categorie_activite WHERE LOWER(libelle) = LOWER(:libelle) AND id <> :id');
    $requete->execute(['libelle' => $libelle, 'id' => $id]);
    if ((int) $requete->fetchColumn() > 0) {
        return t('catalogue.erreur.categorie_existe');
    }
    return null;
}

// crée ou modifie une catégorie
// la renommer renomme aussi celle des types
function enregistrerCategorie(PDO $pdo, int $id, string $libelle, bool $active): ?string
{
    $libelle = trim($libelle);
    $erreur = erreurCategorie($pdo, $libelle, $id);
    if ($erreur !== null) {
        return $erreur;
    }

    // une nouvelle catégorie va à la fin du menu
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
        return t('catalogue.erreur.categorie_inexistante');
    }
    return dansTransaction($pdo, function () use ($pdo, $id, $libelle, $active, $avant): ?string {
        $requete = $pdo->prepare('UPDATE categorie_activite SET libelle = :libelle, est_active = :active WHERE id = :id');
        $requete->execute(['libelle' => $libelle, 'active' => $active ? 1 : 0, 'id' => $id]);
        journaliserChangement($pdo, 'categorie_activite', ['id' => $id], $avant);
        return null;
    });
}

// types d'activité

// tous les types avec le nombre d'activités qui les utilisent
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

// un type par son id ou null
function typeParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, code, libelle, description, est_collectif, categorie, est_actif, version FROM type_activite WHERE id = :id'
    );
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

// vérifie les valeurs d'un type
function erreursType(PDO $pdo, array $v, ?array $existant): array
{
    $erreurs = [];

    // le code en majuscules et pas déjà pris
    if ($existant === null) {
        if ($v['code'] === '') {
            $erreurs['code'] = t('catalogue.erreur.code_obligatoire');
        } elseif (preg_match('/^[A-Z][A-Z0-9_]{1,49}$/', $v['code']) !== 1) {
            $erreurs['code'] = t('catalogue.erreur.code_format');
        } else {
            $requete = $pdo->prepare('SELECT COUNT(*) FROM type_activite WHERE code = :code');
            $requete->execute(['code' => $v['code']]);
            if ((int) $requete->fetchColumn() > 0) {
                $erreurs['code'] = t('catalogue.erreur.code_pris');
            }
        }
    }

    if ($v['libelle'] === '') {
        $erreurs['libelle'] = t('catalogue.erreur.libelle_obligatoire');
    } elseif (tropLong($v['libelle'], 255)) {
        $erreurs['libelle'] = t('catalogue.erreur.libelle_trop_long');
    }
    if (tropLong($v['description'], 1000)) {
        $erreurs['description'] = t('catalogue.erreur.description_trop_longue');
    }

    // la catégorie doit être active sauf si le type l'avait déjà
    $requete = $pdo->prepare('SELECT est_active FROM categorie_activite WHERE libelle = :libelle');
    $requete->execute(['libelle' => $v['categorie']]);
    $categorie = $requete->fetch();
    $categorieInchangee = $existant !== null && $existant['categorie'] === $v['categorie'];
    if ($categorie === false) {
        $erreurs['categorie'] = t('catalogue.erreur.categorie_choisir');
    } elseif (!versBooleen($categorie['est_active']) && !$categorieInchangee) {
        $erreurs['categorie'] = t('catalogue.erreur.categorie_desactivee');
    }
    return $erreurs;
}

// copie d'un type et de ses champs pour une version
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

// enregistre une version du type avec le motif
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

// crée un type en version 1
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

// modifie un type et crée une version seulement si ça a changé
function modifierTypeActivite(PDO $pdo, int $id, array $v, string $motif, ?string $maintenant = null): ?int
{
    $avant = ligneJournal($pdo, 'type_activite', ['id' => $id]);
    $type = typeParId($pdo, $id);
    if ($avant === null || $type === null) {
        throw new InvalidArgumentException(t('catalogue.erreur.type_inexistant'));
    }
    // on regarde si quelque chose a vraiment changé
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

// nombre de fois où le type est utilisé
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

// supprime un type qui n'a jamais servi
function supprimerTypeActivite(PDO $pdo, int $id): ?string
{
    $avant = ligneJournal($pdo, 'type_activite', ['id' => $id]);
    if ($avant === null) {
        return t('catalogue.erreur.type_inexistant');
    }
    $usages = usagesTypeActivite($pdo, $id);
    if ($usages > 0) {
        if ($usages === 1) {
            return t('catalogue.erreur.type_utilise_un');
        }
        return t('catalogue.erreur.type_utilise_plusieurs', ['%n%' => $usages]);
    }

    // d'abord ses champs et ses versions puis le type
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

// active ou désactive un type
function changerEtatTypeActivite(PDO $pdo, int $id, bool $actif, ?string $maintenant = null): ?string
{
    $avant = ligneJournal($pdo, 'type_activite', ['id' => $id]);
    if ($avant === null) {
        return t('catalogue.erreur.type_inexistant');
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

// champs ajoutés aux types

// champs ajoutés à un type dans l'ordre d'affichage
function champsAjoutesDuType(PDO $pdo, int $typeId): array
{
    $requete = $pdo->prepare(
        'SELECT id, type_activite_id, nom, libelle, format, obligatoire, ordre, date_effet, est_actif
         FROM type_activite_champ WHERE type_activite_id = :type ORDER BY ordre, id'
    );
    $requete->execute(['type' => $typeId]);
    return $requete->fetchAll();
}

// ajoute à chaque type ses champs actifs ajoutés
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

// enlève les types dont la catégorie est désactivée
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

// champs d'un type pour une déclaration créée à cette date
function champsDuType(?array $type, ?string $dateCreation = null): array
{
    if ($type === null) {
        return [];
    }
    $date = $dateCreation ?? date('Y-m-d');
    $champs = CHAMPS_PAR_TYPE[$type['code'] ?? ''] ?? [];
    // on saute les champs désactivés ou pas encore en vigueur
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

// vérifie les valeurs d'un champ ajouté
function erreursChamp(PDO $pdo, array $type, array $v, ?array $champExistant): array
{
    $erreurs = [];

    // nom technique en minuscules et pas déjà pris
    if ($champExistant === null) {
        if (preg_match('/^[a-z][a-z0-9_]{1,39}$/', $v['nom']) !== 1) {
            $erreurs['nom'] = t('catalogue.erreur.nom_format');
        } elseif (isset((CHAMPS_PAR_TYPE[$type['code']] ?? [])[$v['nom']])) {
            $erreurs['nom'] = t('catalogue.erreur.nom_champ_base');
        } else {
            $requete = $pdo->prepare('SELECT COUNT(*) FROM type_activite_champ WHERE type_activite_id = :type AND nom = :nom');
            $requete->execute(['type' => (int) $type['id'], 'nom' => $v['nom']]);
            if ((int) $requete->fetchColumn() > 0) {
                $erreurs['nom'] = t('catalogue.erreur.nom_pris');
            }
        }
    }
    if ($v['libelle'] === '') {
        $erreurs['libelle'] = t('catalogue.erreur.libelle_champ_obligatoire');
    } elseif (tropLong($v['libelle'], 255)) {
        $erreurs['libelle'] = t('catalogue.erreur.libelle_champ_trop_long');
    }
    if (!isset(FORMATS_CHAMP[$v['format']])) {
        $erreurs['format'] = t('catalogue.erreur.format_choisir');
    }
    if (!dateValide($v['date_effet'])) {
        $erreurs['date_effet'] = t('catalogue.erreur.date_effet_invalide');
    }
    if ($v['ordre'] < 0 || $v['ordre'] > 999) {
        $erreurs['ordre'] = t('catalogue.erreur.ordre_invalide');
    }
    return $erreurs;
}

// ajoute un champ et crée une version du type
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

// un champ par son id ou null
function champParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, type_activite_id, nom, libelle, format, obligatoire, ordre, date_effet, est_actif
         FROM type_activite_champ WHERE id = :id'
    );
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

// modifie un champ et crée une version du type
function modifierChampType(PDO $pdo, int $champId, array $v, ?string $maintenant = null): void
{
    $avant = ligneJournal($pdo, 'type_activite_champ', ['id' => $champId]);
    $champ = champParId($pdo, $champId);
    if ($avant === null || $champ === null) {
        throw new InvalidArgumentException(t('catalogue.erreur.champ_inexistant'));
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

// active ou désactive un champ
// on ne le supprime jamais car des descriptions l'utilisent
function changerEtatChampType(PDO $pdo, int $champId, bool $actif, ?string $maintenant = null): ?string
{
    $avant = ligneJournal($pdo, 'type_activite_champ', ['id' => $champId]);
    $champ = champParId($pdo, $champId);
    if ($avant === null || $champ === null) {
        return t('catalogue.erreur.champ_inexistant');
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

// versions

// versions d'un type de la plus récente à la plus ancienne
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
