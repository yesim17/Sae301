<?php
// controller/import.php
// US-12 : import des publications (fichier BibTeX ou HAL) et des données d'enseignement de l'établissement.
//
// Cycle commun : dépôt du fichier → prévisualisation (aucune activité créée, chaque ligne reçoit son rapport
// d'anomalies) → validation des lignes sans erreur bloquante, ou abandon. Un import validé peut être annulé.
// La lecture des fichiers et les contrôles sont dans model/import.php et model/lecture_import.php.

require_once __DIR__ . '/../model/import.php';
require_once __DIR__ . '/../model/lecture_import.php';

/** Taille maximale d'un fichier déposé : 2 Mo (au-delà, le serveur peut refuser l'envoi). */
const TAILLE_MAX_FICHIER_IMPORT = 2097152;

/** Un import est visible par la personne qui l'a lancé, celle dont il concerne le dossier, et le gestionnaire de l'enseignement. */
function importVisible(array $import): bool
{
    $utilisateur = moi();
    if ($utilisateur === null) {
        return false;
    }
    if ((int) $import['importe_par'] === (int) $utilisateur['id']) {
        return true;
    }
    if ($import['pour_personnel_id'] !== null && (int) $import['pour_personnel_id'] === (int) $utilisateur['id']) {
        return true;
    }
    return $import['nature'] === 'ENSEIGNEMENT' && peut('IMPORT_ENSEIGNEMENT');
}

/** Vrai pour la personne qui peut valider, annuler ou abandonner cet import. */
function importGerable(array $import): bool
{
    $utilisateur = moi();
    if ($utilisateur === null) {
        return false;
    }
    if ((int) $import['importe_par'] === (int) $utilisateur['id']) {
        return true;
    }
    return $import['nature'] === 'ENSEIGNEMENT' && peut('IMPORT_ENSEIGNEMENT');
}

/** Import demandé dans l'URL, ou page d'erreur. */
function importDemande(PDO $pdo): array
{
    $import = trouverImport($pdo, idDepuis(get('id')));
    if ($import === null) {
        erreur(404, t('import.introuvable'));
    }
    if (!importVisible($import)) {
        erreur(403, t('import.refus'));
    }
    return $import;
}

/** Lit le fichier envoyé par un formulaire. Renvoie ['texte', 'nom'] ou ['erreur']. */
function lireFichierEnvoye(string $champ): array
{
    $fichier = $_FILES[$champ] ?? null;
    if (!is_array($fichier) || ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['erreur' => t('import.erreur_fichier_absent')];
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK) {
        return ['erreur' => t('import.erreur_fichier_envoi')];
    }
    if ((int) ($fichier['size'] ?? 0) > TAILLE_MAX_FICHIER_IMPORT) {
        return ['erreur' => t('import.erreur_fichier_trop_gros', ['%max%' => '2 Mo'])];
    }
    $texte = is_string($fichier['tmp_name'] ?? null) ? file_get_contents($fichier['tmp_name']) : false;
    if ($texte === false) {
        return ['erreur' => t('import.erreur_fichier_illisible')];
    }
    return ['texte' => $texte, 'nom' => (string) ($fichier['name'] ?? 'fichier')];
}

// ---------- Pages ----------

/** Mes imports : identifiants de chercheur, dépôt d'un fichier BibTeX, import HAL, historique et activités importées. */
function pageMesImports(PDO $pdo): void
{
    $personnelId = (int) moi()['id'];
    afficher('import/mes_imports', [
        'identifiants' => identifiantsChercheur($pdo, $personnelId),
        'imports' => importsPublicationsDe($pdo, $personnelId),
        'activites' => activitesImportees($pdo, $personnelId),
    ]);
}

/** Import des données d'enseignement : dépôt du fichier CSV (POST) et historique des imports. */
function pageImportEnseignement(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $fichier = lireFichierEnvoye('fichier');
        if (isset($fichier['erreur'])) {
            flash('erreur', $fichier['erreur']);
            rediriger('import-enseignement');
        }
        $erreur = erreurFormatEnseignement($fichier['texte']);
        if ($erreur !== null) {
            flash('erreur', $erreur);
            rediriger('import-enseignement');
        }
        $importId = previsualiserEnseignement($pdo, $fichier['texte'], $fichier['nom'], (int) moi()['id']);
        rediriger('import', ['id' => $importId]);
    }

    afficher('import/enseignement', [
        'imports' => importsEnseignement($pdo),
        'colonnes' => array_keys(COLONNES_ENSEIGNEMENT),
    ]);
}

/** Aperçu d'un import : chaque ligne avec ses anomalies, puis validation ou abandon. */
function pageImport(PDO $pdo): void
{
    $import = importDemande($pdo);
    $lignes = lignesImport($pdo, (int) $import['id']);
    afficher('import/apercu', [
        'import' => $import,
        'lignes' => $lignes,
        'resume' => resumeImport($lignes),
        'gerable' => importGerable($import),
    ]);
}

