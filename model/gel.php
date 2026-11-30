<?php
// model/gel.php
// US-14 : gel des campagnes clôturées et réouverture exceptionnelle.
//
// Le blocage des écritures est fait par PostgreSQL (bddliquibase/changelogs/08-gel-campagne.sql) :
// il s'applique donc à toutes les pages et à toute API ajoutée plus tard.
// Ce fichier sert à l'afficher, à le prévenir avant l'écriture, et à gérer les réouvertures.

const LONGUEUR_MAX_MOTIF_REOUVERTURE = 500;

/** Une campagne est gelée dès qu'elle est clôturée avant terme ou arrivée à échéance. */
function campagneGelee(array $campagne): bool
{
    return !$campagne['est_actif'] || $campagne['date_fin'] < date('Y-m-d');
}

/** Campagne qui gèle cette date pour cette personne (id, titre, dates), ou null si la date est modifiable. */
function campagneGelantLaPeriode(PDO $pdo, string $date, int $personnelId): ?array
{
    $requete = $pdo->prepare(
        'SELECT c.id, c.titre, c.date_debut, c.date_fin
         FROM campagne c
         WHERE c.id = campagne_gelant(CAST(:date AS date), CAST(:personnel AS integer))'
    );
    $requete->execute(['date' => $date, 'personnel' => $personnelId]);
    return $requete->fetch() ?: null;
}

function messagePeriodeGelee(array $campagne): string
{
    return 'La période de la campagne « ' . $campagne['titre'] . ' » (du ' . dateFr($campagne['date_debut'])
        . ' au ' . dateFr($campagne['date_fin']) . ') est gelée : aucune modification n\'est possible. '
        . 'Seul un administrateur fonctionnel peut la rouvrir.';
}

/** Texte de l'erreur levée par les déclencheurs de gel (code GEL01), sans le préfixe PostgreSQL. */
function messageGelDepuisException(PDOException $e): string
{
    $ligne = explode("\n", (string) ($e->errorInfo[2] ?? ''))[0];
    return trim(preg_replace('/^ERROR:\s*/', '', $ligne));
}

/** Nombre de brouillons de la sélection que le gel empêche de soumettre. */
function compterBrouillonsGeles(PDO $pdo, array $ids, int $declarant): int
{
    if (!$ids) {
        return 0;
    }
    $marques = implode(',', array_fill(0, count($ids), '?'));
    $requete = $pdo->prepare(
        "SELECT COUNT(*) FROM activite
         WHERE personnel_id = ? AND statut = 'brouillon' AND id IN ($marques)
           AND periode_gelee(date_activite, personnel_id)"
    );
    $requete->execute(array_merge([$declarant], array_values($ids)));
    return (int) $requete->fetchColumn();
}

/** Réouvertures en cours, groupées par campagne : [idCampagne => [réouvertures]]. */
function reouverturesActives(PDO $pdo): array
{
    $requete = $pdo->query(
        'SELECT r.id, r.campagne_id, r.personnel_cible_id, r.motif, r.ouvert_le,
                p.prenom, p.nom, p.nom_usage, p.identifiant_scientifique
         FROM campagne_reouverture r
         LEFT JOIN personnel p ON p.id = r.personnel_cible_id
         WHERE r.ferme_le IS NULL
         ORDER BY r.ouvert_le DESC, r.id DESC'
    );
    $parCampagne = [];
    foreach ($requete as $ligne) {
        $ligne['cible_libelle'] = $ligne['personnel_cible_id'] === null ? 'Tout le monde' : libellePersonnel($ligne);
        $parCampagne[(int) $ligne['campagne_id']][] = $ligne;
    }
    return $parCampagne;
}

