<?php
// model/lecture_import.php
// lecture des fichiers importés sans toucher à la base
// BibTeX pour les publications et CSV pour les enseignements

require_once __DIR__ . '/doublon.php';

// taille max d'un fichier et nombre max de lignes
const TAILLE_MAX_IMPORT = 2 * 1024 * 1024;
const LIGNES_MAX_IMPORT = 2000;

// identifiants de chercheur du profil
const IDENTIFIANTS_CHERCHEUR = ['orcid' => 'ORCID', 'idhal' => 'IdHAL', 'idref' => 'IdRef'];

// champ de l'API HAL pour chaque identifiant
const CHAMPS_HAL = ['idhal' => 'authIdHal_s', 'orcid' => 'authORCIDIdExt_s', 'idref' => 'authIdRefIdExt_s'];
const URL_API_HAL = 'https://api.archives-ouvertes.fr/search/';

// type BibTeX vers type d'activité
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

// début du nom d'un mois vers son numéro
const MOIS_BIBTEX = [
    'juin' => 6, 'juil' => 7, 'jan' => 1, 'feb' => 2, 'fev' => 2, 'mar' => 3, 'apr' => 4, 'avr' => 4,
    'may' => 5, 'mai' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'aou' => 8, 'sep' => 9, 'oct' => 10,
    'nov' => 11, 'dec' => 12,
];

// accents écrits en LaTeX dans les fichiers BibTeX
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

// champs gardés tels quels
const CHAMPS_BRUTS_BIBTEX = ['url', 'doi', 'hal_id', 'eprint', 'isbn', 'orcid', 'idhal', 'idref'];

// autres commandes LaTeX courantes
const COMMANDES_LATEX = [
    '\\&' => '&', '\\%' => '%', '\\_' => '_', '\\$' => '$', '\\#' => '#',
    '\\oe' => 'œ', '\\OE' => 'Œ', '\\ae' => 'æ', '\\AE' => 'Æ', '\\ss' => 'ß',
    '---' => '—', '--' => '–', '~' => ' ',
];

// colonnes du fichier d'enseignement et true si obligatoire
const COLONNES_ENSEIGNEMENT = [
    'identifiant' => true, 'date' => true, 'enseignement' => true, 'heures' => true,
    'type' => false, 'formation' => false,
];

// autres noms acceptés pour une colonne
const ALIAS_COLONNES_ENSEIGNEMENT = [
    'orcid' => 'identifiant', 'idhal' => 'identifiant', 'idref' => 'identifiant', 'enseignant' => 'identifiant',
    'intitule' => 'enseignement', 'cours' => 'enseignement', 'module' => 'enseignement',
    'volume_horaire' => 'heures', 'nb_heures' => 'heures', 'nombre_d_heures' => 'heures', 'groupe' => 'formation',
];

// identifiants de chercheur

// ORCID au bon format ou null
// le dernier caractère est une clé de contrôle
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

// IdHAL ou null
function normaliserIdHal(string $valeur): ?string
{
    $valeur = strtolower(trim($valeur));
    $valeur = preg_replace('#^https?://cv\.(hal\.science|archives-ouvertes\.fr)/#', '', $valeur);
    if (strlen($valeur) > 100 || !preg_match('/^[a-z0-9]+([.-][a-z0-9]+)*$/', $valeur)) {
        return null;
    }
    return $valeur;
}

// IdRef ou null
function normaliserIdRef(string $valeur): ?string
{
    $valeur = strtoupper(trim($valeur));
    $valeur = preg_replace('#^HTTPS?://(WWW\.)?IDREF\.FR/#', '', $valeur);
    return preg_match('/^[0-9]{8}[0-9X]$/', $valeur) ? $valeur : null;
}

// met un identifiant au bon format ou null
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

// outils communs

// texte simplifié pour comparer deux titres
function texteComparable(string $texte): string
{
    $texte = strtr(mb_strtolower($texte, 'UTF-8'), SANS_ACCENTS);
    $texte = str_replace(PONCTUATION, ' ', $texte);
    return trim(preg_replace('/\s+/', ' ', $texte));
}

// clé d'une donnée importée gardée dans cle_import
function cleImport(string $prefixe, string $valeur): string
{
    $cle = $prefixe . ':' . $valeur;
    return strlen($cle) <= 255 ? $cle : $prefixe . ':md5:' . md5($valeur);
}

// un fichier Excel n'est pas toujours en UTF-8
function texteEnUtf8(string $texte): string
{
    if (strncmp($texte, "\xEF\xBB\xBF", 3) === 0) {
        $texte = substr($texte, 3);
    }
    return mb_check_encoding($texte, 'UTF-8') ? $texte : mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
}

// description avec un champ du type par ligne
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

// ligne vide remplie ensuite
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

// ajoute une anomalie à une ligne
function signalerAnomalie(array $ligne, string $message, bool $bloquante): array
{
    $ligne['anomalies'][] = $message;
    if ($bloquante) {
        $ligne['bloquante'] = true;
    }
    return $ligne;
}

