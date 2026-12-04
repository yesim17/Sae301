<?php
// model/doublon.php
// US-08 : détection des activités collectives en double et fusion réversible.
//
// Règle de détection retenue (affichée aussi à l'utilisateur dans l'alerte) :
// une activité collective déjà déclarée par un collègue est un doublon probable de la nouvelle déclaration si
//   1. elle a le même type d'activité ;
//   2. sa date est à moins de ECART_JOURS_DOUBLON jours de la nouvelle date (avant ou après) ;
//   3. les titres se ressemblent : on compare leurs « mots importants » (en minuscules, sans accents,
//      sans ponctuation, d'au moins 3 lettres, hors mots courants comme « les » ou « pour ») ;
//      il faut qu'au moins la moitié des mots du titre le plus long se retrouvent dans l'autre.
// Exemple : « Projet ANR SmartLab » et « projet ANR smartlab 2026 » se ressemblent (3 mots communs sur 4).
//
// Ce n'est qu'une alerte : la personne peut toujours créer sa déclaration quand même.
// Si elle choisit de fusionner, elle devient co-participante de l'activité existante, sa déclaration
// n'est pas enregistrée en double, et son contenu est gardé dans fusion_activite pour pouvoir annuler.
// L'annulation est refusée si la période de l'une des deux activités est gelée (US-14).

require_once __DIR__ . '/journal.php';
require_once __DIR__ . '/gel.php';
require_once __DIR__ . '/participation.php';
require_once __DIR__ . '/activite.php';

const ECART_JOURS_DOUBLON = 30;

/** Mots trop courants pour dire si deux titres parlent de la même chose. */
const MOTS_IGNORES = ['les', 'des', 'une', 'pour', 'sur', 'dans', 'avec', 'aux', 'par', 'the', 'and', 'for'];

/** Lettres accentuées et leur version sans accent. */
const SANS_ACCENTS = [
    'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
    'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ÿ' => 'y',
    'œ' => 'oe', 'æ' => 'ae',
];

/** Signes remplacés par un espace avant de découper le titre en mots. */
const PONCTUATION = [',', '.', ';', ':', '!', '?', '(', ')', '[', ']', '-', '_', '/', "'", '’', '"', '«', '»', '&', '+'];

/** Mots importants d'un titre, sans doublon. Exemple : « L'atelier IA (2026) » donne ['atelier', '2026']. */
function motsDuTitre(string $titre): array
{
    $texte = strtr(mb_strtolower($titre, 'UTF-8'), SANS_ACCENTS);
    $texte = str_replace(PONCTUATION, ' ', $texte);

    $mots = [];
    foreach (explode(' ', $texte) as $mot) {
        if (mb_strlen($mot, 'UTF-8') >= 3 && !in_array($mot, MOTS_IGNORES, true) && !in_array($mot, $mots, true)) {
            $mots[] = $mot;
        }
    }
    return $mots;
}

/** Vrai si deux titres se ressemblent selon la règle décrite en haut du fichier. */
function titresSimilaires(string $titreA, string $titreB): bool
{
    $motsA = motsDuTitre($titreA);
    $motsB = motsDuTitre($titreB);
    if (!$motsA || !$motsB) {
        // Titres sans mot important (par exemple « IA ») : il faut qu'ils soient identiques.
        return mb_strtolower(trim($titreA), 'UTF-8') === mb_strtolower(trim($titreB), 'UTF-8');
    }

    $communs = 0;
    foreach ($motsA as $mot) {
        if (in_array($mot, $motsB, true)) {
            $communs++;
        }
    }
    $plusLong = max(count($motsA), count($motsB));
    return $communs > 0 && $communs * 2 >= $plusLong;
}

/**
 * Activités collectives d'autres personnes qui ressemblent à la déclaration en cours.
 * Chaque ligne contient l'activité, son déclarant et 'participation_id' (non nul si je participe déjà).
 */
function activitesCollectivesSimilaires(PDO $pdo, string $titre, int $typeId, string $date, int $declarantId): array
{
    $requete = $pdo->prepare(
        'SELECT a.id, a.titre, a.date_activite, a.personnel_id, d.prenom, d.nom, d.nom_usage,
                ap.id AS participation_id
         FROM activite a
         JOIN personnel d ON d.id = a.personnel_id
         LEFT JOIN activite_participant ap ON ap.activite_id = a.id AND ap.personnel_id = :moi1
         WHERE a.est_collective = TRUE
           AND a.type_activite_id = :type
           AND a.personnel_id <> :moi2
           AND a.date_activite BETWEEN :du AND :au
         ORDER BY a.date_activite, a.id'
    );
    $requete->execute([
        'moi1' => $declarantId,
        'moi2' => $declarantId,
        'type' => $typeId,
        'du' => date('Y-m-d', strtotime($date . ' -' . ECART_JOURS_DOUBLON . ' days')),
        'au' => date('Y-m-d', strtotime($date . ' +' . ECART_JOURS_DOUBLON . ' days')),
    ]);

    $similaires = [];
    foreach ($requete->fetchAll() as $activite) {
        if (titresSimilaires($titre, $activite['titre'])) {
            $similaires[] = $activite;
        }
    }
    return $similaires;
}