/** Historique des réouvertures (en cours ou refermées), les plus récentes d'abord. */
function historiqueReouvertures(PDO $pdo, int $limite = 50): array
{
    $requete = $pdo->query(
        'SELECT r.id, r.motif, r.ouvert_le, r.ferme_le, c.titre AS campagne_titre,
                cp.prenom AS cible_prenom, cp.nom AS cible_nom, cp.nom_usage AS cible_nom_usage,
                cp.identifiant_scientifique AS cible_identifiant,
                op.prenom AS par_prenom, op.nom AS par_nom, op.nom_usage AS par_nom_usage,
                r.personnel_cible_id
         FROM campagne_reouverture r
         JOIN campagne c ON c.id = r.campagne_id
         LEFT JOIN personnel cp ON cp.id = r.personnel_cible_id
         LEFT JOIN personnel op ON op.id = r.ouvert_par
         ORDER BY r.ouvert_le DESC, r.id DESC LIMIT ' . max(1, $limite)
    );
    $lignes = $requete->fetchAll();
    foreach ($lignes as &$ligne) {
        $ligne['cible_libelle'] = $ligne['personnel_cible_id'] === null ? 'Tout le monde' : libellePersonnel([
            'prenom' => $ligne['cible_prenom'], 'nom' => $ligne['cible_nom'],
            'nom_usage' => $ligne['cible_nom_usage'], 'identifiant_scientifique' => $ligne['cible_identifiant'],
        ]);
        $ligne['par_libelle'] = $ligne['par_nom'] === null ? '—' : nomComplet([
            'prenom' => $ligne['par_prenom'], 'nom' => $ligne['par_nom'], 'nom_usage' => $ligne['par_nom_usage'],
        ]);
    }
    return $lignes;
}

/**
 * Rouvre exceptionnellement une campagne gelée, pour tout le monde ($cibleId = null) ou pour une seule personne.
 * Renvoie un message d'erreur, ou null si la réouverture est enregistrée.
 */
function rouvrirCampagneGelee(PDO $pdo, int $campagneId, ?int $cibleId, string $motif, int $parId): ?string
{
    if ($motif === '') {
        return 'Le motif est obligatoire : il est conservé dans le journal.';
    }
    if (tropLong($motif, LONGUEUR_MAX_MOTIF_REOUVERTURE)) {
        return 'Le motif ne doit pas dépasser ' . LONGUEUR_MAX_MOTIF_REOUVERTURE . ' caractères.';
    }

    $requete = $pdo->prepare('SELECT id, est_actif, date_fin FROM campagne WHERE id = :id');
    $requete->execute(['id' => $campagneId]);
    $campagne = $requete->fetch();
    if (!$campagne) {
        return "Cette campagne n'existe pas.";
    }
    if (!campagneGelee($campagne)) {
        return "Cette campagne n'est pas gelée : il n'y a rien à rouvrir.";
    }

    if ($cibleId !== null) {
        $requete = $pdo->prepare('SELECT 1 FROM personnel WHERE id = :id AND est_actif');
        $requete->execute(['id' => $cibleId]);
        if (!$requete->fetchColumn()) {
            return "Cette personne n'existe pas ou son profil est désactivé.";
        }
    }

    $requete = $pdo->prepare('SELECT personnel_cible_id FROM campagne_reouverture WHERE campagne_id = :id AND ferme_le IS NULL');
    $requete->execute(['id' => $campagneId]);
    foreach ($requete->fetchAll(PDO::FETCH_COLUMN) as $existante) {
        if ($existante === null) {
            return 'Cette campagne est déjà rouverte pour tout le monde.';
        }
        if ($cibleId !== null && (int) $existante === $cibleId) {
            return 'Cette campagne est déjà rouverte pour cette personne.';
        }
    }

    $requete = $pdo->prepare(
        'INSERT INTO campagne_reouverture (campagne_id, personnel_cible_id, motif, ouvert_par)
         VALUES (:campagne, :cible, :motif, :par)'
    );
    $requete->execute(['campagne' => $campagneId, 'cible' => $cibleId, 'motif' => $motif, 'par' => $parId]);
    return null;
}

/** Referme une réouverture en cours : la période est de nouveau gelée. */
function regelerReouverture(PDO $pdo, int $id, int $parId): bool
{
    $requete = $pdo->prepare(
        'UPDATE campagne_reouverture SET ferme_le = NOW(), ferme_par = :par
         WHERE id = :id AND ferme_le IS NULL'
    );
    $requete->execute(['id' => $id, 'par' => $parId]);
    return $requete->rowCount() > 0;
}