/** Complément d'une activité créée par un import : la personne corrige le titre, la date et la description. */
function pageCompleterActivite(PDO $pdo): void
{
    $personnelId = (int) moi()['id'];
    $activite = activiteImporteeACompleter($pdo, idDepuis(get('id')), $personnelId);
    if ($activite === null) {
        erreur(404, t('import.activite_introuvable'));
    }

    $erreurs = [];
    $valeurs = [
        'titre' => (string) $activite['titre'],
        'date_activite' => (string) $activite['date_activite'],
        'description' => (string) ($activite['description'] ?? ''),
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $valeurs = [
            'titre' => post('titre'),
            'date_activite' => post('date_activite'),
            'description' => post('description'),
        ];
        if ($valeurs['titre'] === '') {
            $erreurs['titre'] = t('import.erreur_titre');
        } elseif (tropLong($valeurs['titre'], 255)) {
            $erreurs['titre'] = t('import.erreur_titre_long');
        }
        if (!dateValide($valeurs['date_activite'])) {
            $erreurs['date_activite'] = t('import.erreur_date');
        }
        if ($erreurs === []) {
            completerActiviteImportee(
                $pdo,
                $activite,
                $valeurs['titre'],
                $valeurs['date_activite'],
                $valeurs['description'] !== '' ? $valeurs['description'] : null
            );
            flash('succes', t('import.completer_fait'));
            rediriger('activite', ['id' => (int) $activite['id']]);
        }
    }

    afficher('import/completer', [
        'activite' => $activite,
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
    ]);
}

// ---------- Actions ----------

/** Enregistre l'ORCID, l'IdHAL et l'IdRef de la personne connectée. */
function enregistrerMesIdentifiants(PDO $pdo): void
{
    exigerPost();
    $personnelId = (int) moi()['id'];
    $resultat = validerIdentifiantsChercheur($pdo, [
        'orcid' => post('orcid'),
        'idhal' => post('idhal'),
        'idref' => post('idref'),
    ], $personnelId);

    if ($resultat['erreurs'] !== []) {
        foreach ($resultat['erreurs'] as $message) {
            flash('erreur', $message);
        }
        rediriger('mes-imports');
    }

    enregistrerIdentifiantsChercheur($pdo, $personnelId, $resultat['valeurs']);
    flash('succes', t('import.identifiants_enregistres'));
    rediriger('mes-imports');
}

/** Prévisualise un fichier BibTeX déposé dans le dossier de la personne connectée. */
function importerPublications(PDO $pdo): void
{
    exigerPost();
    $personnelId = (int) moi()['id'];

    $fichier = lireFichierEnvoye('fichier');
    if (isset($fichier['erreur'])) {
        flash('erreur', $fichier['erreur']);
        rediriger('mes-imports');
    }
    $erreur = erreurFormatBibtex($fichier['texte']);
    if ($erreur !== null) {
        flash('erreur', $erreur);
        rediriger('mes-imports');
    }

    $importId = previsualiserPublications($pdo, $fichier['texte'], $fichier['nom'], $personnelId, $personnelId);
    rediriger('import', ['id' => $importId]);
}

/** Prévisualise les publications trouvées dans HAL avec l'identifiant de chercheur de la personne. */
function importerDepuisHal(PDO $pdo): void
{
    exigerPost();
    $personnelId = (int) moi()['id'];
    $identifiants = identifiantsChercheur($pdo, $personnelId);

    $nom = null;
    foreach (['idhal', 'orcid', 'idref'] as $candidat) {
        if (!empty($identifiants[$candidat])) {
            $nom = $candidat;
            break;
        }
    }
    if ($nom === null) {
        flash('erreur', t('import.hal_identifiant_requis'));
        rediriger('mes-imports');
    }

    $valeur = (string) $identifiants[$nom];
    $texte = telechargerDepuisHal(adresseHal($nom, $valeur));
    if ($texte === null) {
        flash('erreur', t('import.hal_indisponible'));
        rediriger('mes-imports');
    }
    if (!lireBibtex($texte)) {
        flash('erreur', t('import.hal_aucun_resultat'));
        rediriger('mes-imports');
    }

    $importId = previsualiserPublications($pdo, $texte, 'HAL — ' . IDENTIFIANTS_CHERCHEUR[$nom] . ' ' . $valeur, $personnelId, $personnelId);
    rediriger('import', ['id' => $importId]);
}

/** Enregistre les lignes sans erreur bloquante de l'import prévisualisé. */
function validerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importDemande($pdo);
    if (!importGerable($import)) {
        erreur(403, t('import.refus'));
    }

    $compteRendu = validerImport($pdo, (int) $import['id']);
    if ($compteRendu === null) {
        flash('erreur', t('import.deja_valide'));
    } else {
        flash('succes', t('import.validation_faite', [
            '%creations%' => $compteRendu['CREATION'],
            '%mises_a_jour%' => $compteRendu['MISE_A_JOUR'],
            '%identiques%' => $compteRendu['IDENTIQUE'],
            '%ignorees%' => $compteRendu['ignorees'],
        ]));
    }
    rediriger('import', ['id' => (int) $import['id']]);
}

/** Annule un import validé : ses créations sont supprimées, ses mises à jour retrouvent les anciennes valeurs. */
function annulerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importDemande($pdo);
    if (!importGerable($import)) {
        erreur(403, t('import.refus'));
    }

    $erreur = annulerImport($pdo, (int) $import['id']);
    flash($erreur === null ? 'succes' : 'erreur', $erreur ?? t('import.annulation_faite'));
    rediriger('import', ['id' => (int) $import['id']]);
}

/** Abandonne un import encore en prévisualisation : il est supprimé avec son rapport. */
function abandonnerImportDepuisRapport(PDO $pdo): void
{
    exigerPost();
    $import = importDemande($pdo);
    if (!importGerable($import)) {
        erreur(403, t('import.refus'));
    }

    $enseignements = $import['nature'] === 'ENSEIGNEMENT';
    if (abandonnerImport($pdo, (int) $import['id'])) {
        flash('succes', t('import.abandon_fait'));
    } else {
        flash('erreur', t('import.abandon_impossible'));
    }
    rediriger($enseignements ? 'import-enseignement' : 'mes-imports');
}
