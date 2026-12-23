<?php

require_once __DIR__ . '/../model/hceres.php';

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

function demanderRapportHceres(PDO $pdo): void
{
    exigerPost();
    $utilisateur = moi();
    $dateDebut = post('date_debut');
    $dateFin = post('date_fin');

    $erreurs = [];
    if ($dateDebut === '' || !dateValide($dateDebut)) {
        $erreurs['date_debut'] = 'Date de début invalide.';
    }
    if ($dateFin === '' || !dateValide($dateFin)) {
        $erreurs['date_fin'] = 'Date de fin invalide.';
    }
    if (empty($erreurs) && $dateDebut > $dateFin) {
        $erreurs['date_fin'] = 'La date de fin doit être après la date de début.';
    }

    if (!empty($erreurs)) {
        $demandes = demandesRapportHceresPourPersonnel($pdo, (int) $utilisateur['id']);
        afficher('hceres/index', [
            'demandes' => $demandes,
            'erreurs' => $erreurs,
            'valeurs' => ['date_debut' => $dateDebut, 'date_fin' => $dateFin],
        ]);
        return;
    }

    $campagnes = campagnesNonCloseesSurPeriode($pdo, $dateDebut, $dateFin);
    $avertissement = construireAvertissement($campagnes);

    creerDemandeRapportHceres($pdo, (int) $utilisateur['id'], $dateDebut, $dateFin, $avertissement);

    $message = "Votre demande a bien été prise en compte. "
        . "Le rapport est généré en tâche de fond. "
        . "Un lien de téléchargement vous sera envoyé par e-mail dès qu'il est prêt.";
    if ($avertissement !== null) {
        $message .= " " . $avertissement;
    }
    ajouterFlash('succes', $message);
    rediriger('hceres');
}

function telechargerRapportHceres(PDO $pdo): void
{
    $id = (int) ($_GET['id'] ?? 0);
    $utilisateur = moi();
    $demande = demandeRapportHceresParId($pdo, $id);

    if ($demande === null || (int) $demande['demande_par'] !== (int) $utilisateur['id']) {
        erreur(404, 'Rapport introuvable.');
        return;
    }
    if ($demande['statut'] !== 'pret') {
        erreur(409, 'Ce rapport n\'est pas encore prêt.');
        return;
    }
    if (empty($demande['chemin_fichier']) || !is_file($demande['chemin_fichier'])) {
        erreur(404, 'Fichier du rapport introuvable.');
        return;
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="rapport-hceres-' . $id . '.docx"');
    header('Content-Length: ' . filesize($demande['chemin_fichier']));
    readfile($demande['chemin_fichier']);
    exit;
}
