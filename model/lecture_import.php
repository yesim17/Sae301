<?php
// model/lecture_import.php
// US-12 : lecture des fichiers importés et des identifiants de chercheur, sans toucher à la base de données.
// - fichier BibTeX (.bib) : une référence devient une publication (type, titre, date, description, clé) ;
// - fichier CSV d'enseignement : une ligne devient un enseignement ;
// - ORCID, IdHAL, IdRef : vérification du format (et de la clé de contrôle de l'ORCID).
// Chaque ligne lue garde la liste de ses anomalies ; une anomalie « bloquante » empêchera son enregistrement.
// Les contrôles qui demandent la base (personnel, doublons, gel) sont faits ensuite par model/import.php.

require_once __DIR__ . '/doublon.php';

/**
 * Taille maximale d'un fichier importé (2 Mo, la limite par défaut de PHP : upload_max_filesize) et nombre
 * maximal de lignes lues. 2 Mo, c'est déjà plusieurs milliers de références BibTeX.
 */
const TAILLE_MAX_IMPORT = 2 * 1024 * 1024;
const LIGNES_MAX_IMPORT = 2000;

/** Identifiants de chercheur enregistrés dans le profil (colonnes de la table personnel). */
const IDENTIFIANTS_CHERCHEUR = ['orcid' => 'ORCID', 'idhal' => 'IdHAL', 'idref' => 'IdRef'];

/** Champ de l'API de HAL qui correspond à chaque identifiant. */
const CHAMPS_HAL = ['idhal' => 'authIdHal_s', 'orcid' => 'authORCIDIdExt_s', 'idref' => 'authIdRefIdExt_s'];
const URL_API_HAL = 'https://api.archives-ouvertes.fr/search/';

/** Type de document BibTeX => code du type d'activité (table type_activite). */
const TYPES_BIBTEX = [
    'article'       => 'PUBLI_ARTICLE',
    'inproceedings' => 'PUBLI_COMM_ACTES',
    'conference'    => 'PUBLI_COMM_ACTES',
    'book'          => 'PUBLI_OUVRAGE',
    'proceedings'   => 'PUBLI_OUVRAGE',
    'incollection'  => 'PUBLI_CHAPITRE',
    'inbook'        => 'PUBLI_CHAPITRE',
    'unpublished'   => 'PUBLI_PREPRINT',
    'misc'          => 'PUBLI_PREPRINT',
];

/** Début du nom d'un mois (anglais ou français, sans accent) => numéro du mois. « juin » et « juil » d'abord. */
const MOIS_BIBTEX = [
    'juin' => 6, 'juil' => 7, 'jan' => 1, 'feb' => 2, 'fev' => 2, 'mar' => 3, 'apr' => 4, 'avr' => 4,
    'may' => 5, 'mai' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'aou' => 8, 'sep' => 9, 'oct' => 10,
    'nov' => 11, 'dec' => 12,
];

/** Lettres accentuées écrites en LaTeX dans les fichiers BibTeX : \'e donne é, \c{c} donne ç... */
const ACCENTS_LATEX = [
    "'" => ['a' => 'á', 'e' => 'é', 'i' => 'í', 'o' => 'ó', 'u' => 'ú', 'y' => 'ý', 'c' => 'ć', 'n' => 'ń',
            'A' => 'Á', 'E' => 'É', 'I' => 'Í', 'O' => 'Ó', 'U' => 'Ú'],
    '`' => ['a' => 'à', 'e' => 'è', 'i' => 'ì', 'o' => 'ò', 'u' => 'ù', 'A' => 'À', 'E' => 'È', 'U' => 'Ù'],
    '^' => ['a' => 'â', 'e' => 'ê', 'i' => 'î', 'o' => 'ô', 'u' => 'û', 'A' => 'Â', 'E' => 'Ê', 'I' => 'Î', 'O' => 'Ô', 'U' => 'Û'],
    '"' => ['a' => 'ä', 'e' => 'ë', 'i' => 'ï', 'o' => 'ö', 'u' => 'ü', 'y' => 'ÿ',
            'A' => 'Ä', 'E' => 'Ë', 'I' => 'Ï', 'O' => 'Ö', 'U' => 'Ü'],
    '~' => ['a' => 'ã', 'n' => 'ñ', 'o' => 'õ', 'N' => 'Ñ'],
    'c' => ['c' => 'ç', 'C' => 'Ç'],
];

