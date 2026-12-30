<?php
// controller/hceres.php
// rapport HCERES
// la demande est mise en attente et le script crée le fichier Word

require_once __DIR__ . '/../model/hceres.php';

// formulaire et dernières demandes
function pageHceres(PDO $pdo): void
{
    $utilisateur = moi();
    $demandes = demandesRapportHceresPourPersonnel($pdo, (int) $utilisateur['id']);
    afficher('hceres/index', [
        'demandes' => $demandes,
        'erreurs' => [],
        'valeurs' => ['date_debut' => '', 'date_fin' => ''],
    ]);
}

// enregistre une demande de rapport
function demanderRapportHceres(PDO $pdo): void
{
    exigerPost();
    $utilisateur = moi();
    $dateDebut = post('date_debut');
    $dateFin = post('date_fin');

    // dates valides et fin après le début
    $erreurs = [];
    if ($dateDebut === '' || !dateValide($dateDebut)) {
        $erreurs['date_debut'] = t('hceres.erreur.date_debut');
    }
    if ($dateFin === '' || !dateValide($dateFin)) {
        $erreurs['date_fin'] = t('hceres.erreur.date_fin');
    }
    if (empty($erreurs) && $dateDebut > $dateFin) {
        $erreurs['date_fin'] = t('hceres.erreur.periode');
    }

    // erreur donc on réaffiche avec les dates saisies
    if (!empty($erreurs)) {
        $demandes = demandesRapportHceresPourPersonnel($pdo, (int) $utilisateur['id']);
        afficher('hceres/index', [
            'demandes' => $demandes,
            'erreurs' => $erreurs,
            'valeurs' => ['date_debut' => $dateDebut, 'date_fin' => $dateFin],
        ]);
        return;
    }

    // campagnes encore ouvertes donc on garde un avertissement
    $campagnes = campagnesNonCloseesSurPeriode($pdo, $dateDebut, $dateFin);
    $avertissement = construireAvertissement($campagnes);

    creerDemandeRapportHceres($pdo, (int) $utilisateur['id'], $dateDebut, $dateFin, $avertissement);

    $message = t('hceres.demande_enregistree');
    if ($avertissement !== null) {
        $message .= " " . $avertissement;
    }
    flash('succes', $message);
    rediriger('hceres');
}

// télécharge un rapport prêt
function telechargerRapportHceres(PDO $pdo): void
{
    $id = (int) ($_GET['id'] ?? 0);
    $utilisateur = moi();
    $demande = demandeRapportHceresParId($pdo, $id);

    // seulement la personne qui l'a demandé
    if ($demande === null || (int) $demande['demande_par'] !== (int) $utilisateur['id']) {
        erreur(404, t('hceres.erreur.introuvable'));
        return;
    }
    if ($demande['statut'] !== 'pret') {
        erreur(409, t('hceres.erreur.pas_pret'));
        return;
    }
    if (empty($demande['chemin_fichier']) || !is_file($demande['chemin_fichier'])) {
        erreur(404, t('hceres.erreur.fichier_introuvable'));
        return;
    }

    // le navigateur télécharge le fichier au lieu de l'ouvrir
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="rapport-hceres-' . $id . '.docx"');
    header('Content-Length: ' . filesize($demande['chemin_fichier']));
    readfile($demande['chemin_fichier']);
    exit;
}
