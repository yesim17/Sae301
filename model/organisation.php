<?php
// model/organisation.php
// US-04 : organisation du laboratoire (laboratoire > départements > groupes)
// et rattachement des personnels à un ou plusieurs groupes, avec leurs dates.
// Chaque création ou modification est inscrite au journal (US-01).

require_once __DIR__ . '/journal.php';

const TYPES_ENTITE = [
    'LABORATOIRE' => 'Laboratoire',
    'DEPARTEMENT' => 'Département',
    'GROUPE' => 'Groupe',
];

// Type de parent attendu pour chaque type d'entité (le laboratoire n'a pas de parent).
const PARENT_ATTENDU = [
    'LABORATOIRE' => null,
    'DEPARTEMENT' => 'LABORATOIRE',
    'GROUPE' => 'DEPARTEMENT',
];

const LONGUEUR_MAX_NOM_ENTITE = 150;

// ---------- Les entités du laboratoire ----------

function trouverEntite(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare('SELECT id, nom, type_entite, parent_id, est_actif FROM entite WHERE id = :id');
    $requete->execute(['id' => $id]);
    $entite = $requete->fetch();
    $requete->closeCursor();
    return $entite ?: null;
}

/**
 * Toute l'organisation sous forme d'arbre, pour l'affichage :
 * [ laboratoire + 'enfants' => [ département + 'enfants' => [ groupes ] ] ].
 */
function arbreOrganisation(PDO $pdo): array
{
    $entites = $pdo->query('SELECT id, nom, type_entite, parent_id, est_actif FROM entite ORDER BY nom')->fetchAll();

    // On range chaque entité sous son parent ; les entités sans parent sont en haut de l'arbre.
    $enfants = [];
    foreach ($entites as $entite) {
        $enfants[(int) $entite['parent_id']][] = $entite;
    }
    $construire = function (int $parentId) use (&$construire, $enfants): array {
        $niveau = [];
        foreach ($enfants[$parentId] ?? [] as $entite) {
            $entite['enfants'] = $construire((int) $entite['id']);
            $niveau[] = $entite;
        }
        return $niveau;
    };
    return $construire(0);
}

/** Entités qui peuvent être le parent d'une nouvelle entité (laboratoire et départements actifs). */
function parentsPossibles(PDO $pdo): array
{
    return $pdo->query(
        "SELECT id, nom, type_entite FROM entite
         WHERE est_actif = TRUE AND type_entite IN ('LABORATOIRE', 'DEPARTEMENT')
         ORDER BY type_entite DESC, nom"
    )->fetchAll();
}

/** Groupes actifs, avec le nom de leur département, pour la liste de rattachement d'un profil. */
function groupesActifs(PDO $pdo): array
{
    return $pdo->query(
        "SELECT g.id, g.nom, d.nom AS departement
         FROM entite g
         JOIN entite d ON d.id = g.parent_id
         WHERE g.type_entite = 'GROUPE' AND g.est_actif = TRUE
         ORDER BY d.nom, g.nom"
    )->fetchAll();
}

/**
 * Contrôles avant de créer une entité. Renvoie les erreurs par champ (vide si tout est bon).
 * $v : nom, type_entite, parent_id (0 = pas de parent).
 */
function validerEntite(PDO $pdo, array $v): array
{
    $erreurs = [];
    if (trim($v['nom']) === '') {
        $erreurs['nom'] = 'Le nom est obligatoire.';
    } elseif (tropLong($v['nom'], LONGUEUR_MAX_NOM_ENTITE)) {
        $erreurs['nom'] = 'Le nom ne doit pas dépasser ' . LONGUEUR_MAX_NOM_ENTITE . ' caractères.';
    }

    if (!array_key_exists($v['type_entite'], TYPES_ENTITE)) {
        $erreurs['type_entite'] = 'Choisissez un type : laboratoire, département ou groupe.';
        return $erreurs;
    }

    $parentAttendu = PARENT_ATTENDU[$v['type_entite']];
    if ($parentAttendu === null) {
        // Il n'y a qu'un laboratoire : c'est le sommet de l'organisation.
        $nombre = (int) $pdo->query("SELECT COUNT(*) FROM entite WHERE type_entite = 'LABORATOIRE'")->fetchColumn();
        if ($nombre > 0) {
            $erreurs['type_entite'] = 'Le laboratoire existe déjà : ajoutez un département ou un groupe.';
        } elseif ($v['parent_id'] !== 0) {
            $erreurs['parent_id'] = "Le laboratoire n'a pas d'entité parente.";
        }
        return $erreurs;
    }

    $parent = $v['parent_id'] !== 0 ? trouverEntite($pdo, $v['parent_id']) : null;
    if ($parent === null) {
        $erreurs['parent_id'] = 'Choisissez l\'entité parente.';
    } elseif ($parent['type_entite'] !== $parentAttendu || !$parent['est_actif']) {
        $erreurs['parent_id'] = $v['type_entite'] === 'DEPARTEMENT'
            ? 'Un département se place directement sous le laboratoire.'
            : 'Un groupe se place sous un département.';
    }
    return $erreurs;
}

