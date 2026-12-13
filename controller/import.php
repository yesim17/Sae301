<?php
// controller/import.php
// US-12 : import des publications (par le personnel, pour lui-même) et des données d'enseignement
// (par l'administrateur fonctionnel), avec prévisualisation, rapport d'anomalies, validation et annulation.

require_once __DIR__ . '/../model/import.php';

/**
 * Lit le fichier envoyé par le formulaire. Renvoie ['nom' => ..., 'texte' => ...] ou ['erreur' => message].
 * Seules les extensions de la liste sont acceptées : un autre fichier est refusé (« format non supporté »).
 */
function lireFichierEnvoye(string $champ, array $extensions): array
{
    $fichier = $_FILES[$champ] ?? null;
    if (!is_array($fichier) || !isset($fichier['error']) || !is_int($fichier['error'])
        || $fichier['error'] === UPLOAD_ERR_NO_FILE) {
        return ['erreur' => 'Choisissez un fichier à importer.'];
    }
    if ($fichier['error'] === UPLOAD_ERR_INI_SIZE || $fichier['error'] === UPLOAD_ERR_FORM_SIZE
        || $fichier['size'] > TAILLE_MAX_IMPORT) {
        return ['erreur' => 'Fichier trop volumineux : ' . (TAILLE_MAX_IMPORT / 1024 / 1024) . ' Mo au maximum.'];
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'])) {
        return ['erreur' => "Le fichier n'a pas pu être reçu. Réessayez."];
    }
    $nom = basename((string) $fichier['name']);
    $extension = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
    if (!in_array($extension, $extensions, true)) {
        return ['erreur' => 'Format non supporté' . ($extension !== '' ? ' (.' . $extension . ')' : '')
            . ' : seuls les fichiers .' . implode(', .', $extensions) . ' sont acceptés.'];
    }
    return ['nom' => $nom, 'texte' => texteEnUtf8((string) file_get_contents($fichier['tmp_name']))];
}

/**
 * Après l'envoi d'un fichier : redirection habituelle, ou simple adresse de la page suivante quand l'envoi a été
 * fait par assets/app.js (barre de progression). Le script ouvre alors lui-même cette page.
 */
function allerApresEnvoi(string $page, array $params = []): void
{
    if (($_SERVER['HTTP_X_ENVOI_PROGRESSION'] ?? '') === '1') {
        header('Content-Type: text/plain; charset=utf-8');
        echo lien($page, $params);
        exit;
    }
    rediriger($page, $params);
}

/** Qui peut voir, valider ou annuler un import. */
function peutGererImport(array $import): bool
{
    if ($import['nature'] === 'ENSEIGNEMENT') {
        return peut('IMPORT_ENSEIGNEMENT');
    }
    return (int) $import['pour_personnel_id'] === (int) moi()['id'] && peut('ACTIVITE_CREATE');
}

/** Import désigné par le paramètre id, s'il existe et si la personne connectée peut le gérer. */
function importAutorise(PDO $pdo, string $id): array
{
    $import = trouverImport($pdo, idDepuis($id));
    if ($import === null) {
        erreur(404, "Cet import n'existe pas.");
    }
    if (!peutGererImport($import)) {
        erreur(403, $import['nature'] === 'ENSEIGNEMENT'
            ? messageRefus($pdo, 'IMPORT_ENSEIGNEMENT')
            : "Accès refusé : cet import concerne les publications d'une autre personne.");
    }
    return $import;
}

/** Page à laquelle revenir depuis un import : la page d'import de sa nature. */
function pageDesImports(array $import): string
{
    return $import['nature'] === 'ENSEIGNEMENT' ? 'import-enseignement' : 'mes-imports';
}

// ---------- Mes imports : identifiants, publications, données importées ----------

function afficherMesImports(PDO $pdo, array $identifiants, array $erreurs): void
{
    $moi = (int) moi()['id'];
    afficher('import/mes-imports', [
        'identifiants' => $identifiants,
        'enregistres' => identifiantsChercheur($pdo, $moi),
        'erreurs' => $erreurs,
        'imports' => importsPublicationsDe($pdo, $moi),
        'activites' => activitesImportees($pdo, $moi),
    ]);
}