/** Renvoie le doublon proposé qui porte cet identifiant, ou null s'il ne fait pas partie de la liste. */
function doublonChoisi(array $doublons, int $activiteId): ?array
{
    foreach ($doublons as $doublon) {
        if ((int) $doublon['id'] === $activiteId) {
            return $doublon;
        }
    }
    return null;
}

/**
 * Fusionne la déclaration avec une activité existante : la personne devient co-participante (confirmée,
 * puisqu'elle l'a déclarée elle-même), le déclarant de l'activité reçoit une alerte, et la déclaration
 * est gardée dans fusion_activite pour pouvoir annuler. Tout est enregistré, ou rien.
 * $declaration contient : titre, description, date_activite, type_activite_id, structure_id.
 * $participants : les co-participants indiqués dans la déclaration (personnel_id, role).
 * Renvoie l'identifiant de la fusion. Lève une PeriodeGeleeException si la période est gelée.
 */
function fusionnerDeclaration(
    PDO $pdo,
    int $activiteId,
    int $personnelId,
    array $declaration,
    array $participants,
    string $role,
    string $nomPersonne
): int {
    // US-14 : pas d'ajout de participant dans une période gelée.
    verifierParticipationModifiable($pdo, $activiteId, $personnelId);

    $pdo->beginTransaction();
    $requete = $pdo->prepare(
        "INSERT INTO activite_participant (activite_id, personnel_id, role, statut, est_confirme)
         VALUES (:activite, :personnel, :role, 'CONFIRME', TRUE) RETURNING id"
    );
    $requete->execute(['activite' => $activiteId, 'personnel' => $personnelId, 'role' => $role]);
    $participationId = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'activite_participant', ['id' => $participationId], null);

    $requete = $pdo->prepare(
        'INSERT INTO fusion_activite (activite_id, personnel_id, titre, description, date_activite,
                                      type_activite_id, structure_id, role)
         VALUES (:activite, :personnel, :titre, :description, :date, :type, :structure, :role)
         RETURNING id'
    );
    $requete->execute([
        'activite' => $activiteId,
        'personnel' => $personnelId,
        'titre' => $declaration['titre'],
        'description' => $declaration['description'],
        'date' => $declaration['date_activite'],
        'type' => $declaration['type_activite_id'],
        'structure' => $declaration['structure_id'],
        'role' => $role,
    ]);
    $fusionId = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'fusion_activite', ['id' => $fusionId], null);

    foreach ($participants as $participant) {
        $requete = $pdo->prepare(
            'INSERT INTO fusion_participant (fusion_id, personnel_id, role) VALUES (:fusion, :personnel, :role)'
        );
        $requete->execute(['fusion' => $fusionId, 'personnel' => $participant['personnel_id'], 'role' => $participant['role']]);
    }

    $activite = ligneJournal($pdo, 'activite', ['id' => $activiteId]);
    alerterDeclarant($pdo, (int) $activite['personnel_id'], 'Fusion d\'une déclaration en double',
        $nomPersonne . ' avait déclaré la même activité que votre activité « ' . $activite['titre']
        . ' ». Sa déclaration a été fusionnée avec la vôtre : cette personne est maintenant co-participante de votre activité.',
        $participationId);
    $pdo->commit();
    return $fusionId;
}

/** Fusion encore en place entre cette activité et cette personne, ou null. */
function fusionEnCours(PDO $pdo, int $activiteId, int $personnelId): ?array
{
    $requete = $pdo->prepare(
        'SELECT * FROM fusion_activite
         WHERE activite_id = :activite AND personnel_id = :personnel AND annule_le IS NULL'
    );
    $requete->execute(['activite' => $activiteId, 'personnel' => $personnelId]);
    $fusion = $requete->fetch();
    $requete->closeCursor();
    return $fusion ?: null;
}

/**
 * Campagne qui empêche d'annuler la fusion, ou null si l'annulation est possible :
 * la période de l'activité existante (on y retire un participant) et celle de la déclaration rétablie
 * doivent toutes les deux être modifiables.
 */