/** Champs gardés tels quels (sans traduire le LaTeX) : un ~ ou un -- y fait partie de la valeur. */
const CHAMPS_BRUTS_BIBTEX = ['url', 'doi', 'hal_id', 'eprint', 'isbn', 'orcid', 'idhal', 'idref'];

/** Autres commandes LaTeX courantes dans les titres. */
const COMMANDES_LATEX = [
    '\\&' => '&', '\\%' => '%', '\\_' => '_', '\\$' => '$', '\\#' => '#',
    '\\oe' => 'œ', '\\OE' => 'Œ', '\\ae' => 'æ', '\\AE' => 'Æ', '\\ss' => 'ß',
    '---' => '—', '--' => '–', '~' => ' ',
];

/**
 * Colonnes du fichier d'enseignement (true = obligatoire). La première ligne du fichier doit les nommer.
 * Exemple : identifiant;date;enseignement;type;formation;heures
 */
const COLONNES_ENSEIGNEMENT = [
    'identifiant' => true, 'date' => true, 'enseignement' => true, 'heures' => true,
    'type' => false, 'formation' => false,
];

/** Autres noms acceptés pour une colonne (ils sont écrits sans accent ni majuscule, espaces remplacés par _). */
const ALIAS_COLONNES_ENSEIGNEMENT = [
    'orcid' => 'identifiant', 'idhal' => 'identifiant', 'idref' => 'identifiant', 'enseignant' => 'identifiant',
    'intitule' => 'enseignement', 'cours' => 'enseignement', 'module' => 'enseignement',
    'volume_horaire' => 'heures', 'nb_heures' => 'heures', 'nombre_d_heures' => 'heures', 'groupe' => 'formation',
];

// ---------- Identifiants de chercheur (ORCID, IdHAL, IdRef) ----------

/**
 * ORCID au format 0000-0002-1825-0097, ou null s'il est mal écrit.
 * L'adresse https://orcid.org/... est acceptée. Le dernier caractère est une clé de contrôle
 * (norme ISO 7064 11-2) : une faute de frappe dans les chiffres est donc détectée.
 */
function normaliserOrcid(string $valeur): ?string
{
    $valeur = strtoupper(trim($valeur));
    $valeur = preg_replace('#^HTTPS?://(WWW\.)?ORCID\.ORG/#', '', $valeur);
    if (!preg_match('/^[0-9]{4}-[0-9]{4}-[0-9]{4}-[0-9]{3}[0-9X]$/', $valeur)) {
        return null;
    }
    $chiffres = str_replace('-', '', $valeur);
    $total = 0;
    for ($i = 0; $i < 15; $i++) {
        $total = ($total + (int) $chiffres[$i]) * 2;
    }
    $reste = (12 - $total % 11) % 11;
    $cle = $reste === 10 ? 'X' : (string) $reste;
    return $chiffres[15] === $cle ? $valeur : null;
}

/** IdHAL (lettres minuscules, chiffres, tirets et points, par exemple jean-dupont), ou null. */
function normaliserIdHal(string $valeur): ?string
{
    $valeur = strtolower(trim($valeur));
    $valeur = preg_replace('#^https?://cv\.(hal\.science|archives-ouvertes\.fr)/#', '', $valeur);
    if (strlen($valeur) > 100 || !preg_match('/^[a-z0-9]+([.-][a-z0-9]+)*$/', $valeur)) {
        return null;
    }
    return $valeur;
}

/** IdRef : 8 chiffres suivis d'un chiffre ou de X (03181589X). L'adresse https://www.idref.fr/... est acceptée. */
function normaliserIdRef(string $valeur): ?string
{
    $valeur = strtoupper(trim($valeur));
    $valeur = preg_replace('#^HTTPS?://(WWW\.)?IDREF\.FR/#', '', $valeur);
    return preg_match('/^[0-9]{8}[0-9X]$/', $valeur) ? $valeur : null;
}

function normaliserIdentifiant(string $nom, string $valeur): ?string
{
    if ($nom === 'orcid') {
        return normaliserOrcid($valeur);
    }
    if ($nom === 'idhal') {
        return normaliserIdHal($valeur);
    }
    return normaliserIdRef($valeur);
}

