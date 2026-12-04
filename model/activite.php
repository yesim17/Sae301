<?php
// model/activite.php
// Déclaration, recherche et consultation des activités.

require_once __DIR__ . '/participation.php';
require_once __DIR__ . '/journal.php';
require_once __DIR__ . '/gel.php';

const STATUTS_ACTIVITE = [
    'brouillon' => 'Brouillon',
    'soumise'   => 'Soumise',
];

/**
 * Catégories du catalogue, dans l'ordre du menu (colonne type_activite.categorie, changelog 09).
 * Mêmes valeurs que la contrainte chk_type_activite_categorie.
 */
const CATEGORIES_ACTIVITE = [
    'Activités individuelles',
    'Publications',
    'Encadrement doctoral',
    'Contrats et financements',
    'Production technique',
    'Rayonnement',
    'Responsabilités',
];

/**
 * Champs propres à chaque type du catalogue (table type_activite, colonne code).
 * Un type absent de cette liste n'affiche que les champs communs.
 * La BDD n'a pas de colonnes pour ces champs : ils sont enregistrés en tête de la description.
 * Formats : texte, nombre (positif) ou date (AAAA-MM-JJ, saisie avec un calendrier).
 */
const CHAMPS_PAR_TYPE = [
    'ENS' => [
        'volume_horaire' => ['libelle' => 'Volume horaire (heures)', 'format' => 'nombre', 'obligatoire' => true],
        'formation'      => ['libelle' => 'Formation ou groupe', 'format' => 'texte', 'obligatoire' => false],
    ],
    'RECH' => [
        'publication' => ['libelle' => 'Publication ou projet', 'format' => 'texte', 'obligatoire' => true],
        'reference'   => ['libelle' => 'Référence (DOI, URL)', 'format' => 'texte', 'obligatoire' => false],
    ],
    'ADM' => [
        'mission' => ['libelle' => 'Mission ou instance', 'format' => 'texte', 'obligatoire' => true],
    ],

    // Nouveaux types d'activités
    'PROJ_RECH' => [
        'intitule_projet' => ['libelle' => 'Intitulé du projet', 'format' => 'texte', 'obligatoire' => true],
        'volume_horaire'  => ['libelle' => 'Volume horaire estimé (heures)', 'format' => 'nombre', 'obligatoire' => false],
    ],
    'CONF_INVITE' => [
        'nom_conference' => ['libelle' => 'Nom de la conférence', 'format' => 'texte', 'obligatoire' => true],
        'lieu'           => ['libelle' => 'Lieu / Ville', 'format' => 'texte', 'obligatoire' => true],
    ],
    'PRES_SESSION' => [
        'nom_congres' => ['libelle' => 'Nom du congrès ou de l`événement', 'format' => 'texte', 'obligatoire' => true],
        'intitule_session' => ['libelle' => 'Intitulé de la session présidée', 'format' => 'texte', 'obligatoire' => false],
    ],
    'RELECTURE_ART' => [
        'nom_revue' => ['libelle' => 'Nom de la revue ou de la conférence', 'format' => 'texte', 'obligatoire' => true],
        'nombre_papiers' => ['libelle' => 'Nombre d`articles relus', 'format' => 'nombre', 'obligatoire' => false],
    ],
    'ORG_EVENT' => [
        'nom_evenement' => ['libelle' => 'Nom de l`événement', 'format' => 'texte', 'obligatoire' => true]
    ],
    'GEST_PLAT' => [
        'nom_plateforme' => ['libelle' => 'Nom de la plateforme', 'format' => 'texte', 'obligatoire' => true],
        'volume_horaire' => ['libelle' => 'Volume horaire de gestion', 'format' => 'nombre', 'obligatoire' => false],
    ],
    'COMITE_SELECT' => [
        'intitule_poste' => ['libelle' => 'Intitulé du poste / Concours', 'format' => 'texte', 'obligatoire' => true],
        'etablissement'  => ['libelle' => 'Établissement concerné', 'format' => 'texte', 'obligatoire' => false],
    ],
    'EXP_DOSSIER' => [
        'type_dossier' => ['libelle' => 'Type de dossier évalué', 'format' => 'texte', 'obligatoire' => true],
        'reference'    => ['libelle' => 'Référence ou organisme mandataire', 'format' => 'texte', 'obligatoire' => false],
    ],
    'ENCADR_PARTAGE' => [
        'personne_encadree'  => ['libelle' => 'Personne ou projet encadré', 'format' => 'texte', 'obligatoire' => true],
        'nature_encadrement' => ['libelle' => "Nature de l'encadrement (thèse, stage, projet)", 'format' => 'texte', 'obligatoire' => false],
    ],

    // US-05 : production scientifique (changelog 09). Activités individuelles.
    'MANDAT' => [
        'instance'     => ['libelle' => 'Instance (conseil, comité, section CNU)', 'format' => 'texte', 'obligatoire' => true],
        'role_mandat'  => ['libelle' => "Rôle dans l'instance", 'format' => 'texte', 'obligatoire' => true],
        'debut_mandat' => ['libelle' => 'Début du mandat', 'format' => 'date', 'obligatoire' => true],
        'fin_mandat'   => ['libelle' => 'Fin du mandat', 'format' => 'date', 'obligatoire' => false],
    ],

    // Publications.
    'PUBLI_ARTICLE' => [
        'auteurs'      => ['libelle' => 'Auteurs', 'format' => 'texte', 'obligatoire' => true],
        'revue'        => ['libelle' => 'Revue', 'format' => 'texte', 'obligatoire' => true],
        'volume_pages' => ['libelle' => 'Volume, numéro et pages', 'format' => 'texte', 'obligatoire' => false],
        'doi_url'      => ['libelle' => 'DOI ou URL', 'format' => 'texte', 'obligatoire' => false],
    ],
    'PUBLI_COMM_ACTES' => [
        'auteurs'    => ['libelle' => 'Auteurs', 'format' => 'texte', 'obligatoire' => true],
        'conference' => ['libelle' => 'Conférence', 'format' => 'texte', 'obligatoire' => true],
        'pages'      => ['libelle' => 'Pages dans les actes', 'format' => 'texte', 'obligatoire' => false],
        'doi_url'    => ['libelle' => 'DOI ou URL', 'format' => 'texte', 'obligatoire' => false],
    ],
    'PUBLI_OUVRAGE' => [
        'auteurs' => ['libelle' => 'Auteurs', 'format' => 'texte', 'obligatoire' => true],
        'editeur' => ['libelle' => 'Éditeur', 'format' => 'texte', 'obligatoire' => true],
        'isbn'    => ['libelle' => 'ISBN', 'format' => 'texte', 'obligatoire' => false],
        'doi_url' => ['libelle' => 'DOI ou URL', 'format' => 'texte', 'obligatoire' => false],
    ],
    'PUBLI_CHAPITRE' => [
        'auteurs'       => ['libelle' => 'Auteurs', 'format' => 'texte', 'obligatoire' => true],
        'titre_ouvrage' => ['libelle' => "Titre de l'ouvrage", 'format' => 'texte', 'obligatoire' => true],
        'editeur'       => ['libelle' => 'Éditeur', 'format' => 'texte', 'obligatoire' => true],
        'pages'         => ['libelle' => 'Pages', 'format' => 'texte', 'obligatoire' => false],
        'isbn'          => ['libelle' => 'ISBN', 'format' => 'texte', 'obligatoire' => false],
    ],
    'PUBLI_PREPRINT' => [
        'auteurs' => ['libelle' => 'Auteurs', 'format' => 'texte', 'obligatoire' => true],
        'archive' => ['libelle' => 'Archive ouverte (HAL, arXiv)', 'format' => 'texte', 'obligatoire' => true],
        'doi_url' => ['libelle' => 'DOI ou URL', 'format' => 'texte', 'obligatoire' => true],
    ],
    'PUBLI_COMM_SANS_ACTES' => [
        'auteurs'    => ['libelle' => 'Auteurs', 'format' => 'texte', 'obligatoire' => true],
        'conference' => ['libelle' => 'Conférence ou séminaire', 'format' => 'texte', 'obligatoire' => true],
        'lieu'       => ['libelle' => 'Lieu', 'format' => 'texte', 'obligatoire' => false],
    ],

    // Encadrement doctoral.
    'THESE_ENCADREMENT' => [
        'doctorant'          => ['libelle' => 'Doctorant', 'format' => 'texte', 'obligatoire' => true],
        'sujet_these'        => ['libelle' => 'Sujet de la thèse', 'format' => 'texte', 'obligatoire' => true],
        'nature_encadrement' => ['libelle' => "Nature de l'encadrement (direction, co-direction, co-encadrement)", 'format' => 'texte', 'obligatoire' => true],
        'debut_these'        => ['libelle' => 'Date de début de la thèse', 'format' => 'date', 'obligatoire' => true],
    ],
    'SOUTENANCE' => [
        'diplome'       => ['libelle' => 'Diplôme (thèse ou HDR)', 'format' => 'texte', 'obligatoire' => true],
        'candidat'      => ['libelle' => 'Candidat', 'format' => 'texte', 'obligatoire' => true],
        'role_jury'     => ['libelle' => 'Rôle dans le jury (directeur, rapporteur, examinateur)', 'format' => 'texte', 'obligatoire' => false],
        'etablissement' => ['libelle' => 'Établissement', 'format' => 'texte', 'obligatoire' => false],
    ],

    // Contrats et financements.
    'CONTRAT' => [
        'appel_projets' => ['libelle' => 'Appel à projets', 'format' => 'texte', 'obligatoire' => true],
        'financeur'     => ['libelle' => 'Financeur', 'format' => 'texte', 'obligatoire' => true],
        'partenaires'   => ['libelle' => 'Partenaires', 'format' => 'texte', 'obligatoire' => false],
        'debut_contrat' => ['libelle' => 'Date de début', 'format' => 'date', 'obligatoire' => true],
        'fin_contrat'   => ['libelle' => 'Date de fin', 'format' => 'date', 'obligatoire' => false],
        'montant'       => ['libelle' => 'Montant global (euros)', 'format' => 'nombre', 'obligatoire' => false],
    ],

    // Production technique.
    'LOGICIEL' => [
        'nom_logiciel' => ['libelle' => 'Nom du logiciel', 'format' => 'texte', 'obligatoire' => true],
        'depot_url'    => ['libelle' => 'Dépôt ou URL', 'format' => 'texte', 'obligatoire' => true],
        'licence'      => ['libelle' => 'Licence', 'format' => 'texte', 'obligatoire' => false],
    ],
    'JEU_DONNEES' => [
        'nom_jeu'   => ['libelle' => 'Nom du jeu de données', 'format' => 'texte', 'obligatoire' => true],
        'depot_url' => ['libelle' => 'Dépôt ou URL', 'format' => 'texte', 'obligatoire' => true],
        'licence'   => ['libelle' => 'Licence', 'format' => 'texte', 'obligatoire' => false],
    ],
    'BREVET' => [
        'nom_brevet'    => ['libelle' => 'Intitulé du brevet', 'format' => 'texte', 'obligatoire' => true],
        'numero_brevet' => ['libelle' => 'Numéro de brevet', 'format' => 'texte', 'obligatoire' => true],
        'date_depot'    => ['libelle' => 'Date de dépôt', 'format' => 'date', 'obligatoire' => true],
        'depot_url'     => ['libelle' => 'Dépôt ou URL', 'format' => 'texte', 'obligatoire' => false],
    ],

    // Rayonnement.
    'EDITORIAL' => [
        'revue_collection'  => ['libelle' => 'Revue ou collection', 'format' => 'texte', 'obligatoire' => true],
        'nature_editoriale' => ['libelle' => "Nature (comité de rédaction, édition d'un numéro)", 'format' => 'texte', 'obligatoire' => true],
    ],
    'INVITE_MOBILITE' => [
        'etablissement' => ['libelle' => "Établissement d'accueil ou d'origine", 'format' => 'texte', 'obligatoire' => true],
        'nature_sejour' => ['libelle' => "Nature (chercheur invité, séjour à l'étranger)", 'format' => 'texte', 'obligatoire' => true],
        'pays'          => ['libelle' => 'Pays', 'format' => 'texte', 'obligatoire' => false],
        'duree_jours'   => ['libelle' => 'Durée (jours)', 'format' => 'nombre', 'obligatoire' => false],
    ],
    'VULGARISATION' => [
        'support'     => ['libelle' => 'Support (conférence grand public, presse, radio, site web)', 'format' => 'texte', 'obligatoire' => true],
        'public_vise' => ['libelle' => 'Public visé', 'format' => 'texte', 'obligatoire' => false],
        'lien'        => ['libelle' => 'Lien', 'format' => 'texte', 'obligatoire' => false],
    ],

    // Responsabilités.
    'RESP_COLLECTIVE' => [
        'instance' => ['libelle' => 'Instance (laboratoire, conseil, université)', 'format' => 'texte', 'obligatoire' => true],
        'fonction' => ['libelle' => 'Fonction occupée', 'format' => 'texte', 'obligatoire' => true],
    ],
    'RESP_PEDAGOGIQUE' => [
        'formation'             => ['libelle' => 'Formation', 'format' => 'texte', 'obligatoire' => true],
        'diplome'               => ['libelle' => 'Diplôme', 'format' => 'texte', 'obligatoire' => false],
        'nature_responsabilite' => ['libelle' => 'Nature de la responsabilité', 'format' => 'texte', 'obligatoire' => true],
    ],
];

