<?php
// model/rapport.php
// Rapport d'activités individuel : activités confirmées sur une période, gabarits liés au statut,
// contrôle de compatibilité et génération des exports.

// US-20 : exports Word (.docx), tableur (.xlsx) et LaTeX (.tex).
require_once __DIR__ . '/export.php';

/** Statut d'activité exclu du rapport définitif : un brouillon n'a pas encore été soumis. */
const STATUT_ACTIVITE_BROUILLON = 'brouillon';

/** Seule une participation confirmée fait entrer l'activité d'un collègue dans mon rapport. */
const STATUT_PARTICIPATION_CONFIRMEE = 'CONFIRME';

/**
 * Activités du rapport sur la période [dateDebut, dateFin], bornes incluses :
 * - celles que la personne a déclarées ;
 * - les activités collectives d'un collègue où sa participation est confirmée
 *   (une participation en attente ou refusée ne compte pas).
 * Les brouillons sont toujours exclus. Chaque activité n'apparaît qu'une fois : la jointure sur
 * activite_participant renvoie au plus une ligne (contrainte unique activite_id + personnel_id).
 *
 * Chaque ligne reçoit est_declarant (bool) et role_participation (rôle confirmé, ou null).
 * Une période inversée ou mal formée lève une exception (garde : le contrôleur valide déjà).
 */
function getActivitesConfirmees(PDO $pdo, int $personnelId, string $dateDebut, string $dateFin): array
{
    if (!dateValide($dateDebut) || !dateValide($dateFin)) {
        throw new InvalidArgumentException(t('rapport.erreur.dates_invalides'));
    }
    if ($dateDebut > $dateFin) {
        throw new InvalidArgumentException(t('rapport.erreur.ordre_dates'));
    }

    $requete = $pdo->prepare(
        'SELECT a.id, a.personnel_id, a.titre, a.description, a.date_activite, a.est_collective, a.statut,
                t.code AS type_code, t.libelle AS type_libelle, ap.role AS role_participation
         FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         LEFT JOIN activite_participant ap
                ON ap.activite_id = a.id AND ap.personnel_id = :participant AND ap.statut = :confirme
         WHERE (a.personnel_id = :personnel OR ap.id IS NOT NULL)
           AND a.date_activite BETWEEN :debut AND :fin
           AND a.statut <> :brouillon
         ORDER BY a.date_activite ASC, a.id ASC'
    );
    $requete->execute([
        'participant' => $personnelId,
        'confirme' => STATUT_PARTICIPATION_CONFIRMEE,
        'personnel' => $personnelId,
        'debut' => $dateDebut,
        'fin' => $dateFin,
        'brouillon' => STATUT_ACTIVITE_BROUILLON,
    ]);

    $activites = $requete->fetchAll();
    foreach ($activites as &$activite) {
        $activite['est_declarant'] = (int) $activite['personnel_id'] === $personnelId;
    }
    unset($activite);
    return $activites;
}

/** Ma place dans l'activité, pour le PDF et le CSV : « Déclarant » ou « Co-participant (rôle) ». */
function libelleParticipation(array $activite): string
{
    if ($activite['est_declarant'] ?? true) {
        return t('rapport.participation.declarant');
    }
    $role = trim((string) ($activite['role_participation'] ?? ''));
    return $role !== ''
        ? t('rapport.participation.coparticipant', ['%role%' => $role])
        : t('rapport.participation.coparticipant_sans_role');
}

// ---------- Statuts et gabarits ----------

/** Accents et ligatures retirés avant comparaison des statuts. */
const ACCENTS_STATUT = [
    'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
    'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
    'î' => 'i', 'ï' => 'i', 'í' => 'i',
    'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'õ' => 'o',
    'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
    'ÿ' => 'y', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', 'ñ' => 'n',
];

/** Marques d'écriture inclusive laissées seules après découpage : « Enseignant·e », « Maître(sse) ». */
const MOTS_INCLUSIFS_SEULS = ['e', 'es', 's', 'se', 'sse', 'ne', 'nes', 'ere'];

