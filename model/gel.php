<?php
// model/gel.php
// US-14 : gel des campagnes clôturées et réouverture exceptionnelle.
//
// Une période est gelée quand une campagne qui la couvre est clôturée (avant terme ou arrivée à échéance),
// sauf si une réouverture en cours concerne tout le monde ou la personne concernée.
// Le blocage est fait ici, dans le modèle : toutes les fonctions qui écrivent une activité ou une
// participation appellent verifierPeriodeModifiable() ou verifierParticipationModifiable() avant d'écrire.
// Ainsi, aucune page (ni une API ajoutée plus tard, qui passerait par ces fonctions) ne peut contourner le gel.

require_once __DIR__ . '/journal.php';

const LONGUEUR_MAX_MOTIF_REOUVERTURE = 500;

/** Écriture refusée parce que la période est gelée. index.php l'affiche avec un message clair. */
class PeriodeGeleeException extends RuntimeException
{
}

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
         WHERE c.date_debut <= :date_debut AND c.date_fin >= :date_fin
           AND (c.est_actif = FALSE OR c.date_fin < CURRENT_DATE)
           AND NOT EXISTS (
               SELECT * FROM campagne_reouverture r
               WHERE r.campagne_id = c.id AND r.ferme_le IS NULL
                 AND (r.personnel_cible_id IS NULL OR r.personnel_cible_id = :personnel)
           )
         ORDER BY c.date_fin DESC, c.id DESC
         LIMIT 1'
    );
    $requete->execute(['date_debut' => $date, 'date_fin' => $date, 'personnel' => $personnelId]);
    $campagne = $requete->fetch();
    $requete->closeCursor();
    return $campagne ?: null;
}

function messagePeriodeGelee(array $campagne): string
{
    return 'La période de la campagne « ' . $campagne['titre'] . ' » (du ' . dateFr($campagne['date_debut'])
        . ' au ' . dateFr($campagne['date_fin']) . ') est gelée : aucune modification n\'est possible. '
        . 'Seul un administrateur fonctionnel peut la rouvrir.';
}

/** Refuse l'écriture (exception) si la date est gelée pour cette personne. */
function verifierPeriodeModifiable(PDO $pdo, string $date, int $personnelId): void
{
    $campagne = campagneGelantLaPeriode($pdo, $date, $personnelId);
    if ($campagne !== null) {
        throw new PeriodeGeleeException(messagePeriodeGelee($campagne));
    }
}

/**
 * Refuse l'écriture d'une participation si la période de l'activité est gelée à la fois pour le déclarant
 * et pour le participant : une réouverture ciblée sur l'un des deux suffit à autoriser la correction.
 */
function verifierParticipationModifiable(PDO $pdo, int $activiteId, int $participantId): void
{
    $requete = $pdo->prepare('SELECT date_activite, personnel_id FROM activite WHERE id = :id');
    $requete->execute(['id' => $activiteId]);
    $activite = $requete->fetch();
    $requete->closeCursor();
    if (!$activite) {
        return;
    }
    $gelDeclarant = campagneGelantLaPeriode($pdo, $activite['date_activite'], (int) $activite['personnel_id']);
    if ($gelDeclarant !== null && campagneGelantLaPeriode($pdo, $activite['date_activite'], $participantId) !== null) {
        throw new PeriodeGeleeException(messagePeriodeGelee($gelDeclarant));
    }
}

/** Parmi les activités choisies, garde les brouillons du déclarant que le gel n'empêche pas de soumettre. */
function brouillonsNonGeles(PDO $pdo, array $ids, int $declarant): array
{
    $gardes = [];
    foreach (array_map('intval', $ids) as $id) {
        $requete = $pdo->prepare(
            "SELECT date_activite FROM activite WHERE id = :id AND personnel_id = :declarant AND statut = 'brouillon'"
        );
        $requete->execute(['id' => $id, 'declarant' => $declarant]);
        $date = $requete->fetchColumn();
        $requete->closeCursor();
        if ($date !== false && campagneGelantLaPeriode($pdo, $date, $declarant) === null) {
            $gardes[] = $id;
        }
    }
    return $gardes;
}

