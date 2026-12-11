<?php
// model/relance.php
// US-22 : relances d'inactivité, rappels d'échéance et rappels d'appels à projets.
//
// Règles :
//  - un compte désactivé ne reçoit jamais de relance ;
//  - une seule relance récente par personne (tous types confondus), sauf pour un appel à projets
//    où on évite seulement d'envoyer deux fois le même rappel ;
//  - plus de rappel quand l'échéance est passée ou quand la campagne est clôturée avant terme ;
//  - les durées se règlent depuis l'application (table reglage_relance) ;
//  - l'envoi peut être automatique : scripts/relances_automatiques.php, lancé par cron, appelle
//    lancerEnvoiAutomatique() qui n'envoie que si la périodicité choisie est écoulée.
//

/** Valeurs utilisées tant que personne n'a rien réglé (ce sont aussi les valeurs de départ de la table). */
const REGLAGES_RELANCE_PAR_DEFAUT = [
    'seuil_inactivite_jours' => 30,     // sans nouvelle activité depuis ... jours => relance d'inactivité
    'fenetre_rappel_jours' => 7,        // rappel pour les échéances qui tombent dans les ... prochains jours
    'delai_entre_relances_jours' => 7,  // pas de seconde relance avant ... jours
    'envoi_automatique' => false,
    'periodicite_envoi_jours' => 7,
    'dernier_envoi_auto' => null,
];

const DUREE_MAX_REGLAGE_JOURS = 365;
const TITRE_APPEL_PROJETS_MAX = 255;

/** Réglages enregistrés. Si la table est vide, on retombe sur les valeurs par défaut. */
function reglagesRelance(PDO $pdo): array
{
    $requete = $pdo->prepare(
        'SELECT seuil_inactivite_jours, fenetre_rappel_jours, delai_entre_relances_jours,
                envoi_automatique, periodicite_envoi_jours, dernier_envoi_auto
         FROM reglage_relance WHERE id = 1'
    );
    $requete->execute();
    $ligne = $requete->fetch();
    if (!$ligne) {
        return REGLAGES_RELANCE_PAR_DEFAUT;
    }
    foreach (['seuil_inactivite_jours', 'fenetre_rappel_jours', 'delai_entre_relances_jours', 'periodicite_envoi_jours'] as $nom) {
        $ligne[$nom] = (int) $ligne[$nom];
    }
    $ligne['envoi_automatique'] = (bool) $ligne['envoi_automatique'];
    return $ligne;
}

/**
 * Vérifie les valeurs du formulaire des réglages. Renvoie [valeurs, erreurs] :
 * chaque durée doit être un nombre entier de jours entre 1 et DUREE_MAX_REGLAGE_JOURS.
 */
function validerReglagesRelance(array $saisie): array
{
    $libelles = [
        'seuil_inactivite_jours' => "La durée d'inactivité",
        'fenetre_rappel_jours' => "Le délai avant l'échéance",
        'delai_entre_relances_jours' => "Le délai entre deux relances",
        'periodicite_envoi_jours' => "La périodicité de l'envoi automatique",
    ];
    $valeurs = [];
    $erreurs = [];
    foreach ($libelles as $nom => $libelle) {
        $brut = trim((string) ($saisie[$nom] ?? ''));
        if (!ctype_digit($brut) || strlen($brut) > 4 || (int) $brut < 1 || (int) $brut > DUREE_MAX_REGLAGE_JOURS) {
            $erreurs[] = $libelle . ' doit être un nombre entier de jours, entre 1 et ' . DUREE_MAX_REGLAGE_JOURS . '.';
            continue;
        }
        $valeurs[$nom] = (int) $brut;
    }
    $valeurs['envoi_automatique'] = !empty($saisie['envoi_automatique']);
    return [$valeurs, $erreurs];
}