/**
 * Forme canonique d'un statut, pour que la correspondance gabarit / profil fonctionne quelle que
 * soit la variante stockée : casse, accents, genre (« Maîtresse de conférences ») et écriture
 * inclusive (« Enseignant·e·s », « Docteur(e) »).
 */
function normaliserStatut(string $statut): string
{
    $texte = mb_strtolower(trim($statut), 'UTF-8');
    $texte = strtr($texte, ACCENTS_STATUT);
    // Séparateurs : tiret, barre oblique (« Etudiant/Dev »), parenthèses et points médians inclusifs.
    $texte = strtr($texte, [
        '·' => ' ', '•' => ' ', '’' => ' ', "'" => ' ', '(' => ' ', ')' => ' ',
        '[' => ' ', ']' => ' ', '/' => ' ', '_' => ' ', '-' => ' ',
    ]);
    $texte = preg_replace('/\s+/u', ' ', $texte) ?? $texte;

    $mots = [];
    foreach (explode(' ', trim($texte)) as $mot) {
        if ($mot === '') {
            continue;
        }
        $mot = motAuMasculin($mot);
        if (in_array($mot, MOTS_INCLUSIFS_SEULS, true)) {
            continue;
        }
        $mots[] = $mot;
    }
    return implode(' ', $mots);
}

/** Ramène un mot à sa forme masculine de référence. L'ordre des règles compte (formes longues d'abord). */
function motAuMasculin(string $mot): string
{
    $regles = [
        'ienne' => 'ien',   // technicienne -> technicien
        'trice' => 'teur',  // administratrice -> administrateur
        'euse'  => 'eur',   // chercheuse -> chercheur
        'esse'  => 'e',     // maitresse -> maitre
        'ante'  => 'ant',   // enseignante, doctorante, etudiante
        'ente'  => 'ent',   // presidente -> president
        'eure'  => 'eur',   // ingenieure -> ingenieur
        'iere'  => 'ier',   // infirmiere -> infirmier
        'ive'   => 'if',    // applicative -> applicatif
    ];
    foreach ($regles as $feminin => $masculin) {
        $longueur = mb_strlen($feminin);
        if (mb_strlen($mot) > $longueur + 1 && mb_substr($mot, -$longueur) === $feminin) {
            return mb_substr($mot, 0, -$longueur) . $masculin;
        }
    }
    return $mot;
}

/**
 * Statuts détenus par une personne, du plus récent au plus ancien.
 * L'historique est la source de vérité ; à défaut (profil antérieur à la migration), le statut
 * courant du profil est utilisé.
 */
function statutsDuPersonnel(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT statut FROM personnel_statut_historique
         WHERE personnel_id = :personnel
         ORDER BY date_debut DESC, id DESC'
    );
    $requete->execute(['personnel' => $personnelId]);
    $statuts = $requete->fetchAll(PDO::FETCH_COLUMN);

    if (!$statuts) {
        $requete = $pdo->prepare('SELECT statut FROM personnel WHERE id = :personnel');
        $requete->execute(['personnel' => $personnelId]);
        $statuts = array_filter([$requete->fetchColumn()]);
    }
    return array_values(array_unique(array_filter($statuts, 'is_string')));
}

/**
 * Gabarits utilisables par une personne : ceux de son statut actuel, puis ceux de ses statuts
 * antérieurs (marqués « retroactif »). Un gabarit d'un statut jamais détenu n'est pas proposé.
 */
function gabaritsDisponibles(PDO $pdo, int $personnelId, string $statutActuel): array
{
    $canoniques = array_map('normaliserStatut', array_merge(statutsDuPersonnel($pdo, $personnelId), [$statutActuel]));
    $actuel = normaliserStatut($statutActuel);

    $gabarits = [];
    $requete = $pdo->query('SELECT id, code, libelle, statut_requis, description, annexe FROM gabarit ORDER BY libelle, code');
    foreach ($requete as $gabarit) {
        $canonique = normaliserStatut($gabarit['statut_requis']);
        if (!in_array($canonique, $canoniques, true)) {
            continue;
        }
        $gabarit['retroactif'] = $canonique !== $actuel;
        $gabarits[] = $gabarit;
    }

    usort($gabarits, function (array $a, array $b): int {
        return [$a['retroactif'], mb_strtolower($a['libelle'], 'UTF-8'), $a['code']]
            <=> [$b['retroactif'], mb_strtolower($b['libelle'], 'UTF-8'), $b['code']];
    });
    return $gabarits;
}