function gelEmpechantAnnulation(PDO $pdo, array $fusion): ?array
{
    $activite = ligneJournal($pdo, 'activite', ['id' => (int) $fusion['activite_id']]);
    $personne = (int) $fusion['personnel_id'];
    $gelActivite = campagneGelantLaPeriode($pdo, $activite['date_activite'], (int) $activite['personnel_id']);
    if ($gelActivite !== null && campagneGelantLaPeriode($pdo, $activite['date_activite'], $personne) !== null) {
        return $gelActivite;
    }
    return campagneGelantLaPeriode($pdo, $fusion['date_activite'], $personne);
}

/**
 * Annule une fusion : la personne n'est plus co-participante de l'activité existante, et sa déclaration
 * redevient une activité séparée (en brouillon), avec les co-participants qu'elle avait indiqués.
 * La fusion reste dans la table (annule_le rempli) : la trace est conservée.
 * Renvoie l'identifiant de l'activité rétablie, ou 0 si la fusion n'existe pas, n'est pas à elle ou est déjà annulée.
 * Lève une PeriodeGeleeException si l'une des deux périodes est gelée.
 */
function annulerFusion(PDO $pdo, int $fusionId, int $personnelId, string $nomPersonne): int
{
    $fusion = ligneJournal($pdo, 'fusion_activite', ['id' => $fusionId]);
    if ($fusion === null || (int) $fusion['personnel_id'] !== $personnelId || $fusion['annule_le'] !== null) {
        return 0;
    }
    $gel = gelEmpechantAnnulation($pdo, $fusion);
    if ($gel !== null) {
        throw new PeriodeGeleeException(messagePeriodeGelee($gel));
    }

    $pdo->beginTransaction();
    // 1. La personne n'est plus co-participante de l'activité existante (l'alerte liée part avec, ON DELETE CASCADE).
    $participation = ligneJournal($pdo, 'activite_participant', [
        'activite_id' => (int) $fusion['activite_id'],
        'personnel_id' => $personnelId,
    ]);
    if ($participation !== null) {
        $requete = $pdo->prepare('DELETE FROM activite_participant WHERE id = :id');
        $requete->execute(['id' => (int) $participation['id']]);
        journaliserChangement($pdo, 'activite_participant', ['id' => (int) $participation['id']], $participation);
    }

    // 2. Sa déclaration redevient une activité collective séparée, avec ses co-participants.
    $nouvelleId = insererActivite($pdo, [
        'personnel_id' => $personnelId,
        'titre' => $fusion['titre'],
        'description' => $fusion['description'],
        'date_activite' => $fusion['date_activite'],
        'est_collective' => true,
        'type_activite_id' => $fusion['type_activite_id'],
        'structure_id' => $fusion['structure_id'],
    ]);
    $requete = $pdo->prepare('SELECT personnel_id, role FROM fusion_participant WHERE fusion_id = :fusion ORDER BY id');
    $requete->execute(['fusion' => $fusionId]);
    foreach ($requete->fetchAll() as $participant) {
        ajouterParticipant($pdo, $nouvelleId, $fusion['titre'], (int) $participant['personnel_id'], $participant['role'], $nomPersonne);
    }

    // 3. La fusion est marquée comme annulée : la ligne reste, avec l'activité rétablie.
    $requete = $pdo->prepare(
        'UPDATE fusion_activite SET annule_le = CURRENT_TIMESTAMP, activite_retablie_id = :nouvelle WHERE id = :id'
    );
    $requete->execute(['nouvelle' => $nouvelleId, 'id' => $fusionId]);
    journaliserChangement($pdo, 'fusion_activite', ['id' => $fusionId], $fusion);

    $activite = ligneJournal($pdo, 'activite', ['id' => (int) $fusion['activite_id']]);
    alerterDeclarant($pdo, (int) $activite['personnel_id'], 'Fusion annulée',
        $nomPersonne . ' a annulé la fusion de sa déclaration avec votre activité « ' . $activite['titre']
        . ' » : les deux activités sont de nouveau séparées.', null);
    $pdo->commit();
    return $nouvelleId;
}

/** Envoie une alerte au déclarant d'une activité (page « Mes alertes »). */
function alerterDeclarant(PDO $pdo, int $declarantId, string $titre, string $message, ?int $participationId): void
{
    $requete = $pdo->prepare(
        "INSERT INTO notification (personnel_id, titre, message, type_notification, activite_participant_id)
         VALUES (:personnel, :titre, :message, 'FUSION', :participation)"
    );
    $requete->execute([
        'personnel' => $declarantId,
        'titre' => $titre,
        'message' => $message,
        'participation' => $participationId,
    ]);
}