/** Enregistre les réglages (valeurs déjà validées) et trace la modification dans le journal. */
function enregistrerReglagesRelance(PDO $pdo, array $valeurs): void
{
    $avant = ligneJournal($pdo, 'reglage_relance', ['id' => 1]);
    if ($avant === null) {
        $creation = $pdo->prepare('INSERT INTO reglage_relance (id) VALUES (1)');
        $creation->execute();
    }
    $requete = $pdo->prepare(
        'UPDATE reglage_relance
         SET seuil_inactivite_jours = :seuil, fenetre_rappel_jours = :fenetre,
             delai_entre_relances_jours = :delai, envoi_automatique = :auto,
             periodicite_envoi_jours = :periodicite
         WHERE id = 1'
    );
    $requete->bindValue('seuil', $valeurs['seuil_inactivite_jours'], PDO::PARAM_INT);
    $requete->bindValue('fenetre', $valeurs['fenetre_rappel_jours'], PDO::PARAM_INT);
    $requete->bindValue('delai', $valeurs['delai_entre_relances_jours'], PDO::PARAM_INT);
    $requete->bindValue('auto', $valeurs['envoi_automatique'], PDO::PARAM_BOOL);
    $requete->bindValue('periodicite', $valeurs['periodicite_envoi_jours'], PDO::PARAM_INT);
    $requete->execute();
    journaliserChangement($pdo, 'reglage_relance', ['id' => 1], $avant);
}

/**
 * Vrai si l'envoi automatique est activé et que la périodicité est écoulée depuis le dernier passage
 * (ou s'il n'y a encore jamais eu de passage). $maintenant : date et heure au format Y-m-d H:i:s.
 */
function envoiAutomatiqueDu(array $reglages, string $maintenant): bool
{
    if (empty($reglages['envoi_automatique'])) {
        return false;
    }
    if (empty($reglages['dernier_envoi_auto'])) {
        return true;
    }
    $prochain = strtotime($reglages['dernier_envoi_auto'] . ' +' . (int) $reglages['periodicite_envoi_jours'] . ' days');
    return $prochain !== false && $prochain <= strtotime($maintenant);
}

/** Date et heure d'il y a $jours jours, au format attendu par PostgreSQL (calculée en PHP). */
function ilYa(int $jours): string
{
    return date('Y-m-d H:i:s', strtotime("-$jours days"));
}

/** Personnels actifs sans activité récente et sans relance récente. */
function personnelsInactifsARelancer(PDO $pdo, ?array $reglages = null): array
{
    $reglages ??= reglagesRelance($pdo);
    $requete = $pdo->prepare(
        "SELECT p.id, p.nom, p.nom_usage, p.prenom, p.identifiant_scientifique,
                (SELECT MAX(a.cree_le) FROM activite a WHERE a.personnel_id = p.id) AS derniere_activite
         FROM personnel p
         WHERE p.est_actif = TRUE
           AND NOT EXISTS (
               SELECT 1 FROM activite a
               WHERE a.personnel_id = p.id
                 AND a.cree_le >= :depuis_activite)
           AND NOT EXISTS (
               SELECT 1 FROM relance r
               WHERE r.personnel_id = p.id
                 AND r.envoyee_le >= :depuis_relance)
         ORDER BY p.nom, p.prenom"
    );
    $requete->execute([
        'depuis_activite' => ilYa($reglages['seuil_inactivite_jours']),
        'depuis_relance' => ilYa($reglages['delai_entre_relances_jours']),
    ]);
    return $requete->fetchAll();
}

/**
 * Personnels à qui rappeler une échéance : campagne ouverte, non clôturée, qui se termine bientôt,
 * et personne n'a encore soumis d'activité sur sa période. Une ligne par personne (échéance la plus proche).
 */