/** Gabarit par code, ou null s'il n'existe pas. Sert à revérifier côté serveur le code reçu. */
function gabaritParCode(PDO $pdo, string $code): ?array
{
    if ($code === '') {
        return null;
    }
    $requete = $pdo->prepare('SELECT id, code, libelle, statut_requis, description, annexe FROM gabarit WHERE code = :code');
    $requete->execute(['code' => $code]);
    return $requete->fetch() ?: null;
}

/**
 * Vrai si le statut demandé a été détenu pendant au moins un jour de la période.
 * C'est cette justification qui autorise un gabarit rétroactif : une période entièrement postérieure
 * au changement de statut ne le justifie pas.
 */
function statutJustifieSurPeriode(PDO $pdo, int $personnelId, string $statutRequis, string $dateDebut, string $dateFin): bool
{
    $canonique = normaliserStatut($statutRequis);
    $requete = $pdo->prepare(
        'SELECT statut FROM personnel_statut_historique
         WHERE personnel_id = :personnel
           AND date_debut <= :fin
           AND (date_fin IS NULL OR date_fin >= :debut)'
    );
    $requete->execute(['personnel' => $personnelId, 'debut' => $dateDebut, 'fin' => $dateFin]);

    foreach ($requete as $ligne) {
        if (normaliserStatut($ligne['statut']) === $canonique) {
            return true;
        }
    }
    return false;
}

/**
 * Contrôle la compatibilité entre un gabarit et le profil, côté serveur : le code reçu du formulaire
 * n'est jamais cru sur parole.
 *
 * Renvoie ['autorise' => bool, 'message' => string, 'gabarit' => ?array, 'retroactif' => bool].
 * Un gabarit d'un autre statut n'est accepté que si la période fournie justifie ce statut (rétroactif) ;
 * sinon la génération doit être bloquée et le message affiché à l'utilisateur.
 */
function verifierCompatibiliteGabarit(
    PDO $pdo,
    string $gabaritCode,
    int $personnelId,
    string $statutActuel,
    ?string $dateDebut = null,
    ?string $dateFin = null
): array {
    $gabarit = gabaritParCode($pdo, $gabaritCode);
    if ($gabarit === null) {
        return [
            'autorise' => false,
            'message' => t('rapport.compatibilite.inconnu'),
            'gabarit' => null,
            'retroactif' => false,
        ];
    }

    if (normaliserStatut($gabarit['statut_requis']) === normaliserStatut($statutActuel)) {
        return ['autorise' => true, 'message' => '', 'gabarit' => $gabarit, 'retroactif' => false];
    }

    $periodeExploitable = $dateDebut !== null && $dateFin !== null
        && dateValide($dateDebut) && dateValide($dateFin) && $dateDebut <= $dateFin;

    if ($periodeExploitable && statutJustifieSurPeriode($pdo, $personnelId, $gabarit['statut_requis'], $dateDebut, $dateFin)) {
        return ['autorise' => true, 'message' => '', 'gabarit' => $gabarit, 'retroactif' => true];
    }

    return [
        'autorise' => false,
        'message' => t('rapport.compatibilite.statut', [
            '%gabarit%' => $gabarit['libelle'],
            '%requis%' => $gabarit['statut_requis'],
            '%statut%' => $statutActuel,
        ]),
        'gabarit' => null,
        'retroactif' => false,
    ];
}

// ---------- Annexes des dossiers de carrière ----------

/**
 * Mise en page de chaque annexe (colonne gabarit.annexe) : titre du PDF, objet, et rubriques.
 * Une rubrique regroupe des types d'activité (codes de type_activite) ; une activité d'un type
 * non listé va dans « Autres activités ». Contenu volontairement simple, à enrichir avec les
 * documents de la cliente.
 */