/** Nombre de brouillons de la sélection que le gel empêche de soumettre. */
function compterBrouillonsGeles(PDO $pdo, array $ids, int $declarant): int
{
    $brouillons = 0;
    foreach (array_map('intval', $ids) as $id) {
        $requete = $pdo->prepare(
            "SELECT COUNT(*) FROM activite WHERE id = :id AND personnel_id = :declarant AND statut = 'brouillon'"
        );
        $requete->execute(['id' => $id, 'declarant' => $declarant]);
        $brouillons += (int) $requete->fetchColumn();
    }
    return $brouillons - count(brouillonsNonGeles($pdo, $ids, $declarant));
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
    $requete = $pdo->prepare(
        'SELECT r.id, r.motif, r.ouvert_le, r.ferme_le, c.titre AS campagne_titre,
                cp.prenom AS cible_prenom, cp.nom AS cible_nom, cp.nom_usage AS cible_nom_usage,
                cp.identifiant_scientifique AS cible_identifiant,
                op.prenom AS par_prenom, op.nom AS par_nom, op.nom_usage AS par_nom_usage,
                r.personnel_cible_id
         FROM campagne_reouverture r
         JOIN campagne c ON c.id = r.campagne_id
         LEFT JOIN personnel cp ON cp.id = r.personnel_cible_id
         LEFT JOIN personnel op ON op.id = r.ouvert_par
         ORDER BY r.ouvert_le DESC, r.id DESC
         LIMIT :limite'
    );
    $requete->bindValue('limite', max(1, $limite), PDO::PARAM_INT);
    $requete->execute();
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
 * Renvoie un message d'erreur, ou null si la réouverture est enregistrée (et inscrite au journal).
 */
function rouvrirCampagneGelee(PDO $pdo, int $campagneId, ?int $cibleId, string $motif, int $parId): ?string
{
    if (trim($motif) === '') {
        return 'Le motif est obligatoire : il est conservé dans le journal.';
    }
    if (tropLong($motif, LONGUEUR_MAX_MOTIF_REOUVERTURE)) {
        return 'Le motif ne doit pas dépasser ' . LONGUEUR_MAX_MOTIF_REOUVERTURE . ' caractères.';
    }

    $requete = $pdo->prepare('SELECT id, est_actif, date_fin FROM campagne WHERE id = :id');
    $requete->execute(['id' => $campagneId]);
    $campagne = $requete->fetch();
    $requete->closeCursor();
    if (!$campagne) {
        return "Cette campagne n'existe pas.";
    }
    if (!campagneGelee($campagne)) {
        return "Cette campagne n'est pas gelée : il n'y a rien à rouvrir.";
    }

    if ($cibleId !== null) {
        $requete = $pdo->prepare('SELECT COUNT(*) FROM personnel WHERE id = :id AND est_actif = TRUE');
        $requete->execute(['id' => $cibleId]);
        if ((int) $requete->fetchColumn() === 0) {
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
         VALUES (:campagne, :cible, :motif, :par)
         RETURNING id'
    );
    $requete->execute(['campagne' => $campagneId, 'cible' => $cibleId, 'motif' => trim($motif), 'par' => $parId]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    // Le journal garde qui a rouvert, quand, et pourquoi (le motif est dans la ligne enregistrée).
    journaliserChangement($pdo, 'campagne_reouverture', ['id' => $id], null);
    return null;
}

/** Referme une réouverture en cours : la période est de nouveau gelée. */
function regelerReouverture(PDO $pdo, int $id, int $parId): bool
{
    $avant = ligneJournal($pdo, 'campagne_reouverture', ['id' => $id]);
    $requete = $pdo->prepare(
        'UPDATE campagne_reouverture SET ferme_le = NOW(), ferme_par = :par
         WHERE id = :id AND ferme_le IS NULL'
    );
    $requete->execute(['id' => $id, 'par' => $parId]);
    if ($requete->rowCount() === 0) {
        return false;
    }
    journaliserChangement($pdo, 'campagne_reouverture', ['id' => $id], $avant);
    return true;
}