// ---------- Outils communs ----------

/** Texte en minuscules, sans accents ni ponctuation : sert à comparer deux titres. */
function texteComparable(string $texte): string
{
    $texte = strtr(mb_strtolower($texte, 'UTF-8'), SANS_ACCENTS);
    $texte = str_replace(PONCTUATION, ' ', $texte);
    return trim(preg_replace('/\s+/', ' ', $texte));
}

/**
 * Clé qui identifie une donnée importée (doi:..., hal:..., ens:...). Elle est gardée dans activite.cle_import.
 * La colonne fait 255 caractères : une clé plus longue est remplacée par son empreinte md5,
 * qui est toujours la même pour la même valeur.
 */
function cleImport(string $prefixe, string $valeur): string
{
    $cle = $prefixe . ':' . $valeur;
    return strlen($cle) <= 255 ? $cle : $prefixe . ':md5:' . md5($valeur);
}

/** Un fichier enregistré par Excel n'est pas toujours en UTF-8 : il est alors converti. */
function texteEnUtf8(string $texte): string
{
    if (strncmp($texte, "\xEF\xBB\xBF", 3) === 0) {
        $texte = substr($texte, 3);
    }
    return mb_check_encoding($texte, 'UTF-8') ? $texte : mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
}

/** Description de l'activité : un champ propre au type par ligne, « Libellé : valeur » (comme la déclaration). */
function descriptionImport(array $champs, array $valeurs): ?string
{
    $lignes = [];
    foreach ($champs as $nom => $champ) {
        $valeur = trim($valeurs[$nom] ?? '');
        if ($valeur !== '') {
            $lignes[] = $champ['libelle'] . ' : ' . $valeur;
        }
    }
    return $lignes ? implode("\n", $lignes) : null;
}

/** Ligne vide, remplie ensuite par la lecture du fichier puis par les contrôles en base. */
function nouvelleLigneImport(int $numero): array
{
    return [
        'numero' => $numero,
        'identifiant' => null,
        'personnel_id' => null,
        'type_code' => null,
        'cle' => null,
        'titre' => '',
        'description' => null,
        'date_activite' => null,
        'anomalies' => [],
        'bloquante' => false,
    ];
}

function signalerAnomalie(array $ligne, string $message, bool $bloquante): array
{
    $ligne['anomalies'][] = $message;
    if ($bloquante) {
        $ligne['bloquante'] = true;
    }
    return $ligne;
}

// ---------- Lecture d'un fichier BibTeX ----------

/** Position de l'accolade (ou de la parenthèse) qui ferme celle ouverte en $ouverture, ou null. */
function finDuBloc(string $texte, int $ouverture): ?int
{
    $ouvrante = $texte[$ouverture];
    $fermante = $ouvrante === '(' ? ')' : '}';
    $profondeur = 0;
    $longueur = strlen($texte);
    for ($i = $ouverture; $i < $longueur; $i++) {
        if ($texte[$i] === $ouvrante) {
            $profondeur++;
        } elseif ($texte[$i] === $fermante) {
            $profondeur--;
            if ($profondeur === 0) {
                return $i;
            }
        }
    }
    return null;
}

/** Position du guillemet qui ferme celui ouvert en $ouverture (les guillemets entre accolades ne comptent pas). */
function finDesGuillemets(string $texte, int $ouverture): ?int
{
    $profondeur = 0;
    $longueur = strlen($texte);
    for ($i = $ouverture + 1; $i < $longueur; $i++) {
        if ($texte[$i] === '{') {
            $profondeur++;
        } elseif ($texte[$i] === '}') {
            $profondeur--;
        } elseif ($texte[$i] === '"' && $profondeur === 0) {
            return $i;
        }
    }
    return null;
}

/** Caractère autorisé dans un nom de champ ou une valeur sans accolades (nombre, abréviation de mois). */
function caractereDeNom(string $caractere): bool
{
    return ctype_alnum($caractere) || strpos('_-:.+/', $caractere) !== false;
}

/**
 * Lit les champs d'une référence : « nom = {valeur} », « nom = "valeur" » ou « nom = 2024 »,
 * séparés par des virgules. Renvoie ['cle' => clé de citation, 'champs' => [nom => valeur]],
 * ou null si la référence est mal écrite.
 */
