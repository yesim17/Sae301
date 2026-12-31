<?php
// controller/gabarit.php
// gabarits de documents pour l'admin fonctionnel

require_once __DIR__ . '/../model/gabarit.php';

// liste des gabarits et création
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
            flash('succes', t('gabarit.message.cree'));
            rediriger('gabarit', ['id' => $id]);
        }
    }

    // statuts déjà utilisés proposés dans le formulaire
    $statuts = $pdo->query('SELECT DISTINCT statut_requis FROM gabarit ORDER BY statut_requis')->fetchAll(PDO::FETCH_COLUMN);
    afficher('gabarit/index', [
        'gabarits' => gabaritsPourAdmin($pdo),
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
        'statuts' => $statuts,
    ]);
}

// lit le fichier json envoyé
function lireFichierGabarit(string $champ): array
{
    $fichier = $_FILES[$champ] ?? null;
    if (!is_array($fichier) || !isset($fichier['error']) || !is_int($fichier['error']) || $fichier['error'] === UPLOAD_ERR_NO_FILE) {
        return ['erreur' => t('gabarit.message.choisir_fichier')];
    }
    if ($fichier['error'] === UPLOAD_ERR_INI_SIZE || $fichier['error'] === UPLOAD_ERR_FORM_SIZE || $fichier['size'] > TAILLE_MAX_GABARIT) {
        return ['erreur' => t('gabarit.message.trop_gros', ['%taille%' => TAILLE_MAX_GABARIT / 1024])];
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'])) {
        return ['erreur' => t('gabarit.message.non_recu')];
    }
    // seulement les fichiers json
    $nom = basename((string) $fichier['name']);
    if (strtolower(pathinfo($nom, PATHINFO_EXTENSION)) !== 'json') {
        return ['erreur' => t('gabarit.message.format')];
    }
    return ['nom' => $nom, 'contenu' => (string) file_get_contents($fichier['tmp_name'])];
}

// page d'un gabarit avec ses versions
function pageGabarit(PDO $pdo): void
{
    $gabarit = gabaritParId($pdo, idDepuis(get('id')));
    if ($gabarit === null) {
        erreur(404, t('gabarit.erreur.inexistant'));
    }
    $versions = versionsGabarit($pdo, (int) $gabarit['id']);

    // on vérifie chaque brouillon pour voir tout de suite ce qui bloque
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

// charge un fichier en brouillon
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
        flash('succes', t('gabarit.message.charge'));
    }
    rediriger('gabarit', ['id' => $gabaritId]);
}

// active un brouillon et archive l'ancienne version
function activerGabarit(PDO $pdo): void
{
    exigerPost();
    $version = versionGabaritParId($pdo, idDepuis(post('version_id')));
    if ($version === null) {
        erreur(404, t('gabarit.erreur.version_inexistante'));
    }
    // activation refusée donc on affiche les erreurs
    $erreurs = activerVersionGabarit($pdo, (int) $version['id']);
    if ($erreurs) {
        flash('erreur', t('gabarit.message.activation_refusee'));
        foreach ($erreurs as $texte) {
            flash('erreur', $texte);
        }
    } else {
        flash('succes', t('gabarit.message.activee', ['%n%' => (int) $version['numero']]));
    }
    rediriger('gabarit', ['id' => $version['gabarit_id']]);
}

// abandonne un brouillon
function abandonnerGabarit(PDO $pdo): void
{
    exigerPost();
    $version = versionGabaritParId($pdo, idDepuis(post('version_id')));
    if ($version === null) {
        erreur(404, t('gabarit.erreur.version_inexistante'));
    }
    $erreur = abandonnerVersionGabarit($pdo, (int) $version['id']);
    flash($erreur === null ? 'succes' : 'erreur', $erreur ?? t('gabarit.message.brouillon_abandonne'));
    rediriger('gabarit', ['id' => $version['gabarit_id']]);
}

// affiche le contenu d'une version sans pouvoir le modifier
function pageVersionGabarit(PDO $pdo): void
{
    $version = versionGabaritParId($pdo, idDepuis(get('id')));
    if ($version === null) {
        erreur(404, t('gabarit.erreur.version_inexistante'));
    }
    $gabarit = gabaritParId($pdo, (int) $version['gabarit_id']);
    afficher('gabarit/contenu', [
        'gabarit' => $gabarit,
        'version' => $version,
        'verification' => $version['statut'] === 'BROUILLON' ? verifierContenuGabarit($pdo, (string) $version['contenu']) : null,
        'definition' => $version['statut'] !== 'BROUILLON' ? definitionVersion($pdo, $version, (string) $gabarit['code']) : null,
    ]);
}

// correspondance entre types et rubriques
// enregistrer crée une nouvelle version active
function pageCorrespondanceGabarit(PDO $pdo): void
{
    $gabarit = gabaritParId($pdo, idDepuis(get('id')));
    if ($gabarit === null) {
        erreur(404, t('gabarit.erreur.inexistant'));
    }
    $definition = definitionCourante($pdo, $gabarit);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $definition !== null) {
        // on garde seulement les valeurs correctes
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
            flash('succes', t('gabarit.message.correspondance_enregistree'));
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
