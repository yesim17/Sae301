<?php
// controller/gabarit.php
// US-23 : gabarits documentaires (chargement, vérification, activation, archivage, correspondance).
// Réservé à l'administrateur fonctionnel (permission CATALOGUE_ADMIN, vérifiée dans index.php).
// Les règles sont dans model/gabarit.php.

require_once __DIR__ . '/../model/gabarit.php';

/** Liste des gabarits avec leur version active, et formulaire de création d'un nouveau gabarit. */
function pageGabarits(PDO $pdo): void
{
    $valeurs = ['code' => '', 'libelle' => '', 'statut_requis' => '', 'description' => ''];
    $erreurs = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (array_keys($valeurs) as $nom) {
            $valeurs[$nom] = post($nom);
        }
        $valeurs['code'] = strtoupper($valeurs['code']);
        $erreurs = erreursNouveauGabarit($pdo, $valeurs);
        if (!$erreurs) {
            $id = creerGabarit($pdo, $valeurs);
            flash('succes', 'Gabarit créé. Chargez maintenant son fichier de mise en page.');
            rediriger('gabarit', ['id' => $id]);
        }
    }

    $statuts = $pdo->query('SELECT DISTINCT statut_requis FROM gabarit ORDER BY statut_requis')->fetchAll(PDO::FETCH_COLUMN);
    afficher('gabarit/index', [
        'gabarits' => gabaritsPourAdmin($pdo),
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
        'statuts' => $statuts,
    ]);
}

/** Lit le fichier envoyé (JSON). Renvoie ['nom' => ..., 'contenu' => ...] ou ['erreur' => message]. */
function lireFichierGabarit(string $champ): array
{
    $fichier = $_FILES[$champ] ?? null;
    if (!is_array($fichier) || !isset($fichier['error']) || !is_int($fichier['error']) || $fichier['error'] === UPLOAD_ERR_NO_FILE) {
        return ['erreur' => 'Choisissez un fichier de gabarit (.json).'];
    }
    if ($fichier['error'] === UPLOAD_ERR_INI_SIZE || $fichier['error'] === UPLOAD_ERR_FORM_SIZE || $fichier['size'] > TAILLE_MAX_GABARIT) {
        return ['erreur' => 'Fichier trop gros : ' . (TAILLE_MAX_GABARIT / 1024) . ' Ko au maximum.'];
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'])) {
        return ['erreur' => "Le fichier n'a pas pu être reçu. Réessayez."];
    }
    $nom = basename((string) $fichier['name']);
    if (strtolower(pathinfo($nom, PATHINFO_EXTENSION)) !== 'json') {
        return ['erreur' => 'Format non supporté : seuls les fichiers .json sont acceptés.'];
    }
    return ['nom' => $nom, 'contenu' => (string) file_get_contents($fichier['tmp_name'])];
}

/** Page d'un gabarit : sa version active, ses versions (brouillons, archives) et le chargement d'un nouveau fichier. */
function pageGabarit(PDO $pdo): void
{
    $gabarit = gabaritParId($pdo, idDepuis(get('id')));
    if ($gabarit === null) {
        erreur(404, "Ce gabarit n'existe pas.");
    }
    $versions = versionsGabarit($pdo, (int) $gabarit['id']);

    // Chaque brouillon est vérifié à l'affichage : l'administrateur voit tout de suite ce qui bloquerait l'activation.
    foreach ($versions as $i => $version) {
        $versions[$i]['erreurs'] = [];
        if ($version['statut'] === 'BROUILLON') {
            $complete = versionGabaritParId($pdo, (int) $version['id']);
            $versions[$i]['erreurs'] = verifierContenuGabarit($pdo, (string) $complete['contenu'])['erreurs'];
        }
    }

    afficher('gabarit/version', [
        'gabarit' => $gabarit,
        'versions' => $versions,
        'courante' => definitionCourante($pdo, $gabarit),
    ]);
}