function lireChampsBibtex(string $corps): ?array
{
    $virgule = strpos($corps, ',');
    if ($virgule === false) {
        return null;
    }
    $champs = [];
    $n = strlen($corps);
    $i = $virgule + 1;
    while (true) {
        while ($i < $n && (ctype_space($corps[$i]) || $corps[$i] === ',')) {
            $i++;
        }
        if ($i >= $n) {
            break;
        }
        $debut = $i;
        while ($i < $n && caractereDeNom($corps[$i])) {
            $i++;
        }
        $nom = strtolower(substr($corps, $debut, $i - $debut));
        while ($i < $n && ctype_space($corps[$i])) {
            $i++;
        }
        if ($nom === '' || $i >= $n || $corps[$i] !== '=') {
            return null;
        }
        $i++;

        // La valeur peut être faite de plusieurs morceaux reliés par # : on les met bout à bout.
        $valeur = '';
        while (true) {
            while ($i < $n && ctype_space($corps[$i])) {
                $i++;
            }
            if ($i >= $n) {
                return null;
            }
            if ($corps[$i] === '{') {
                $fin = finDuBloc($corps, $i);
            } elseif ($corps[$i] === '"') {
                $fin = finDesGuillemets($corps, $i);
            } else {
                $fin = $i;
                while ($fin < $n && caractereDeNom($corps[$fin])) {
                    $fin++;
                }
                if ($fin === $i) {
                    return null;
                }
                $valeur .= substr($corps, $i, $fin - $i);
                $i = $fin;
                $fin = null;
            }
            if ($fin !== null) {
                $valeur .= substr($corps, $i + 1, $fin - $i - 1);
                $i = $fin + 1;
            } elseif ($i < $n && ($corps[$i] === '{' || $corps[$i] === '"')) {
                return null;
            }
            while ($i < $n && ctype_space($corps[$i])) {
                $i++;
            }
            if ($i < $n && $corps[$i] === '#') {
                $i++;
                continue;
            }
            break;
        }
        $champs[$nom] = in_array($nom, CHAMPS_BRUTS_BIBTEX, true)
            ? trim(str_replace(['{', '}'], '', $valeur))
            : nettoyerTexteBibtex($valeur);
    }
    return ['cle' => trim(substr($corps, 0, $virgule)), 'champs' => $champs];
}

/**
 * Lit un fichier BibTeX et renvoie ses références, dans l'ordre du fichier :
 * ['numero' => 1, 'type' => 'article', 'cle' => 'dupont2024', 'champs' => ['title' => ..., 'author' => ...]],
 * ou ['numero' => 2, 'type' => 'article', 'erreur' => message] pour une référence mal écrite.
 * Les blocs @comment, @string et @preamble ne sont pas des références : ils sont ignorés.
 */
function lireBibtex(string $texte): array
{
    $references = [];
    $numero = 0;
    $longueur = strlen($texte);
    $position = 0;
    while (($arobase = strpos($texte, '@', $position)) !== false) {
        $i = $arobase + 1;
        while ($i < $longueur && ctype_alpha($texte[$i])) {
            $i++;
        }
        $type = strtolower(substr($texte, $arobase + 1, $i - $arobase - 1));
        while ($i < $longueur && ctype_space($texte[$i])) {
            $i++;
        }
        // Un @ qui n'est pas suivi de « type{ » (une adresse mail dans un commentaire...) est ignoré.
        if ($type === '' || $i >= $longueur || ($texte[$i] !== '{' && $texte[$i] !== '(')) {
            $position = $arobase + 1;
            continue;
        }
        $fin = finDuBloc($texte, $i);
        if (in_array($type, ['comment', 'string', 'preamble'], true)) {
            $position = $fin === null ? $longueur : $fin + 1;
            continue;
        }
        $numero++;
        if ($fin === null) {
            $references[] = ['numero' => $numero, 'type' => $type,
                'erreur' => "Référence @$type mal fermée : il manque une accolade « } »."];
            // On reprend la lecture juste après le @ : les références suivantes sont quand même lues.
            $position = $arobase + 1;
            continue;
        }
        $lu = lireChampsBibtex(substr($texte, $i + 1, $fin - $i - 1));
        if ($lu === null) {
            $references[] = ['numero' => $numero, 'type' => $type,
                'erreur' => "Référence @$type mal écrite : chaque champ doit avoir la forme nom = {valeur}."];
        } else {
            $references[] = ['numero' => $numero, 'type' => $type, 'cle' => $lu['cle'], 'champs' => $lu['champs']];
        }
        $position = $fin + 1;
    }
    return $references;
}