/**
 * Regroupe les types du catalogue par catégorie, dans l'ordre de CATEGORIES_ACTIVITE, pour le menu.
 * Une catégorie sans type n'apparaît pas ; une catégorie inconnue est placée à la fin.
 */
function typesParCategorie(array $types): array
{
    $groupes = array_fill_keys(CATEGORIES_ACTIVITE, []);
    foreach ($types as $type) {
        $groupes[$type['categorie'] ?? 'Autres'][] = $type;
    }
    return array_filter($groupes);
}

/** Colonnes autorisées pour le tri (liste blanche : ces valeurs vont directement dans le SQL). */
const TRIS_ACTIVITE = [
    'date'   => 'a.date_activite',
    'titre'  => 'LOWER(a.titre)',
    'type'   => 'LOWER(t.libelle)',
    'nature' => 'a.est_collective',
    'statut' => 'a.statut',
];

/**
 * Dossier personnel : activités déclarées par la personne, ou auxquelles elle a confirmé sa participation.
 * Une participation en attente ou refusée n'y figure donc pas.
 */
function rechercherMesActivites(PDO $pdo, int $moi, array $filtres): array
{
    $sql = "SELECT a.id, a.titre, a.date_activite, a.est_collective, a.statut, a.personnel_id,
                   t.libelle AS type_libelle
            FROM activite a
            LEFT JOIN type_activite t ON t.id = a.type_activite_id
            WHERE (a.personnel_id = :moi1 OR EXISTS (
                      SELECT 1 FROM activite_participant ap
                      WHERE ap.activite_id = a.id AND ap.personnel_id = :moi2 AND ap.statut = 'CONFIRME'
                  ))";
    $params = ['moi1' => $moi, 'moi2' => $moi];

    if ($filtres['q'] !== '') {
        // ILIKE : comme LIKE, mais sans tenir compte des majuscules. Le mot cherché peut être
        // n'importe où dans le titre ou la description (d'où les % autour).
        // addcslashes() protège les caractères % et _ tapés par l'utilisateur, qui ont un sens pour LIKE.
        $sql .= ' AND (a.titre ILIKE :motif1 OR a.description ILIKE :motif2)';
        $motif = '%' . addcslashes($filtres['q'], '%_\\') . '%';
        $params += ['motif1' => $motif, 'motif2' => $motif];
    }
    if ($filtres['du'] !== '') {
        $sql .= ' AND a.date_activite >= :du';
        $params['du'] = $filtres['du'];
    }
    if ($filtres['au'] !== '') {
        $sql .= ' AND a.date_activite <= :au';
        $params['au'] = $filtres['au'];
    }
    if ($filtres['nature'] !== '') {
        $sql .= $filtres['nature'] === 'collective' ? ' AND a.est_collective' : ' AND NOT a.est_collective';
    }
    if ($filtres['type'] !== '') {
        $sql .= ' AND a.type_activite_id = :type';
        $params['type'] = $filtres['type'];
    }
    if ($filtres['statut'] !== '') {
        $sql .= ' AND a.statut = :statut';
        $params['statut'] = $filtres['statut'];
    }

    $colonne = TRIS_ACTIVITE[$filtres['tri']];
    $sens = $filtres['sens'] === 'asc' ? 'ASC' : 'DESC';
    $sql .= " ORDER BY $colonne $sens, a.id DESC";

    $requete = $pdo->prepare($sql);
    $requete->execute($params);
    return $requete->fetchAll();
}