const ANNEXES_CARRIERE = [
    'QUALIFICATION_MCF' => [
        'titre' => 'Qualification aux fonctions de maître de conférences',
        'fichier' => 'annexe_qualification_mcf',
        'objet' => 'Cette annexe accompagne le dossier de qualification aux fonctions de maître de conférences. '
            . 'Elle récapitule les travaux de recherche, la diffusion scientifique et les activités d\'enseignement du doctorant.',
        'rubriques' => [
            // Publications écrites, contrats et production technique : travaux de recherche.
            'Travaux de recherche' => ['PROJ_RECH', 'RECH', 'PUBLI_ARTICLE', 'PUBLI_OUVRAGE', 'PUBLI_CHAPITRE',
                'PUBLI_PREPRINT', 'CONTRAT', 'LOGICIEL', 'JEU_DONNEES', 'BREVET'],
            // Communications et rayonnement : diffusion.
            'Diffusion scientifique' => ['CONF_INVITE', 'PRES_SESSION', 'RELECTURE_ART', 'PUBLI_COMM_ACTES',
                'PUBLI_COMM_SANS_ACTES', 'EDITORIAL', 'INVITE_MOBILITE', 'VULGARISATION'],
            'Activités d\'enseignement et encadrement' => ['ENS', 'ENCADR_PARTAGE', 'THESE_ENCADREMENT', 'SOUTENANCE'],
            'Responsabilités collectives' => ['ORG_EVENT', 'GEST_PLAT', 'COMITE_SELECT', 'EXP_DOSSIER', 'ADM',
                'MANDAT', 'RESP_COLLECTIVE', 'RESP_PEDAGOGIQUE'],
        ],
    ],
    'AVANCEMENT' => [
        'titre' => 'Dossier d\'avancement',
        'fichier' => 'annexe_avancement',
        'objet' => 'Cette annexe accompagne le dossier d\'avancement des personnels techniques. '
            . 'Elle présente les missions techniques assurées et la participation à la vie du laboratoire.',
        'rubriques' => [
            'Gestion de plateformes et appui technique' => ['GEST_PLAT', 'ADM', 'LOGICIEL', 'JEU_DONNEES', 'BREVET'],
            'Participation aux projets de recherche' => ['PROJ_RECH', 'RECH', 'CONTRAT', 'PUBLI_ARTICLE', 'PUBLI_COMM_ACTES',
                'PUBLI_OUVRAGE', 'PUBLI_CHAPITRE', 'PUBLI_PREPRINT', 'PUBLI_COMM_SANS_ACTES'],
            'Organisation d\'événements' => ['ORG_EVENT', 'PRES_SESSION'],
            'Transmission des compétences' => ['ENS', 'ENCADR_PARTAGE', 'THESE_ENCADREMENT', 'SOUTENANCE', 'VULGARISATION'],
            'Responsabilités collectives' => ['MANDAT', 'RESP_COLLECTIVE', 'RESP_PEDAGOGIQUE', 'COMITE_SELECT', 'EXP_DOSSIER'],
        ],
    ],
    'INDEMNITAIRE' => [
        'titre' => 'Dispositifs indemnitaires',
        'fichier' => 'annexe_indemnitaire',
        'objet' => 'Cette annexe accompagne la demande de prime des enseignants-chercheurs. '
            . 'Elle présente les activités par mission : enseignement, recherche, encadrement et responsabilités collectives.',
        'rubriques' => [
            'Enseignement' => ['ENS'],
            'Recherche' => ['PROJ_RECH', 'RECH', 'CONF_INVITE', 'RELECTURE_ART', 'PUBLI_ARTICLE', 'PUBLI_COMM_ACTES',
                'PUBLI_OUVRAGE', 'PUBLI_CHAPITRE', 'PUBLI_PREPRINT', 'PUBLI_COMM_SANS_ACTES', 'CONTRAT', 'LOGICIEL',
                'JEU_DONNEES', 'BREVET', 'EDITORIAL', 'INVITE_MOBILITE', 'VULGARISATION'],
            'Encadrement' => ['ENCADR_PARTAGE', 'THESE_ENCADREMENT', 'SOUTENANCE'],
            'Responsabilités collectives et administratives' => ['ORG_EVENT', 'GEST_PLAT', 'COMITE_SELECT', 'EXP_DOSSIER',
                'PRES_SESSION', 'ADM', 'MANDAT', 'RESP_COLLECTIVE', 'RESP_PEDAGOGIQUE'],
        ],
    ],
];