function rappelsEcheanceARelancer(PDO $pdo, ?array $reglages = null): array
{
    $reglages ??= reglagesRelance($pdo);
    // Toutes les échéances proches pour chaque personne, de la plus proche à la plus lointaine.
    $requete = $pdo->prepare(
        "SELECT p.id, p.nom, p.nom_usage, p.prenom, p.identifiant_scientifique,
                c.id AS campagne_id, c.titre AS campagne_titre, c.date_fin
         FROM campagne c
         JOIN personnel p ON p.est_actif = TRUE
         WHERE c.est_actif = TRUE
           AND c.date_debut <= CURRENT_DATE
           AND c.date_fin >= CURRENT_DATE
           AND c.date_fin <= CURRENT_DATE + CAST(:fenetre AS integer)
           AND NOT EXISTS (
               SELECT 1 FROM activite a
               WHERE a.personnel_id = p.id AND a.statut = 'soumise'
                 AND a.date_activite BETWEEN c.date_debut AND c.date_fin)
           AND NOT EXISTS (
               SELECT 1 FROM relance r
               WHERE r.personnel_id = p.id
                 AND r.envoyee_le >= :depuis_relance)
         ORDER BY c.date_fin, p.nom, p.prenom, p.id, c.id"
    );
    $requete->execute(['fenetre' => $reglages['fenetre_rappel_jours'], 'depuis_relance' => ilYa($reglages['delai_entre_relances_jours'])]);

    // Une seule ligne par personne : comme les lignes sont triées par échéance,
    // la première rencontrée pour une personne est son échéance la plus proche
    // (si deux campagnes finissent le même jour, celle créée en premier).
    $rappels = [];
    foreach ($requete->fetchAll() as $ligne) {
        if (!isset($rappels[$ligne['id']])) {
            $rappels[$ligne['id']] = $ligne;
        }
    }
    return array_values($rappels);
}

/**
 * Enregistre la relance et crée l'alerte de la personne. Renvoie false si elle n'a pas été envoyée
 * (compte désactivé, relance récente déjà envoyée, campagne clôturée ou échue, appel retiré ou échu).
 * Les conditions sont revérifiées dans la requête : l'état de la base fait foi, pas la page affichée.
 * $envoyePar = null pour un envoi automatique. $appelId : rappel d'un appel à projets (la personne doit
 * en être destinataire ; seul un rappel du même appel, récent, bloque l'envoi).
 */
function envoyerRelance(
    PDO $pdo,
    int $personnelId,
    string $type,
    ?int $campagneId,
    string $titre,
    string $message,
    ?int $envoyePar,
    ?array $reglages = null,
    ?int $appelId = null
): bool {
    $reglages ??= reglagesRelance($pdo);
    $depuis = ilYa($reglages['delai_entre_relances_jours']);

    if ($appelId !== null) {
        $sql = "INSERT INTO relance (personnel_id, campagne_id, appel_projets_id, type_relance, envoyee_par)
                SELECT p.id, NULL, :appel, :type, :par
                FROM personnel p
                JOIN appel_projets_destinataire d ON d.personnel_id = p.id AND d.appel_projets_id = :appel2
                JOIN appel_projets a ON a.id = d.appel_projets_id
                WHERE p.id = :id
                  AND p.est_actif = TRUE
                  AND a.est_actif = TRUE
                  AND a.date_retour >= CURRENT_DATE
                  AND NOT EXISTS (
                      SELECT 1 FROM relance r
                      WHERE r.personnel_id = p.id
                        AND r.appel_projets_id = a.id
                        AND r.envoyee_le >= :depuis_relance)";
        $params = [
            'appel' => $appelId,
            'appel2' => $appelId,
            'type' => $type,
            'par' => $envoyePar,
            'id' => $personnelId,
            'depuis_relance' => $depuis,
        ];
    } else {
        $sql = "INSERT INTO relance (personnel_id, campagne_id, type_relance, envoyee_par)
                SELECT p.id, CAST(:campagne AS integer), :type, :par
                FROM personnel p
                WHERE p.id = :id
                  AND p.est_actif = TRUE
                  AND NOT EXISTS (
                      SELECT 1 FROM relance r
                      WHERE r.personnel_id = p.id
                        AND r.envoyee_le >= :depuis_relance)";
        $params = [
            'campagne' => $campagneId,
            'type' => $type,
            'par' => $envoyePar,
            'id' => $personnelId,
            'depuis_relance' => $depuis,
        ];
        if ($campagneId !== null) {
            $sql .= " AND EXISTS (
                          SELECT 1 FROM campagne c
                          WHERE c.id = :campagne2 AND c.est_actif = TRUE AND c.date_fin >= CURRENT_DATE)";
            $params['campagne2'] = $campagneId;
        }
    }

    $pdo->beginTransaction();
    $insertion = $pdo->prepare($sql);
    $insertion->execute($params);
    if ($insertion->rowCount() === 0) {
        $pdo->rollBack();
        return false;
    }

    $types_notification = [
        'INACTIVITE' => 'RELANCE_INACTIVITE',
        'RAPPEL_ECHEANCE' => 'RAPPEL_ECHEANCE',
        'RAPPEL_APPEL_PROJETS' => 'RAPPEL_APPEL_PROJETS',
    ];
    $notification = $pdo->prepare(
        'INSERT INTO notification (personnel_id, titre, message, type_notification)
         VALUES (:personnel, :titre, :message, :type)'
    );
    $notification->execute([
        'personnel' => $personnelId,
        'titre' => $titre,
        'message' => $message,
        'type' => $types_notification[$type] ?? 'RAPPEL_ECHEANCE',
    ]);
    $pdo->commit();
    return true;
}