// lecture d'un fichier BibTeX

// position de l'accolade qui ferme ou null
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

// position du guillemet qui ferme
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

// caractère autorisé dans un nom de champ
function caractereDeNom(string $caractere): bool
{
    return ctype_alnum($caractere) || strpos('_-:.+/', $caractere) !== false;
}

// lit les champs d'une référence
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

        // les morceaux reliés par # sont mis bout à bout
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

// lit un fichier BibTeX et renvoie ses références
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
        // un @ qui n'est pas une référence est ignoré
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
                'erreur' => t('import.anomalie.bibtex_mal_fermee', ['%type%' => $type])];
            // on reprend juste après le @
            $position = $arobase + 1;
            continue;
        }
        $lu = lireChampsBibtex(substr($texte, $i + 1, $fin - $i - 1));
        if ($lu === null) {
            $references[] = ['numero' => $numero, 'type' => $type,
                'erreur' => t('import.anomalie.bibtex_mal_ecrite', ['%type%' => $type])];
        } else {
            $references[] = ['numero' => $numero, 'type' => $type, 'cle' => $lu['cle'], 'champs' => $lu['champs']];
        }
        $position = $fin + 1;
    }
    return $references;
}

// enlève le LaTeX d'un texte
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

    // strtr remplace d'abord le plus long
    $texte = strtr($texte, $remplacements);
    // les autres commandes sont enlevées mais on garde leur contenu
    $texte = preg_replace('/\\\\[a-zA-Z]+\s*/', '', $texte);
    $texte = str_replace(['{', '}'], '', $texte);
    return trim(preg_replace('/\s+/', ' ', $texte));
}

// met les auteurs dans le bon ordre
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

// DOI sans l'adresse devant et en minuscules
function nettoyerDoi(string $doi): string
{
    $doi = strtolower(trim($doi));
    return preg_replace('#^(https?://(dx\.)?doi\.org/|doi:)#', '', $doi);
}

// numéro du mois ou 0 si on ne le reconnaît pas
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

// champs propres aux publications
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

// transforme une référence en ligne d'import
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
        $ligne = signalerAnomalie($ligne, t('import.anomalie.titre_manquant'), true);
    } elseif (tropLong($titre, 255)) {
        $titre = mb_substr($titre, 0, 255, 'UTF-8');
        $ligne = signalerAnomalie($ligne, t('import.anomalie.titre_raccourci'), false);
    }
    $ligne['titre'] = $titre;

    // l'année est obligatoire et le mois facultatif
    $annee = substr($champs['year'] ?? ($champs['date'] ?? ''), 0, 4);
    if (!ctype_digit($annee) || (int) $annee < 1900 || (int) $annee > (int) date('Y') + 1) {
        $ligne = signalerAnomalie($ligne, t('import.anomalie.annee_invalide'), true);
    } else {
        $mois = moisBibtex($champs['month'] ?? '');
        $ligne['date_activite'] = sprintf('%04d-%02d-01', (int) $annee, $mois > 0 ? $mois : 1);
    }

    if (!isset(TYPES_BIBTEX[$type])) {
        $acceptes = '@' . implode(', @', array_keys(TYPES_BIBTEX));
        $ligne = signalerAnomalie($ligne, t('import.anomalie.type_non_pris', ['%type%' => $type, '%acceptes%' => $acceptes]), true);
    } else {
        $ligne['type_code'] = TYPES_BIBTEX[$type];
        $champsDuType = CHAMPS_PAR_TYPE[$ligne['type_code']];
        $valeurs = champsPropresBibtex($champs);
        foreach ($champsDuType as $nom => $champ) {
            if ($champ['obligatoire'] && trim($valeurs[$nom]) === '') {
                $ligne = signalerAnomalie($ligne, t('import.anomalie.champ_manquant', ['%champ%' => $champ['libelle']]), true);
            }
        }
        $ligne['description'] = descriptionImport($champsDuType, $valeurs);
    }

    // identifiant du chercheur s'il y en a un
    foreach (array_keys(IDENTIFIANTS_CHERCHEUR) as $nom) {
        if (($champs[$nom] ?? '') !== '' && $ligne['identifiant'] === null) {
            $ligne['identifiant'] = mb_substr($champs[$nom], 0, 100, 'UTF-8');
        }
    }

    // clé avec le DOI sinon l'id HAL sinon le titre et l'année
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

// erreur si ce n'est pas du BibTeX utilisable
function erreurFormatBibtex(string $texte): ?string
{
    if (strpos($texte, "\0") !== false) {
        return t('import.format_bibtex_non_texte');
    }
    if (!lireBibtex($texte)) {
        return t('import.format_bibtex_aucune_reference');
    }
    return null;
}

// lecture d'un fichier CSV

// lignes d'un CSV avec le séparateur deviné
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

    // fgetcsv gère les guillemets donc on passe par un flux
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