function pageMesImports(PDO $pdo): void
{
    afficherMesImports($pdo, identifiantsChercheur($pdo, (int) moi()['id']), []);
}

function enregistrerMesIdentifiants(PDO $pdo): void
{
    exigerPost();
    $saisis = [];
    foreach (array_keys(IDENTIFIANTS_CHERCHEUR) as $nom) {
        $saisis[$nom] = post($nom);
    }
    $resultat = validerIdentifiantsChercheur($pdo, $saisis, (int) moi()['id']);
    if ($resultat['erreurs']) {
        afficherMesImports($pdo, $saisis, $resultat['erreurs']);
        return;
    }
    enregistrerIdentifiantsChercheur($pdo, (int) moi()['id'], $resultat['valeurs']);
    flash('succes', 'Identifiants enregistrés.');
    rediriger('mes-imports');
}

function importerPublications(PDO $pdo): void
{
    exigerPost();
    $fichier = lireFichierEnvoye('fichier', ['bib']);
    $erreur = $fichier['erreur'] ?? erreurFormatBibtex($fichier['texte']);
    if ($erreur !== null) {
        flash('erreur', $erreur);
        allerApresEnvoi('mes-imports');
    }
    $moi = (int) moi()['id'];
    $importId = previsualiserPublications($pdo, $fichier['texte'], $fichier['nom'], $moi, $moi);
    allerApresEnvoi('import', ['id' => $importId]);
}

/** Import des publications de la personne depuis HAL, à partir de l'un de ses identifiants enregistrés. */
function importerDepuisHal(PDO $pdo): void
{
    exigerPost();
    $nom = post('identifiant');
    if (!isset(IDENTIFIANTS_CHERCHEUR[$nom])) {
        erreur(400, 'Identifiant inconnu.');
    }
    $moi = (int) moi()['id'];
    // On n'utilise que l'identifiant enregistré dans le profil, jamais une valeur envoyée par le navigateur.
    $valeur = identifiantsChercheur($pdo, $moi)[$nom];
    $libelle = IDENTIFIANTS_CHERCHEUR[$nom];
    if ($valeur === null) {
        flash('erreur', "Enregistrez d'abord votre $libelle dans « Mes identifiants de chercheur ».");
        rediriger('mes-imports');
    }
    $texte = telechargerDepuisHal(adresseHal($nom, $valeur));
    if ($texte === null) {
        flash('erreur', "HAL n'a pas répondu (le serveur n'a peut-être pas accès à Internet). "
            . 'Vous pouvez exporter vos publications depuis HAL au format BibTeX, puis importer ce fichier.');
        rediriger('mes-imports');
    }
    if (!lireBibtex($texte)) {
        flash('erreur', "HAL ne connaît aucune publication pour l'identifiant $libelle $valeur.");
        rediriger('mes-imports');
    }
    $importId = previsualiserPublications($pdo, $texte, "HAL ($libelle $valeur)", $moi, $moi);
    rediriger('import', ['id' => $importId]);
}

// ---------- Import des données d'enseignement (administrateur fonctionnel) ----------

function pageImportEnseignement(PDO $pdo): void
{
    $erreurs = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $fichier = lireFichierEnvoye('fichier', ['csv', 'txt']);
        $erreur = $fichier['erreur'] ?? erreurFormatEnseignement($fichier['texte']);
        if ($erreur === null) {
            $importId = previsualiserEnseignement($pdo, $fichier['texte'], $fichier['nom'], (int) moi()['id']);
            allerApresEnvoi('import', ['id' => $importId]);
        }
        $erreurs['fichier'] = $erreur;
    }
    afficher('import/enseignement', [
        'erreurs' => $erreurs,
        'imports' => importsEnseignement($pdo),
    ]);
}

// ---------- Rapport d'un import : prévisualisation, validation, annulation ----------

function pageImport(PDO $pdo): void
{
    $import = importAutorise($pdo, get('id'));
    $lignes = lignesImport($pdo, (int) $import['id']);
    afficher('import/rapport', [
        'import' => $import,
        'lignes' => $lignes,
        'resume' => resumeImport($lignes),
        'retour' => pageDesImports($import),
    ]);
}

function validerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importAutorise($pdo, post('id'));
    $compteRendu = validerImport($pdo, (int) $import['id']);
    if ($compteRendu === null) {
        flash('erreur', "Cet import n'est plus en attente de validation.");
    } else {
        $morceaux = [];
        $libelles = ['CREATION' => 'ajoutée(s)', 'MISE_A_JOUR' => 'mise(s) à jour', 'IDENTIQUE' => 'déjà à jour'];
        foreach ($libelles as $action => $libelle) {
            if ($compteRendu[$action] > 0) {
                $morceaux[] = $compteRendu[$action] . ' ' . $libelle;
            }
        }
        if ($compteRendu['ignorees'] > 0) {
            $morceaux[] = $compteRendu['ignorees'] . ' ligne(s) en erreur ignorée(s)';
        }
        flash('succes', 'Import validé : ' . ($morceaux ? implode(', ', $morceaux) : 'aucune donnée enregistrée') . '.');
    }
    rediriger('import', ['id' => $import['id']]);
}

function annulerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importAutorise($pdo, post('id'));
    $erreur = annulerImport($pdo, (int) $import['id']);
    if ($erreur !== null) {
        flash('erreur', $erreur);
    } else {
        flash('succes', 'Import annulé : ses données ont été retirées des dossiers, les anciennes valeurs sont rétablies.');
    }
    rediriger('import', ['id' => $import['id']]);
}

function abandonnerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importAutorise($pdo, post('id'));
    if (abandonnerImport($pdo, (int) $import['id'])) {
        flash('succes', 'Import abandonné : rien n\'a été enregistré.');
        rediriger(pageDesImports($import));
    }
    flash('erreur', "Cet import n'est plus en attente de validation : il ne peut plus être abandonné.");
    rediriger('import', ['id' => $import['id']]);
}

// ---------- Contrôle et complément d'une activité importée par la personne concernée ----------

function pageCompleterActivite(PDO $pdo): void
{
    $id = idDepuis(get('id'));
    $activite = activiteImporteeACompleter($pdo, $id, (int) moi()['id']);
    if ($activite === null) {
        erreur(404, "Cette activité n'existe pas, n'a pas été importée dans votre dossier, ou a déjà été soumise.");
    }
    $valeurs = [
        'titre' => $activite['titre'],
        'date_activite' => $activite['date_activite'],
        'description' => (string) $activite['description'],
    ];
    $erreurs = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $valeurs = ['titre' => post('titre'), 'date_activite' => post('date_activite'), 'description' => post('description')];
        if ($valeurs['titre'] === '') {
            $erreurs['titre'] = 'Le titre est obligatoire.';
        } elseif (tropLong($valeurs['titre'], 255)) {
            $erreurs['titre'] = 'Le titre ne doit pas dépasser 255 caractères.';
        }
        if (!dateValide($valeurs['date_activite'])) {
            $erreurs['date_activite'] = "La date n'est pas valide.";
        } else {
            // US-14 : ni l'ancienne ni la nouvelle date ne doivent être dans une période gelée.
            foreach ([$activite['date_activite'], $valeurs['date_activite']] as $date) {
                $campagne = campagneGelantLaPeriode($pdo, $date, (int) moi()['id']);
                if ($campagne !== null && !isset($erreurs['date_activite'])) {
                    $erreurs['date_activite'] = messagePeriodeGelee($campagne);
                }
            }
        }
        if (tropLong($valeurs['description'], 5000)) {
            $erreurs['description'] = 'La description ne doit pas dépasser 5000 caractères.';
        }
        if (!$erreurs) {
            completerActiviteImportee($pdo, $activite, $valeurs['titre'], $valeurs['date_activite'],
                $valeurs['description'] !== '' ? $valeurs['description'] : null);
            flash('succes', 'Activité complétée. Pensez à la soumettre depuis « Mon dossier » quand elle est prête.');
            rediriger('activite', ['id' => $id]);
        }
    }

    afficher('import/completer', ['activite' => $activite, 'valeurs' => $valeurs, 'erreurs' => $erreurs]);
}