/**
 * Crée l'activité, ses co-participants et leurs alertes : tout est enregistré, ou rien.
 * $a contient : personnel_id, titre, description, date_activite, est_collective, type_activite_id, structure_id.
 */
function creerActivite(PDO $pdo, array $a, array $participants, string $nomDeclarant): int
{
    // US-14 : pas de déclaration dans une période gelée (lève une PeriodeGeleeException).
    verifierPeriodeModifiable($pdo, $a['date_activite'], (int) $a['personnel_id']);
    $pdo->beginTransaction();
    $id = insererActivite($pdo, $a);
    foreach ($participants as $participant) {
        ajouterParticipant($pdo, $id, $a['titre'], $participant['personnel_id'], $participant['role'], $nomDeclarant);
    }
    $pdo->commit();
    return $id;
}

/**
 * Insère la ligne de l'activité et l'inscrit au journal, sans ouvrir de transaction :
 * c'est à la fonction qui l'appelle de le faire (creerActivite, ou annulerFusion pour l'US-08).
 */
function insererActivite(PDO $pdo, array $a): int
{
    $requete = $pdo->prepare(
        'INSERT INTO activite (personnel_id, titre, description, date_activite, est_collective,
                               type_activite_id, structure_id)
         VALUES (:personnel, :titre, :description, :date, :collective, :type, :structure)
         RETURNING id'
    );
    $requete->execute([
        'personnel' => $a['personnel_id'],
        'titre' => $a['titre'],
        'description' => $a['description'],
        'date' => $a['date_activite'],
        'collective' => $a['est_collective'] ? 'true' : 'false',
        'type' => $a['type_activite_id'],
        'structure' => $a['structure_id'],
    ]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'activite', ['id' => $id], null);
    return $id;
}