/** Remplace les commandes LaTeX (accents, &...) par les caractères, retire les accolades et les espaces en trop. */
function nettoyerTexteBibtex(string $texte): string
{
    $remplacements = COMMANDES_LATEX;
    foreach (ACCENTS_LATEX as $commande => $lettres) {
        foreach ($lettres as $lettre => $accentuee) {
            $remplacements['{\\' . $commande . $lettre . '}'] = $accentuee;
            $remplacements['\\' . $commande . '{' . $lettre . '}'] = $accentuee;
            $remplacements['{\\' . $commande . ' ' . $lettre . '}'] = $accentuee;
            $remplacements['\\' . $commande . ' ' . $lettre] = $accentuee;
            if ($commande !== 'c') {
                // \cc serait ambigu ; pour les autres accents, \'e s'écrit aussi sans accolades.
                $remplacements['\\' . $commande . $lettre] = $accentuee;
            }
        }
    }
    $remplacements["\\'{\\i}"] = 'í';
    $remplacements['{\\\'\\i}'] = 'í';
    $remplacements['\\^{\\i}'] = 'î';
    $remplacements['{\\^\\i}'] = 'î';
    $remplacements['\\"{\\i}'] = 'ï';
    $remplacements['{\\"\\i}'] = 'ï';

    // strtr essaie toujours le remplacement le plus long d'abord : « \~n » passe avant « ~ ».
    $texte = strtr($texte, $remplacements);
    // Les autres commandes (\textit, \emph...) sont retirées, leur contenu est gardé.
    $texte = preg_replace('/\\\\[a-zA-Z]+\s*/', '', $texte);
    $texte = str_replace(['{', '}'], '', $texte);
    return trim(preg_replace('/\s+/', ' ', $texte));
}

/** « Dupont, Jean and Martin, Sophie and others » devient « Jean Dupont, Sophie Martin, et al. » */
function auteursBibtex(string $auteurs): string
{
    if (trim($auteurs) === '') {
        return '';
    }
    $noms = [];
    foreach (preg_split('/\s+and\s+/i', $auteurs) as $auteur) {
        $auteur = trim($auteur);
        if (strtolower($auteur) === 'others') {
            $noms[] = 'et al.';
        } elseif (strpos($auteur, ',') !== false) {
            $morceaux = explode(',', $auteur, 2);
            $noms[] = trim(trim($morceaux[1]) . ' ' . trim($morceaux[0]));
        } elseif ($auteur !== '') {
            $noms[] = $auteur;
        }
    }
    return implode(', ', $noms);
}

/** DOI sans l'adresse https://doi.org/ devant, en minuscules (un DOI ne tient pas compte de la casse). */
function nettoyerDoi(string $doi): string
{
    $doi = strtolower(trim($doi));
    return preg_replace('#^(https?://(dx\.)?doi\.org/|doi:)#', '', $doi);
}

function moisBibtex(string $mois): int
{
    $mois = strtr(mb_strtolower(trim($mois), 'UTF-8'), SANS_ACCENTS);
    if (ctype_digit($mois) && (int) $mois >= 1 && (int) $mois <= 12) {
        return (int) $mois;
    }
    foreach (MOIS_BIBTEX as $debut => $numero) {
        if (strpos($mois, $debut) === 0) {
            return $numero;
        }
    }
    return 0;
}