// ---------- Appels à projets ----------

/** Vérifie la saisie d'un appel à projets. Renvoie la liste des erreurs (vide si tout est bon). */
function validerAppelProjets(string $titre, string $dateRetour, array $destinataires, ?string $aujourdhui = null): array
{
    $aujourdhui ??= date('Y-m-d');
    $erreurs = [];
    if ($titre === '') {
        $erreurs[] = "Le titre de l'appel à projets est obligatoire.";
    } elseif (tropLong($titre, TITRE_APPEL_PROJETS_MAX)) {
        $erreurs[] = 'Le titre est trop long (' . TITRE_APPEL_PROJETS_MAX . ' caractères au maximum).';
    }
    if (!dateValide($dateRetour)) {
        $erreurs[] = 'La date de retour est invalide.';
    } elseif ($dateRetour < $aujourdhui) {
        $erreurs[] = 'La date de retour ne peut pas être dans le passé.';
    }
    if (!$destinataires) {
        $erreurs[] = 'Choisissez au moins un personnel concerné par cet appel.';
    }
    return $erreurs;
}

/**
 * Crée l'appel et ses destinataires. Seuls les comptes actifs sont gardés (un identifiant inconnu
 * ou désactivé est ignoré). Renvoie l'identifiant de l'appel.
 */