/**
 * Renvoie une activité si la personne a le droit de la voir, sinon null :
 * déclarant, participant, ou membre de la structure pour une activité collective.
 */
function trouverActiviteVisible(PDO $pdo, int $id, int $moi, ?int $structure): ?array
{
    $requete = $pdo->prepare(
        "SELECT a.*, t.libelle AS type_libelle, s.nom AS structure_nom,
                d.prenom, d.nom, d.nom_usage
         FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         LEFT JOIN structure s ON s.id = a.structure_id
         LEFT JOIN personnel d ON d.id = a.personnel_id
         WHERE a.id = :id AND (
             a.personnel_id = :moi1
             OR EXISTS (SELECT 1 FROM activite_participant ap
                        WHERE ap.activite_id = a.id AND ap.personnel_id = :moi2)
             OR (a.est_collective AND a.structure_id = :structure)
         )"
    );
    $requete->execute(['id' => $id, 'moi1' => $moi, 'moi2' => $moi, 'structure' => $structure]);
    return $requete->fetch() ?: null;
}

/**
 * Bilan d'équipe : activités collectives de la structure de la personne, ou auxquelles elle est liée.
 * Contrairement au dossier personnel, les participations en attente y figurent.
 */function bilanEquipe(PDO $pdo, int $personnelId, ?int $structureId = null): array
{
    $requete = $pdo->prepare(
        "SELECT DISTINCT a.*,
                t.libelle AS type_libelle,
                s.nom AS structure_nom,
                p.nom,
                p.nom_usage,
                p.prenom,
                p.identifiant_scientifique,
                p.nom AS declarant_nom,
                p.nom_usage AS declarant_nom_usage,
                p.prenom AS declarant_prenom,
                p.identifiant_scientifique AS declarant_identifiant
         FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         LEFT JOIN structure s ON s.id = a.structure_id
         JOIN personnel p ON p.id = a.personnel_id
         LEFT JOIN activite_participant ap ON ap.activite_id = a.id
         WHERE a.est_collective = TRUE
           AND (a.personnel_id = :personnel_id OR ap.personnel_id = :personnel_id)
         ORDER BY a.date_activite DESC, a.id DESC"
    );
    $requete->execute(['personnel_id' => $personnelId]);
    return $requete->fetchAll();
}