/** Charge un fichier de gabarit : il est gardé en brouillon, il faut ensuite l'activer. */
function chargerFichierGabarit(PDO $pdo): void
{
    exigerPost();
    $gabaritId = idDepuis(post('gabarit_id'));
    $fichier = lireFichierGabarit('fichier');
    if (isset($fichier['erreur'])) {
        flash('erreur', $fichier['erreur']);
        rediriger('gabarit', ['id' => $gabaritId]);
    }
    $resultat = chargerVersionGabarit($pdo, $gabaritId, $fichier['nom'], $fichier['contenu']);
    if ($resultat['erreur'] !== null) {
        flash('erreur', $resultat['erreur']);
    } else {
        flash('succes', "Fichier chargé en brouillon. Vérifiez-le puis activez-le : tant qu'il n'est pas activé, il n'est pas utilisé.");
    }
    rediriger('gabarit', ['id' => $gabaritId]);
}

/** Vérifie une version en brouillon puis l'active (l'ancienne est archivée). Une version invalide est refusée. */
function activerGabarit(PDO $pdo): void
{
    exigerPost();
    $version = versionGabaritParId($pdo, idDepuis(post('version_id')));
    if ($version === null) {
        erreur(404, "Cette version n'existe pas.");
    }
    $erreurs = activerVersionGabarit($pdo, (int) $version['id']);
    if ($erreurs) {
        flash('erreur', 'Activation refusée : le gabarit est invalide.');
        foreach ($erreurs as $texte) {
            flash('erreur', $texte);
        }
    } else {
        flash('succes', 'Version ' . (int) $version['numero'] . ' activée. La version précédente est archivée et reste utilisée pour les bilans rétroactifs.');
    }
    rediriger('gabarit', ['id' => $version['gabarit_id']]);
}

/** Abandonne une version en brouillon. */
function abandonnerGabarit(PDO $pdo): void
{
    exigerPost();
    $version = versionGabaritParId($pdo, idDepuis(post('version_id')));
    if ($version === null) {
        erreur(404, "Cette version n'existe pas.");
    }
    $erreur = abandonnerVersionGabarit($pdo, (int) $version['id']);
    flash($erreur === null ? 'succes' : 'erreur', $erreur ?? 'Brouillon abandonné.');
    rediriger('gabarit', ['id' => $version['gabarit_id']]);
}

/** Affiche le contenu d'une version (active, archivée ou brouillon), en lecture seule. */
function pageVersionGabarit(PDO $pdo): void
{
    $version = versionGabaritParId($pdo, idDepuis(get('id')));
    if ($version === null) {
        erreur(404, "Cette version n'existe pas.");
    }
    $gabarit = gabaritParId($pdo, (int) $version['gabarit_id']);
    afficher('gabarit/contenu', [
        'gabarit' => $gabarit,
        'version' => $version,
        'verification' => $version['statut'] === 'BROUILLON' ? verifierContenuGabarit($pdo, (string) $version['contenu']) : null,
        'definition' => $version['statut'] !== 'BROUILLON' ? definitionVersion($pdo, $version, (string) $gabarit['code']) : null,
    ]);
}

/** Correspondance entre les types d'activité et les rubriques d'un gabarit : enregistrer crée une nouvelle version. */
function pageCorrespondanceGabarit(PDO $pdo): void
{
    $gabarit = gabaritParId($pdo, idDepuis(get('id')));
    if ($gabarit === null) {
        erreur(404, "Ce gabarit n'existe pas.");
    }
    $definition = definitionCourante($pdo, $gabarit);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $definition !== null) {
        $recues = is_array($_POST['rubrique'] ?? null) ? $_POST['rubrique'] : [];
        $affectations = [];
        foreach ($recues as $typeId => $libelle) {
            if (is_string($libelle) && ctype_digit((string) $typeId)) {
                $affectations[(int) $typeId] = trim($libelle);
            }
        }
        $erreurs = enregistrerCorrespondance($pdo, (int) $gabarit['id'], $affectations);
        if ($erreurs) {
            foreach ($erreurs as $texte) {
                flash('erreur', $texte);
            }
        } else {
            flash('succes', 'Correspondance enregistrée : nouvelle version du gabarit, activée. La précédente est archivée.');
        }
        rediriger('gabarit-correspondance', ['id' => $gabarit['id']]);
    }

    afficher('gabarit/correspondance', [
        'gabarit' => $gabarit,
        'definition' => $definition,
        'rubriqueParCode' => $definition !== null ? rubriqueParCode($definition) : [],
        'types' => typesCatalogue($pdo),
    ]);
}