/** Valeurs des champs propres aux types de publication (CHAMPS_PAR_TYPE), lues dans la référence. */
function champsPropresBibtex(array $champs): array
{
    $doi = nettoyerDoi($champs['doi'] ?? '');
    $volume = [];
    if (($champs['volume'] ?? '') !== '') {
        $volume[] = 'vol. ' . $champs['volume'];
    }
    if (($champs['number'] ?? '') !== '') {
        $volume[] = 'n° ' . $champs['number'];
    }
    if (($champs['pages'] ?? '') !== '') {
        $volume[] = 'p. ' . $champs['pages'];
    }
    $archive = $champs['howpublished'] ?? '';
    if (($champs['hal_id'] ?? '') !== '') {
        $archive = 'HAL (' . $champs['hal_id'] . ')';
    } elseif (($champs['eprint'] ?? '') !== '') {
        $archive = 'arXiv (' . $champs['eprint'] . ')';
    }
    return [
        'auteurs' => auteursBibtex($champs['author'] ?? ($champs['editor'] ?? '')),
        'revue' => $champs['journal'] ?? ($champs['journaltitle'] ?? ''),
        'volume_pages' => implode(', ', $volume),
        'doi_url' => $doi !== '' ? 'https://doi.org/' . $doi : ($champs['url'] ?? ''),
        'conference' => $champs['booktitle'] ?? ($champs['eventtitle'] ?? ''),
        'pages' => $champs['pages'] ?? '',
        'editeur' => $champs['publisher'] ?? '',
        'isbn' => $champs['isbn'] ?? '',
        'titre_ouvrage' => $champs['booktitle'] ?? '',
        'archive' => $archive,
        'lieu' => $champs['address'] ?? ($champs['location'] ?? ''),
    ];
}

/**
 * Transforme une référence BibTeX en ligne d'import : type d'activité, titre, date, description et clé,
 * avec les anomalies trouvées dans le fichier lui-même. Le rattachement au personnel se fait ensuite, en base.
 */
function ligneDepuisReference(array $reference): array
{
    $ligne = nouvelleLigneImport($reference['numero']);
    if (isset($reference['erreur'])) {
        return signalerAnomalie($ligne, $reference['erreur'], true);
    }
    $type = $reference['type'];
    $champs = $reference['champs'];

    $titre = $champs['title'] ?? '';
    if ($titre === '') {
        $ligne = signalerAnomalie($ligne, 'Titre manquant.', true);
    } elseif (tropLong($titre, 255)) {
        $titre = mb_substr($titre, 0, 255, 'UTF-8');
        $ligne = signalerAnomalie($ligne, 'Titre raccourci à 255 caractères.', false);
    }
    $ligne['titre'] = $titre;

    // Date : l'année est obligatoire, le mois facultatif (on prend alors le 1er du mois, ou le 1er janvier).
    $annee = substr($champs['year'] ?? ($champs['date'] ?? ''), 0, 4);
    if (!ctype_digit($annee) || (int) $annee < 1900 || (int) $annee > (int) date('Y') + 1) {
        $ligne = signalerAnomalie($ligne, 'Année de publication manquante ou invalide.', true);
    } else {
        $mois = moisBibtex($champs['month'] ?? '');
        $ligne['date_activite'] = sprintf('%04d-%02d-01', (int) $annee, $mois > 0 ? $mois : 1);
    }

    if (!isset(TYPES_BIBTEX[$type])) {
        $ligne = signalerAnomalie($ligne, "Type de document « @$type » non pris en charge (acceptés : @"
            . implode(', @', array_keys(TYPES_BIBTEX)) . ').', true);
    } else {
        $ligne['type_code'] = TYPES_BIBTEX[$type];
        $champsDuType = CHAMPS_PAR_TYPE[$ligne['type_code']];
        $valeurs = champsPropresBibtex($champs);
        foreach ($champsDuType as $nom => $champ) {
            if ($champ['obligatoire'] && trim($valeurs[$nom]) === '') {
                $ligne = signalerAnomalie($ligne, 'Champ obligatoire manquant : « ' . $champ['libelle'] . ' ».', true);
            }
        }
        $ligne['description'] = descriptionImport($champsDuType, $valeurs);
    }

    // Identifiant du chercheur écrit dans la référence (facultatif) : orcid, idhal ou idref.
    foreach (array_keys(IDENTIFIANTS_CHERCHEUR) as $nom) {
        if (($champs[$nom] ?? '') !== '' && $ligne['identifiant'] === null) {
            $ligne['identifiant'] = mb_substr($champs[$nom], 0, 100, 'UTF-8');
        }
    }

    // Clé de la publication : son DOI, sinon son identifiant HAL, sinon son titre et son année.
    $doi = nettoyerDoi($champs['doi'] ?? '');
    $hal = strtolower(preg_replace('/v[0-9]+$/i', '', $champs['hal_id'] ?? ''));
    if ($doi !== '') {
        $ligne['cle'] = cleImport('doi', $doi);
    } elseif ($hal !== '') {
        $ligne['cle'] = cleImport('hal', $hal);
    } elseif ($titre !== '' && ctype_digit($annee)) {
        $ligne['cle'] = cleImport('titre', texteComparable($titre) . ' ' . $annee);
    }
    return $ligne;
}

