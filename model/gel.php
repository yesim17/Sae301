<?php
// model/gel.php
// gel des campagnes fermées et réouverture
// une période est gelée si une campagne qui la couvre est fermée
// sauf si une réouverture vise tout le monde ou la personne
// toutes les fonctions qui écrivent passent par ici donc aucune page ne peut passer à côté

require_once __DIR__ . '/journal.php';

// longueur max du motif
const LONGUEUR_MAX_MOTIF_REOUVERTURE = 500;

// exception quand on écrit dans une période gelée
class PeriodeGeleeException extends RuntimeException
{
}

// vrai si la campagne est fermée ou finie
function campagneGelee(array $campagne): bool
{
    return !$campagne['est_actif'] || $campagne['date_fin'] < date('Y-m-d');
}

// campagne qui gèle cette date pour cette personne ou null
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

// message du gel avec le nom et les dates
function messagePeriodeGelee(array $campagne): string
{
    return t('campagne.gel.message', [
        '%campagne%' => $campagne['titre'],
        '%debut%' => dateFr($campagne['date_debut']),
        '%fin%' => dateFr($campagne['date_fin']),
    ]);
}

// bloque si la date est gelée
function verifierPeriodeModifiable(PDO $pdo, string $date, int $personnelId): void
{
    $campagne = campagneGelantLaPeriode($pdo, $date, $personnelId);
    if ($campagne !== null) {
        throw new PeriodeGeleeException(messagePeriodeGelee($campagne));
    }
}

// bloque si la période est gelée pour le déclarant et le participant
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

// brouillons qu'on peut encore soumettre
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

// nombre de brouillons bloqués par le gel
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

// réouvertures en cours rangées par campagne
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
        $ligne['cible_libelle'] = $ligne['personnel_cible_id'] === null ? t('campagne.tout_le_monde') : libellePersonnel($ligne);
        $parCampagne[(int) $ligne['campagne_id']][] = $ligne;
    }
    return $parCampagne;
}

// historique des réouvertures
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
        $ligne['cible_libelle'] = $ligne['personnel_cible_id'] === null ? t('campagne.tout_le_monde') : libellePersonnel([
            'prenom' => $ligne['cible_prenom'], 'nom' => $ligne['cible_nom'],
            'nom_usage' => $ligne['cible_nom_usage'], 'identifiant_scientifique' => $ligne['cible_identifiant'],
        ]);
        $ligne['par_libelle'] = $ligne['par_nom'] === null ? '-' : nomComplet([
            'prenom' => $ligne['par_prenom'], 'nom' => $ligne['par_nom'], 'nom_usage' => $ligne['par_nom_usage'],
        ]);
    }
    return $lignes;
}

// rouvre une campagne gelée pour tout le monde ou une personne
function rouvrirCampagneGelee(PDO $pdo, int $campagneId, ?int $cibleId, string $motif, int $parId): ?string
{
    // motif obligatoire
    if (trim($motif) === '') {
        return t('campagne.gel.motif_obligatoire');
    }
    if (tropLong($motif, LONGUEUR_MAX_MOTIF_REOUVERTURE)) {
        return t('campagne.gel.motif_trop_long', ['%maximum%' => LONGUEUR_MAX_MOTIF_REOUVERTURE]);
    }

    // la campagne doit être gelée
    $requete = $pdo->prepare('SELECT id, est_actif, date_fin FROM campagne WHERE id = :id');
    $requete->execute(['id' => $campagneId]);
    $campagne = $requete->fetch();
    $requete->closeCursor();
    if (!$campagne) {
        return t('campagne.gel.campagne_inconnue');
    }
    if (!campagneGelee($campagne)) {
        return t('campagne.gel.pas_gelee');
    }

    // la personne visée doit être active
    if ($cibleId !== null) {
        $requete = $pdo->prepare('SELECT COUNT(*) FROM personnel WHERE id = :id AND est_actif = TRUE');
        $requete->execute(['id' => $cibleId]);
        if ((int) $requete->fetchColumn() === 0) {
            return t('campagne.gel.personne_inconnue');
        }
    }

    // pas deux réouvertures pour la même personne
    $requete = $pdo->prepare('SELECT personnel_cible_id FROM campagne_reouverture WHERE campagne_id = :id AND ferme_le IS NULL');
    $requete->execute(['id' => $campagneId]);
    foreach ($requete->fetchAll(PDO::FETCH_COLUMN) as $existante) {
        if ($existante === null) {
            return t('campagne.gel.deja_tous');
        }
        if ($cibleId !== null && (int) $existante === $cibleId) {
            return t('campagne.gel.deja_personne');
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
    // le journal garde qui a rouvert et pourquoi
    journaliserChangement($pdo, 'campagne_reouverture', ['id' => $id], null);
    return null;
}

// referme une réouverture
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