/** Rubrique de repli pour une activité dont le type n'est rangé dans aucune rubrique de l'annexe. */
const RUBRIQUE_AUTRES = 'Autres activités';

/**
 * Description de l'annexe d'un gabarit, ou null pour un gabarit de rapport simple.
 * US-23 : si une version de gabarit a été chargée dans l'application, sa mise en page (clé « annexe_definition »,
 * ajoutée par appliquerVersionGabarit()) remplace la mise en page d'origine ci-dessus.
 */
function annexeDuGabarit(array $gabarit): ?array
{
    return $gabarit['annexe_definition'] ?? ANNEXES_CARRIERE[$gabarit['annexe'] ?? ''] ?? null;
}

/**
 * Range les activités dans les rubriques d'une annexe, dans l'ordre de l'annexe.
 * Toutes les rubriques sont renvoyées, même vides ; « Autres activités » seulement si elle sert.
 */
function rubriquesAnnexe(array $annexe, array $activites): array
{
    $rubriques = array_fill_keys(array_keys($annexe['rubriques']), []);
    foreach ($activites as $activite) {
        $cible = RUBRIQUE_AUTRES;
        foreach ($annexe['rubriques'] as $libelle => $codes) {
            if (in_array($activite['type_code'] ?? null, $codes, true)) {
                $cible = $libelle;
                break;
            }
        }
        $rubriques[$cible][] = $activite;
    }
    return $rubriques;
}

// ---------- Export ----------

/** Formats d'export proposés dans le formulaire. */
const FORMATS_EXPORT = [
    'pdf' => 'Document PDF',
    'docx' => 'Traitement de texte (Word, .docx)',
    'xlsx' => 'Tableur (Excel, .xlsx)',
    'csv' => 'Fichier CSV',
    'tex' => 'LaTeX (.tex)',
];

/**
 * Neutralise une cellule qui commencerait par un opérateur de formule : Excel l'interpréterait
 * comme un calcul (injection CSV). Le texte reste lisible, précédé d'une apostrophe.
 */
function protegerCelluleCsv(string $valeur): string
{
    return preg_match('/^[=+\-@\t\r]/', $valeur) === 1 ? "'" . $valeur : $valeur;
}

/**
 * Contenu CSV du rapport : UTF-8 avec BOM (Excel), séparateur « ; », échappement RFC 4180 assuré
 * par fputcsv (guillemets doublés). Les activités reçues sont déjà filtrées (brouillons exclus).
 */
function contenuCsv(array $activites): string
{
    $flux = fopen('php://temp', 'r+');
    if ($flux === false) {
        throw new RuntimeException(t('rapport.erreur.csv_impossible'));
    }

    fwrite($flux, "\xEF\xBB\xBF");
    fputcsv($flux, [
        t('rapport.csv.date'),
        t('rapport.csv.titre'),
        t('rapport.csv.type'),
        t('rapport.csv.nature'),
        t('rapport.csv.statut'),
        t('rapport.csv.description'),
        t('rapport.csv.participation'),
    ], ';', '"', '');
    foreach ($activites as $activite) {
        fputcsv($flux, [
            protegerCelluleCsv((string) $activite['date_activite']),
            protegerCelluleCsv((string) $activite['titre']),
            protegerCelluleCsv((string) ($activite['type_libelle'] ?? '')),
            $activite['est_collective'] ? t('rapport.csv.nature_collective') : t('rapport.csv.nature_individuelle'),
            protegerCelluleCsv(ucfirst((string) $activite['statut'])),
            protegerCelluleCsv((string) ($activite['description'] ?? '')),
            protegerCelluleCsv(libelleParticipation($activite)),
        ], ';', '"', '');
    }

    rewind($flux);
    $contenu = (string) stream_get_contents($flux);
    fclose($flux);
    return $contenu;
}

/** HTML du rapport ou de l'annexe (views/Rapport/pdf.php), avant sa conversion en PDF. */
function htmlRapport(array $activites, array $contexte): string
{
    ob_start();
    extract(['activites' => $activites, 'contexte' => $contexte], EXTR_SKIP);
    require __DIR__ . '/../views/Rapport/pdf.php';
    return (string) ob_get_clean();
}