/** Message d'erreur si le texte n'est pas un fichier BibTeX utilisable, sinon null. */
function erreurFormatBibtex(string $texte): ?string
{
    if (strpos($texte, "\0") !== false) {
        return "Format non supporté : ce fichier n'est pas un fichier texte BibTeX (.bib).";
    }
    if (!lireBibtex($texte)) {
        return 'Format non supporté : aucune référence BibTeX (par exemple @article{...}) dans ce fichier.';
    }
    return null;
}

// ---------- Lecture d'un fichier CSV d'enseignement ----------

/**
 * Lignes d'un fichier CSV (séparateur ; , ou tabulation, deviné sur la première ligne).
 * Chaque ligne : ['numero' => numéro dans le fichier, 'valeurs' => [...]]. Les lignes vides sont sautées.
 */
function lireCsv(string $texte): array
{
    $texte = texteEnUtf8($texte);
    $fin = strpos($texte, "\n");
    $premiere = $fin === false ? $texte : substr($texte, 0, $fin);
    $separateur = ';';
    if (substr_count($premiere, ',') > substr_count($premiere, ';')) {
        $separateur = ',';
    }
    if (substr_count($premiere, "\t") > max(substr_count($premiere, ';'), substr_count($premiere, ','))) {
        $separateur = "\t";
    }

    // fgetcsv() gère les valeurs entre guillemets (qui peuvent contenir le séparateur) : on passe par un flux.
    $flux = fopen('php://temp', 'r+');
    fwrite($flux, $texte);
    rewind($flux);
    $lignes = [];
    $numero = 0;
    while (($valeurs = fgetcsv($flux, 0, $separateur, '"', '')) !== false) {
        $numero++;
        if (count($valeurs) === 1 && trim((string) $valeurs[0]) === '') {
            continue;
        }
        $lignes[] = ['numero' => $numero, 'valeurs' => $valeurs];
    }
    fclose($flux);
    return $lignes;
}

/** Noms de colonnes de la première ligne, écrits sans accent ni majuscule, avec les alias remplacés. */
function entetesEnseignement(array $valeurs): array
{
    $entetes = [];
    foreach ($valeurs as $valeur) {
        $nom = str_replace(' ', '_', texteComparable((string) $valeur));
        $entetes[] = ALIAS_COLONNES_ENSEIGNEMENT[$nom] ?? $nom;
    }
    return $entetes;
}

/** Message d'erreur si le fichier n'est pas un CSV d'enseignement utilisable, sinon null. */
function erreurFormatEnseignement(string $texte): ?string
{
    if (strpos($texte, "\0") !== false) {
        return "Format non supporté : ce fichier n'est pas un fichier texte CSV (un fichier Excel doit être enregistré au format CSV).";
    }
    $lignes = lireCsv($texte);
    if (count($lignes) < 2) {
        return 'Le fichier ne contient aucune ligne de données sous la ligne des noms de colonnes.';
    }
    $entetes = entetesEnseignement($lignes[0]['valeurs']);
    $manquantes = [];
    foreach (COLONNES_ENSEIGNEMENT as $colonne => $obligatoire) {
        if ($obligatoire && !in_array($colonne, $entetes, true)) {
            $manquantes[] = $colonne;
        }
    }
    if ($manquantes) {
        return 'Format non supporté : colonne(s) obligatoire(s) absente(s) de la première ligne : '
            . implode(', ', $manquantes) . '. Colonnes attendues : ' . implode(';', array_keys(COLONNES_ENSEIGNEMENT)) . '.';
    }
    return null;
}

