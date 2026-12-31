<?php
// controller/import.php
// import des publications et des données d'enseignement
// prévisualisation puis validation et on peut annuler

require_once __DIR__ . '/../model/import.php';

// lit le fichier envoyé et vérifie son extension
function lireFichierEnvoye(string $champ, array $extensions): array
{
    $fichier = $_FILES[$champ] ?? null;
    if (!is_array($fichier) || !isset($fichier['error']) || !is_int($fichier['error'])
        || $fichier['error'] === UPLOAD_ERR_NO_FILE) {
        return ['erreur' => t('import.message.choisir_fichier')];
    }
    if ($fichier['error'] === UPLOAD_ERR_INI_SIZE || $fichier['error'] === UPLOAD_ERR_FORM_SIZE
        || $fichier['size'] > TAILLE_MAX_IMPORT) {
        return ['erreur' => t('import.message.trop_volumineux', ['%taille%' => TAILLE_MAX_IMPORT / 1024 / 1024])];
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'])) {
        return ['erreur' => t('import.message.non_recu')];
    }
    $nom = basename((string) $fichier['name']);
    $extension = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
    if (!in_array($extension, $extensions, true)) {
        return ['erreur' => t('import.message.format', [
            '%extension%' => $extension !== '' ? ' (.' . $extension . ')' : '',
            '%acceptes%' => '.' . implode(', .', $extensions),
        ])];
    }
    // on renvoie le texte en UTF-8
    return ['nom' => $nom, 'texte' => texteEnUtf8((string) file_get_contents($fichier['tmp_name']))];
}

// redirige ou renvoie juste l'adresse si ça vient de la barre de progression
function allerApresEnvoi(string $page, array $params = []): void
{
    if (($_SERVER['HTTP_X_ENVOI_PROGRESSION'] ?? '') === '1') {
        header('Content-Type: text/plain; charset=utf-8');
        echo lien($page, $params);
        exit;
    }
    rediriger($page, $params);
}

// vrai si la personne peut s'occuper de cet import
function peutGererImport(array $import): bool
{
    if ($import['nature'] === 'ENSEIGNEMENT') {
        return peut('IMPORT_ENSEIGNEMENT');
    }
    return (int) $import['pour_personnel_id'] === (int) moi()['id'] && peut('ACTIVITE_CREATE');
}

// renvoie l'import ou une erreur 404 ou 403
function importAutorise(PDO $pdo, string $id): array
{
    $import = trouverImport($pdo, idDepuis($id));
    if ($import === null) {
        erreur(404, t('import.message.inexistant'));
    }
    if (!peutGererImport($import)) {
        erreur(403, $import['nature'] === 'ENSEIGNEMENT'
            ? messageRefus($pdo, 'IMPORT_ENSEIGNEMENT')
            : t('import.message.acces_refuse'));
    }
    return $import;
}

// page où revenir après un import
function pageDesImports(array $import): string
{
    return $import['nature'] === 'ENSEIGNEMENT' ? 'import-enseignement' : 'mes-imports';
}

// mes imports

// affiche la page mes imports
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

// enregistre mes identifiants de chercheur
function enregistrerMesIdentifiants(PDO $pdo): void
{
    exigerPost();
    $saisis = [];
    foreach (array_keys(IDENTIFIANTS_CHERCHEUR) as $nom) {
        $saisis[$nom] = post($nom);
    }
    // identifiant faux ou déjà pris
    $resultat = validerIdentifiantsChercheur($pdo, $saisis, (int) moi()['id']);
    if ($resultat['erreurs']) {
        afficherMesImports($pdo, $saisis, $resultat['erreurs']);
        return;
    }
    enregistrerIdentifiantsChercheur($pdo, (int) moi()['id'], $resultat['valeurs']);
    flash('succes', t('import.message.identifiants_enregistres'));
    rediriger('mes-imports');
}

// import d'un fichier BibTeX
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