function creerAppelProjets(PDO $pdo, string $titre, string $dateRetour, array $destinataires, ?int $creePar): int
{
    $pdo->beginTransaction();
    try {
        $insertion = $pdo->prepare(
            'INSERT INTO appel_projets (titre, date_retour, cree_par) VALUES (:titre, :date_retour, :par) RETURNING id'
        );
        $insertion->execute(['titre' => $titre, 'date_retour' => $dateRetour, 'par' => $creePar]);
        $id = (int) $insertion->fetchColumn();

        $lien = $pdo->prepare(
            'INSERT INTO appel_projets_destinataire (appel_projets_id, personnel_id)
             SELECT :appel, p.id FROM personnel p WHERE p.id = :personnel AND p.est_actif = TRUE
             ON CONFLICT DO NOTHING'
        );
        foreach (array_unique(array_map('intval', $destinataires)) as $personnelId) {
            $lien->execute(['appel' => $id, 'personnel' => $personnelId]);
        }
        journaliserChangement($pdo, 'appel_projets', ['id' => $id], null);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $id;
}

/** Retire un appel : il n'est pas supprimé, ses rappels s'arrêtent. Renvoie false s'il n'existe pas ou est déjà retiré. */
function retirerAppelProjets(PDO $pdo, int $id): bool
{
    $avant = ligneJournal($pdo, 'appel_projets', ['id' => $id]);
    if ($avant === null || !$avant['est_actif']) {
        return false;
    }
    $requete = $pdo->prepare('UPDATE appel_projets SET est_actif = FALSE WHERE id = :id');
    $requete->execute(['id' => $id]);
    journaliserChangement($pdo, 'appel_projets', ['id' => $id], $avant);
    return true;
}

/** Appels à projets non retirés dont la date de retour n'est pas passée, avec le nombre de destinataires. */
function appelsProjetsEnCours(PDO $pdo): array
{
    $requete = $pdo->prepare(
        'SELECT a.id, a.titre, a.date_retour,
                (SELECT COUNT(*) FROM appel_projets_destinataire d WHERE d.appel_projets_id = a.id) AS nb_destinataires
         FROM appel_projets a
         WHERE a.est_actif = TRUE AND a.date_retour >= CURRENT_DATE
         ORDER BY a.date_retour, a.id'
    );
    $requete->execute();
    return $requete->fetchAll();
}

/** Personnels actifs, pour choisir les destinataires d'un appel. */
function personnelsActifsPourAppel(PDO $pdo): array
{
    $requete = $pdo->prepare(
        'SELECT id, nom, nom_usage, prenom, identifiant_scientifique
         FROM personnel WHERE est_actif = TRUE ORDER BY nom, prenom, id'
    );
    $requete->execute();
    return $requete->fetchAll();
}

/**
 * Rappels d'appels à projets à envoyer : appel non retiré, date de retour dans la fenêtre de rappel
 * (aujourd'hui compris, jamais dans le passé), destinataire au compte actif, pas déjà rappelé récemment pour cet appel.
 */
function rappelsAppelsProjetsARelancer(PDO $pdo, ?array $reglages = null): array
{
    $reglages ??= reglagesRelance($pdo);
    $requete = $pdo->prepare(
        "SELECT p.id, p.nom, p.nom_usage, p.prenom, p.identifiant_scientifique,
                a.id AS appel_id, a.titre AS appel_titre, a.date_retour
         FROM appel_projets a
         JOIN appel_projets_destinataire d ON d.appel_projets_id = a.id
         JOIN personnel p ON p.id = d.personnel_id AND p.est_actif = TRUE
         WHERE a.est_actif = TRUE
           AND a.date_retour >= CURRENT_DATE
           AND a.date_retour <= CURRENT_DATE + CAST(:fenetre AS integer)
           AND NOT EXISTS (
               SELECT 1 FROM relance r
               WHERE r.personnel_id = p.id
                 AND r.appel_projets_id = a.id
                 AND r.envoyee_le >= :depuis_relance)
         ORDER BY a.date_retour, a.id, p.nom, p.prenom, p.id"
    );
    $requete->execute(['fenetre' => $reglages['fenetre_rappel_jours'], 'depuis_relance' => ilYa($reglages['delai_entre_relances_jours'])]);
    return $requete->fetchAll();
}

// ---------- Envois (utilisés par la page et par le script automatique) ----------

/** Envoie la relance d'inactivité à tous ceux qui doivent la recevoir. Renvoie le nombre de relances envoyées. */
function envoyerRelancesInactivite(PDO $pdo, ?int $envoyePar, ?array $reglages = null): int
{
    $reglages ??= reglagesRelance($pdo);
    $envoyees = 0;
    // Les destinataires sont recalculés ici : on ne se fie jamais à une liste affichée plus tôt.
    foreach (personnelsInactifsARelancer($pdo, $reglages) as $p) {
        $envoyees += envoyerRelance(
            $pdo,
            (int) $p['id'],
            'INACTIVITE',
            null,
            'Relance : aucune activité déclarée',
            "Vous n'avez déclaré aucune activité depuis plus de " . $reglages['seuil_inactivite_jours']
            . ' jours. Pensez à saisir vos activités.',
            $envoyePar,
            $reglages
        ) ? 1 : 0;
    }
    return $envoyees;
}

/** Envoie les rappels d'échéance de campagne. Renvoie le nombre de rappels envoyés. */
function envoyerRappelsEcheance(PDO $pdo, ?int $envoyePar, ?array $reglages = null): int
{
    $reglages ??= reglagesRelance($pdo);
    $envoyees = 0;
    foreach (rappelsEcheanceARelancer($pdo, $reglages) as $p) {
        $envoyees += envoyerRelance(
            $pdo,
            (int) $p['id'],
            'RAPPEL_ECHEANCE',
            (int) $p['campagne_id'],
            'Rappel : échéance de la campagne « ' . $p['campagne_titre'] . ' »',
            'La campagne « ' . $p['campagne_titre'] . ' » se termine le ' . dateFr($p['date_fin'])
            . ". Vous n'avez pas encore soumis d'activité sur cette période.",
            $envoyePar,
            $reglages
        ) ? 1 : 0;
    }
    return $envoyees;
}

/** Envoie les rappels de date de retour des appels à projets. Renvoie le nombre de rappels envoyés. */
function envoyerRappelsAppelsProjets(PDO $pdo, ?int $envoyePar, ?array $reglages = null): int
{
    $reglages ??= reglagesRelance($pdo);
    $envoyees = 0;
    foreach (rappelsAppelsProjetsARelancer($pdo, $reglages) as $p) {
        $envoyees += envoyerRelance(
            $pdo,
            (int) $p['id'],
            'RAPPEL_APPEL_PROJETS',
            null,
            "Rappel : appel à projets « " . $p['appel_titre'] . ' »',
            "La date de retour de l'appel à projets « " . $p['appel_titre'] . ' » est le ' . dateFr($p['date_retour']) . '.',
            $envoyePar,
            $reglages,
            (int) $p['appel_id']
        ) ? 1 : 0;
    }
    return $envoyees;
}

/**
 * Passage automatique (appelé par scripts/relances_automatiques.php). N'envoie rien si l'envoi automatique
 * est désactivé ou si la périodicité n'est pas écoulée. Renvoie null dans ce cas, sinon le nombre d'envois par type.
 * Les envois automatiques n'ont pas d'expéditeur (envoyee_par vide).
 */
function lancerEnvoiAutomatique(PDO $pdo, ?string $maintenant = null): ?array
{
    $maintenant ??= date('Y-m-d H:i:s');
    $reglages = reglagesRelance($pdo);
    if (!envoiAutomatiqueDu($reglages, $maintenant)) {
        return null;
    }
    $resultat = [
        'inactivite' => envoyerRelancesInactivite($pdo, null, $reglages),
        'echeance' => envoyerRappelsEcheance($pdo, null, $reglages),
        'appels_projets' => envoyerRappelsAppelsProjets($pdo, null, $reglages),
    ];

    $avant = ligneJournal($pdo, 'reglage_relance', ['id' => 1]);
    $requete = $pdo->prepare('UPDATE reglage_relance SET dernier_envoi_auto = :maintenant WHERE id = 1');
    $requete->execute(['maintenant' => $maintenant]);
    journaliserChangement($pdo, 'reglage_relance', ['id' => 1], $avant);
    return $resultat;
}

function dernieresRelances(PDO $pdo, int $limite = 20): array
{
    $requete = $pdo->prepare(
        'SELECT r.id, r.type_relance, r.envoyee_le, c.titre AS campagne_titre, a.titre AS appel_titre,
                p.nom, p.nom_usage, p.prenom, p.identifiant_scientifique
         FROM relance r
         JOIN personnel p ON p.id = r.personnel_id
         LEFT JOIN campagne c ON c.id = r.campagne_id
         LEFT JOIN appel_projets a ON a.id = r.appel_projets_id
         ORDER BY r.envoyee_le DESC, r.id DESC
         LIMIT ' . (int) $limite
    );
    $requete->execute();
    return $requete->fetchAll();
}