// noms des colonnes de la première ligne
function entetesEnseignement(array $valeurs): array
{
    $entetes = [];
    foreach ($valeurs as $valeur) {
        $nom = str_replace(' ', '_', texteComparable((string) $valeur));
        $entetes[] = ALIAS_COLONNES_ENSEIGNEMENT[$nom] ?? $nom;
    }
    return $entetes;
}

// erreur si ce n'est pas un CSV utilisable
function erreurFormatEnseignement(string $texte): ?string
{
    if (strpos($texte, "\0") !== false) {
        return t('import.format_csv_non_texte');
    }
    $lignes = lireCsv($texte);
    if (count($lignes) < 2) {
        return t('import.format_csv_sans_donnees');
    }
    $entetes = entetesEnseignement($lignes[0]['valeurs']);
    $manquantes = [];
    foreach (COLONNES_ENSEIGNEMENT as $colonne => $obligatoire) {
        if ($obligatoire && !in_array($colonne, $entetes, true)) {
            $manquantes[] = $colonne;
        }
    }
    if ($manquantes) {
        return t('import.format_csv_colonnes_absentes', [
            '%manquantes%' => implode(', ', $manquantes),
            '%attendues%' => implode(';', array_keys(COLONNES_ENSEIGNEMENT)),
        ]);
    }
    return null;
}

// date au format AAAA-MM-JJ ou null
function dateDepuisTexte(string $texte): ?string
{
    $texte = trim($texte);
    if (preg_match('#^([0-9]{1,2})/([0-9]{1,2})/([0-9]{4})$#', $texte, $morceaux)) {
        $texte = sprintf('%04d-%02d-%02d', (int) $morceaux[3], (int) $morceaux[2], (int) $morceaux[1]);
    }
    return dateValide($texte) ? $texte : null;
}

// transforme une ligne du fichier en ligne d'import
function ligneDepuisEnseignement(int $numero, array $entetes, array $valeurs): array
{
    $ligne = nouvelleLigneImport($numero);
    $ligne['type_code'] = 'ENS';
    $donnees = array_fill_keys(array_keys(COLONNES_ENSEIGNEMENT), '');
    foreach ($entetes as $position => $nom) {
        // si deux colonnes ont le même nom la première remplie compte
        if (isset($donnees[$nom]) && $donnees[$nom] === '') {
            $donnees[$nom] = trim((string) ($valeurs[$position] ?? ''));
        }
    }

    if ($donnees['identifiant'] === '') {
        $ligne = signalerAnomalie($ligne, t('import.anomalie.identifiant_manquant'), true);
    } else {
        $ligne['identifiant'] = mb_substr($donnees['identifiant'], 0, 100, 'UTF-8');
    }

    $ligne['date_activite'] = dateDepuisTexte($donnees['date']);
    if ($ligne['date_activite'] === null) {
        $ligne = signalerAnomalie($ligne, t('import.anomalie.date_invalide', ['%date%' => $donnees['date']]), true);
    }

    $heures = str_replace(',', '.', $donnees['heures']);
    if (!is_numeric($heures) || (float) $heures <= 0 || (float) $heures > 1000) {
        $ligne = signalerAnomalie($ligne, t('import.anomalie.heures_invalides', ['%heures%' => $donnees['heures']]), true);
        $heures = '';
    } else {
        // on enlève les zéros inutiles
        $heures = rtrim(rtrim(number_format((float) $heures, 2, '.', ''), '0'), '.');
    }

    if ($donnees['enseignement'] === '') {
        $ligne = signalerAnomalie($ligne, t('import.anomalie.intitule_manquant'), true);
    }
    if (tropLong($donnees['type'], 20) || tropLong($donnees['formation'], 255)) {
        $ligne = signalerAnomalie($ligne, t('import.anomalie.type_trop_long'), true);
    }
    $titre = $donnees['enseignement'] . ($donnees['type'] !== '' ? ' (' . $donnees['type'] . ')' : '');
    if (tropLong($titre, 255)) {
        $titre = mb_substr($titre, 0, 255, 'UTF-8');
        $ligne = signalerAnomalie($ligne, t('import.anomalie.intitule_raccourci'), false);
    }
    $ligne['titre'] = $titre;
    $ligne['description'] = descriptionImport(CHAMPS_PAR_TYPE['ENS'], [
        'volume_horaire' => $heures, 'formation' => $donnees['formation'],
    ]);

    // clé de l'enseignement sans les heures qui peuvent être mises à jour
    if ($ligne['date_activite'] !== null && $donnees['enseignement'] !== '') {
        $ligne['cle'] = cleImport('ens', $ligne['date_activite'] . ' ' . texteComparable($donnees['enseignement'])
            . ' | ' . texteComparable($donnees['type']) . ' | ' . texteComparable($donnees['formation']));
    }
    return $ligne;
}

// HAL

// adresse de l'API HAL pour cet identifiant
function adresseHal(string $nom, string $valeur): string
{
    return URL_API_HAL . '?' . http_build_query([
        'q' => CHAMPS_HAL[$nom] . ':"' . $valeur . '"',
        'wt' => 'bibtex',
        'rows' => LIGNES_MAX_IMPORT,
    ]);
}