// import depuis HAL
function importerDepuisHal(PDO $pdo): void
{
    exigerPost();
    $nom = post('identifiant');
    if (!isset(IDENTIFIANTS_CHERCHEUR[$nom])) {
        erreur(400, t('import.message.identifiant_inconnu'));
    }
    $moi = (int) moi()['id'];
    // on prend l'identifiant du profil pas celui du navigateur
    $valeur = identifiantsChercheur($pdo, $moi)[$nom];
    $libelle = IDENTIFIANTS_CHERCHEUR[$nom];
    if ($valeur === null) {
        flash('erreur', t('import.message.identifiant_absent', ['%libelle%' => $libelle]));
        rediriger('mes-imports');
    }
    // HAL ne répond pas donc on propose le fichier BibTeX
    $texte = telechargerDepuisHal(adresseHal($nom, $valeur));
    if ($texte === null) {
        flash('erreur', t('import.message.hal_sans_reponse'));
        rediriger('mes-imports');
    }
    // HAL ne connaît aucune publication
    if (!lireBibtex($texte)) {
        flash('erreur', t('import.message.hal_aucune', ['%libelle%' => $libelle, '%valeur%' => $valeur]));
        rediriger('mes-imports');
    }
    $importId = previsualiserPublications($pdo, $texte, "HAL ($libelle $valeur)", $moi, $moi);
    rediriger('import', ['id' => $importId]);
}

// import des enseignements

// page d'import des enseignements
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

// rapport d'un import

// affiche chaque ligne avec ses anomalies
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

// valide un import
function validerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importAutorise($pdo, post('id'));
    $compteRendu = validerImport($pdo, (int) $import['id']);
    if ($compteRendu === null) {
        flash('erreur', t('import.message.plus_en_attente'));
    } else {
        // message avec le nombre de lignes ajoutées et en erreur
        $morceaux = [];
        $libelles = [
            'CREATION' => t('import.rapport.ajoutees'),
            'MISE_A_JOUR' => t('import.rapport.mises_a_jour'),
            'IDENTIQUE' => t('import.rapport.deja_a_jour'),
        ];
        foreach ($libelles as $action => $libelle) {
            if ($compteRendu[$action] > 0) {
                $morceaux[] = $compteRendu[$action] . ' ' . $libelle;
            }
        }
        if ($compteRendu['ignorees'] > 0) {
            $morceaux[] = t('import.message.lignes_ignorees', ['%n%' => $compteRendu['ignorees']]);
        }
        $detail = $morceaux ? implode(', ', $morceaux) : t('import.message.aucune_donnee');
        flash('succes', t('import.message.valide', ['%detail%' => $detail]));
    }
    rediriger('import', ['id' => $import['id']]);
}

// annule un import validé
function annulerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importAutorise($pdo, post('id'));
    $erreur = annulerImport($pdo, (int) $import['id']);
    if ($erreur !== null) {
        flash('erreur', $erreur);
    } else {
        flash('succes', t('import.message.annule'));
    }
    rediriger('import', ['id' => $import['id']]);
}

// abandonne un import en prévisualisation
function abandonnerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importAutorise($pdo, post('id'));
    if (abandonnerImport($pdo, (int) $import['id'])) {
        flash('succes', t('import.message.abandonne'));
        rediriger(pageDesImports($import));
    }
    flash('erreur', t('import.message.plus_abandonnable'));
    rediriger('import', ['id' => $import['id']]);
}

// compléter une activité importée

// corriger une activité importée tant qu'elle est en brouillon
function pageCompleterActivite(PDO $pdo): void
{
    $id = idDepuis(get('id'));
    $activite = activiteImporteeACompleter($pdo, $id, (int) moi()['id']);
    if ($activite === null) {
        erreur(404, t('import.message.activite_inexistante'));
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
            $erreurs['titre'] = t('import.message.titre_obligatoire');
        } elseif (tropLong($valeurs['titre'], 255)) {
            $erreurs['titre'] = t('import.message.titre_trop_long');
        }
        // ni l'ancienne ni la nouvelle date dans une période gelée
        if (!dateValide($valeurs['date_activite'])) {
            $erreurs['date_activite'] = t('import.message.date_invalide');
        } else {
            foreach ([$activite['date_activite'], $valeurs['date_activite']] as $date) {
                $campagne = campagneGelantLaPeriode($pdo, $date, (int) moi()['id']);
                if ($campagne !== null && !isset($erreurs['date_activite'])) {
                    $erreurs['date_activite'] = messagePeriodeGelee($campagne);
                }
            }
        }
        if (tropLong($valeurs['description'], 5000)) {
            $erreurs['description'] = t('import.message.description_trop_longue');
        }
        if (!$erreurs) {
            completerActiviteImportee($pdo, $activite, $valeurs['titre'], $valeurs['date_activite'],
                $valeurs['description'] !== '' ? $valeurs['description'] : null);
            flash('succes', t('import.message.completee'));
            rediriger('activite', ['id' => $id]);
        }
    }

    afficher('import/completer', ['activite' => $activite, 'valeurs' => $valeurs, 'erreurs' => $erreurs]);
}