/** Crée une entité (contrôles faits avant avec validerEntite) et l'inscrit au journal. */
function creerEntite(PDO $pdo, string $nom, string $type, ?int $parentId): int
{
    $requete = $pdo->prepare(
        'INSERT INTO entite (nom, type_entite, parent_id) VALUES (:nom, :type, :parent) RETURNING id'
    );
    $requete->execute(['nom' => trim($nom), 'type' => $type, 'parent' => $parentId]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'entite', ['id' => $id], null);
    return $id;
}

// ---------- Les rattachements d'un personnel ----------

/** Garde seulement les rattachements en cours (sans date de fin). */
function rattachementsEnCours(array $rattachements): array
{
    return array_values(array_filter($rattachements, fn ($r) => $r['date_fin'] === null));
}

/** Tous les rattachements d'un profil (en cours et terminés), les plus récents d'abord. */
function rattachementsDuPersonnel(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT r.id, r.entite_id, r.date_debut, r.date_fin, g.nom AS groupe, d.nom AS departement
         FROM personnel_rattachement r
         JOIN entite g ON g.id = r.entite_id
         LEFT JOIN entite d ON d.id = g.parent_id
         WHERE r.personnel_id = :personnel
         ORDER BY r.date_debut DESC, r.id DESC'
    );
    $requete->execute(['personnel' => $personnelId]);
    return $requete->fetchAll();
}

/** Contrôles avant de rattacher un personnel à un groupe. Renvoie les erreurs par champ. */
function validerRattachement(PDO $pdo, int $personnelId, int $entiteId, string $dateDebut): array
{
    $erreurs = [];
    $entite = $entiteId > 0 ? trouverEntite($pdo, $entiteId) : null;
    if ($entite === null) {
        $erreurs['entite_id'] = 'Choisissez le groupe de rattachement.';
    } elseif ($entite['type_entite'] !== 'GROUPE' || !$entite['est_actif']) {
        $erreurs['entite_id'] = 'Un personnel se rattache à un groupe actif.';
    } else {
        // Plusieurs groupes en même temps, oui ; deux fois le même groupe en même temps, non.
        $requete = $pdo->prepare(
            'SELECT COUNT(*) FROM personnel_rattachement
             WHERE personnel_id = :personnel AND entite_id = :entite AND date_fin IS NULL'
        );
        $requete->execute(['personnel' => $personnelId, 'entite' => $entiteId]);
        if ((int) $requete->fetchColumn() > 0) {
            $erreurs['entite_id'] = 'Ce personnel est déjà rattaché à ce groupe.';
        }
    }

    if ($dateDebut === '') {
        $erreurs['date_debut'] = 'La date de début est obligatoire.';
    } elseif (!dateValide($dateDebut)) {
        $erreurs['date_debut'] = "La date de début n'est pas une date valide.";
    }
    return $erreurs;
}

/** Rattache un personnel à un groupe (contrôles faits avant avec validerRattachement). */
function ajouterRattachement(PDO $pdo, int $personnelId, int $entiteId, string $dateDebut): int
{
    $requete = $pdo->prepare(
        'INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
         VALUES (:personnel, :entite, :debut)
         RETURNING id'
    );
    $requete->execute(['personnel' => $personnelId, 'entite' => $entiteId, 'debut' => $dateDebut]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'personnel_rattachement', ['id' => $id], null);
    return $id;
}

/**
 * Termine un rattachement en cours à une date de fin : la ligne reste, l'historique est conservé.
 * Renvoie un message d'erreur, ou null si c'est fait.
 */
function terminerRattachement(PDO $pdo, int $rattachementId, int $personnelId, string $dateFin): ?string
{
    $avant = ligneJournal($pdo, 'personnel_rattachement', ['id' => $rattachementId]);
    if ($avant === null || (int) $avant['personnel_id'] !== $personnelId) {
        return "Ce rattachement n'existe pas pour ce profil.";
    }
    if ($avant['date_fin'] !== null) {
        return 'Ce rattachement est déjà terminé.';
    }
    if ($dateFin === '' || !dateValide($dateFin)) {
        return 'La date de fin est obligatoire et doit être une date valide.';
    }
    if ($dateFin < $avant['date_debut']) {
        return 'La date de fin ne peut pas être avant le ' . dateFr($avant['date_debut']) . ', début du rattachement.';
    }

    $requete = $pdo->prepare('UPDATE personnel_rattachement SET date_fin = :fin WHERE id = :id');
    $requete->execute(['fin' => $dateFin, 'id' => $rattachementId]);
    journaliserChangement($pdo, 'personnel_rattachement', ['id' => $rattachementId], $avant);
    return null;
}