/** Date écrite JJ/MM/AAAA ou AAAA-MM-JJ, renvoyée au format AAAA-MM-JJ, ou null si elle n'existe pas. */
function dateDepuisTexte(string $texte): ?string
{
    $texte = trim($texte);
    if (preg_match('#^([0-9]{1,2})/([0-9]{1,2})/([0-9]{4})$#', $texte, $morceaux)) {
        $texte = sprintf('%04d-%02d-%02d', (int) $morceaux[3], (int) $morceaux[2], (int) $morceaux[1]);
    }
    return dateValide($texte) ? $texte : null;
}

/** Transforme une ligne du fichier d'enseignement en ligne d'import (le personnel est cherché ensuite, en base). */
function ligneDepuisEnseignement(int $numero, array $entetes, array $valeurs): array
{
    $ligne = nouvelleLigneImport($numero);
    $ligne['type_code'] = 'ENS';
    $donnees = array_fill_keys(array_keys(COLONNES_ENSEIGNEMENT), '');
    foreach ($entetes as $position => $nom) {
        // Si deux colonnes portent le même nom (orcid et idhal par exemple), la première remplie compte.
        if (isset($donnees[$nom]) && $donnees[$nom] === '') {
            $donnees[$nom] = trim((string) ($valeurs[$position] ?? ''));
        }
    }

    if ($donnees['identifiant'] === '') {
        $ligne = signalerAnomalie($ligne, 'Identifiant du personnel manquant.', true);
    } else {
        $ligne['identifiant'] = mb_substr($donnees['identifiant'], 0, 100, 'UTF-8');
    }

    $ligne['date_activite'] = dateDepuisTexte($donnees['date']);
    if ($ligne['date_activite'] === null) {
        $ligne = signalerAnomalie($ligne, 'Date invalide « ' . $donnees['date'] . ' » : écrivez JJ/MM/AAAA ou AAAA-MM-JJ.', true);
    }

    $heures = str_replace(',', '.', $donnees['heures']);
    if (!is_numeric($heures) || (float) $heures <= 0 || (float) $heures > 1000) {
        $ligne = signalerAnomalie($ligne, "Nombre d'heures invalide « " . $donnees['heures'] . ' » : un nombre positif est attendu.', true);
        $heures = '';
    } else {
        // 24.50 s'affiche 24.5, et 24.00 s'affiche 24.
        $heures = rtrim(rtrim(number_format((float) $heures, 2, '.', ''), '0'), '.');
    }

    if ($donnees['enseignement'] === '') {
        $ligne = signalerAnomalie($ligne, "Intitulé de l'enseignement manquant.", true);
    }
    if (tropLong($donnees['type'], 20) || tropLong($donnees['formation'], 255)) {
        $ligne = signalerAnomalie($ligne, 'Type ou formation trop long (20 et 255 caractères au maximum).', true);
    }
    $titre = $donnees['enseignement'] . ($donnees['type'] !== '' ? ' (' . $donnees['type'] . ')' : '');
    if (tropLong($titre, 255)) {
        $titre = mb_substr($titre, 0, 255, 'UTF-8');
        $ligne = signalerAnomalie($ligne, 'Intitulé raccourci à 255 caractères.', false);
    }
    $ligne['titre'] = $titre;
    $ligne['description'] = descriptionImport(CHAMPS_PAR_TYPE['ENS'], [
        'volume_horaire' => $heures, 'formation' => $donnees['formation'],
    ]);

    // Clé : le même enseignement, de même type, pour la même formation et à la même date. Les heures n'en font
    // pas partie : c'est la valeur qu'un nouvel import vient mettre à jour.
    if ($ligne['date_activite'] !== null && $donnees['enseignement'] !== '') {
        $ligne['cle'] = cleImport('ens', $ligne['date_activite'] . ' ' . texteComparable($donnees['enseignement'])
            . ' | ' . texteComparable($donnees['type']) . ' | ' . texteComparable($donnees['formation']));
    }
    return $ligne;
}

// ---------- HAL ----------

/** Adresse de l'API de HAL qui renvoie, au format BibTeX, les publications liées à cet identifiant. */
function adresseHal(string $nom, string $valeur): string
{
    return URL_API_HAL . '?' . http_build_query([
        'q' => CHAMPS_HAL[$nom] . ':"' . $valeur . '"',
        'wt' => 'bibtex',
        'rows' => LIGNES_MAX_IMPORT,
    ]);
}