/**
 * Contenu PDF du rapport, produit par Dompdf à partir du gabarit HTML views/Rapport/pdf.php.
 * La librairie est installée par Composer (composer.json) ; son absence est signalée clairement.
 */
function contenuPdf(array $activites, array $contexte): string
{
    if (!class_exists(\Dompdf\Dompdf::class)) {
        $autoload = __DIR__ . '/../vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }
    if (!class_exists(\Dompdf\Dompdf::class)) {
        throw new RuntimeException(t('rapport.erreur.dompdf_absent'));
    }

    $html = htmlRapport($activites, $contexte);

    $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    // « Page X / Y » en bas à droite : le CSS de Dompdf ne connaît pas le nombre total de pages,
    // il n'est disponible qu'après le rendu. Aligné sur la marge droite (18 mm) du gabarit.
    $canvas = $dompdf->getCanvas();
    $police = $dompdf->getFontMetrics()->getFont('Helvetica');
    $taille = 7.5;
    // Le libellé est traduit ; les jetons {PAGE_NUM} et {PAGE_COUNT} sont ceux du gabarit Dompdf.
    $modelePage = t('rapport.pdf.pagination');
    $largeur = $dompdf->getFontMetrics()->getTextWidth(
        str_replace(['%numero%', '%total%'], ['0', '0'], $modelePage),
        $police,
        $taille
    );
    $canvas->page_text(
        $canvas->get_width() - 51.0 - $largeur,
        $canvas->get_height() - 35.0,
        str_replace(['%numero%', '%total%'], ['{PAGE_NUM}', '{PAGE_COUNT}'], $modelePage),
        $police,
        $taille,
        [0.33, 0.33, 0.33]
    );

    return (string) $dompdf->output();
}

/**
 * Prépare le fichier à télécharger : type MIME, nom de fichier et contenu.
 * $contexte contient le personnel, la période et le gabarit retenu (annexe liée au statut).
 *
 * Renvoie ['type_mime' => string, 'nom_fichier' => string, 'contenu' => string].
 */
function genererExport(array $activites, array $contexte, string $format): array
{
    if (!isset(FORMATS_EXPORT[$format])) {
        throw new InvalidArgumentException(t('rapport.erreur.format_inconnu'));
    }

    // Une annexe a son propre nom de fichier, par exemple annexe_avancement_2026-01-01_2026-06-30.pdf.
    $annexe = annexeDuGabarit($contexte['gabarit'] ?? []);
    $nomBase = ($annexe['fichier'] ?? 'rapport_activites') . '_' . $contexte['date_debut'] . '_' . $contexte['date_fin'];
    if ($format === 'csv') {
        return [
            'type_mime' => 'text/csv; charset=UTF-8',
            'nom_fichier' => $nomBase . '.csv',
            'contenu' => contenuCsv($activites),
        ];
    }
    if ($format === 'docx') {
        return [
            'type_mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'nom_fichier' => $nomBase . '.docx',
            'contenu' => contenuDocx($activites, $contexte),
        ];
    }
    if ($format === 'xlsx') {
        return [
            'type_mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'nom_fichier' => $nomBase . '.xlsx',
            'contenu' => contenuXlsx($activites),
        ];
    }
    if ($format === 'tex') {
        return [
            'type_mime' => 'application/x-tex; charset=UTF-8',
            'nom_fichier' => $nomBase . '.tex',
            'contenu' => contenuLatex($activites, $contexte),
        ];
    }

    return [
        'type_mime' => 'application/pdf',
        'nom_fichier' => $nomBase . '.pdf',
        'contenu' => contenuPdf($activites, $contexte),
    ];
}

/** En-têtes HTTP du téléchargement forcé, dans l'ordre attendu par le navigateur. */
function entetesTelechargement(array $export): array
{
    return [
        'Content-Type: ' . $export['type_mime'],
        'Content-Disposition: attachment; filename="' . $export['nom_fichier'] . '"',
        'Content-Length: ' . strlen($export['contenu']),
        'Cache-Control: private, max-age=0, must-revalidate',
        'Pragma: public',
    ];
}