/** Soumet plusieurs brouillons en une fois. Seuls les brouillons du déclarant sont modifiés. */
function soumettreActivites(PDO $pdo, array $ids, int $declarant): int
{
    if (!$ids) {
        return 0;
    }
    // US-14 : les brouillons dont la période est gelée ne sont pas soumis (le contrôleur le signale).
    $ids = brouillonsNonGeles($pdo, $ids, $declarant);
    if (!$ids) {
        return 0;
    }
    // On garde chaque activité telle qu'elle était, pour le journal.
    $avant = [];
    foreach ($ids as $id) {
        $avant[$id] = ligneJournal($pdo, 'activite', ['id' => $id]);
    }

    $marques = implode(',', array_fill(0, count($ids), '?'));
    $requete = $pdo->prepare(
        "UPDATE activite SET statut = 'soumise', mis_a_jour_le = NOW()
         WHERE personnel_id = ? AND statut = 'brouillon' AND id IN ($marques)"
    );
    $requete->execute(array_merge([$declarant], $ids));

    // journaliserChangement() n'écrit rien pour une activité qui n'a pas changé (pas un brouillon, pas au déclarant).
    foreach ($ids as $id) {
        journaliserChangement($pdo, 'activite', ['id' => $id], $avant[$id]);
    }
    return $requete->rowCount();
}
