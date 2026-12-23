<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ce script doit être lancé en ligne de commande.\n");
}

date_default_timezone_set('Europe/Paris');

require_once __DIR__ . '/../config/connexion.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../model/hceres.php';

$urlBase = $argv[1] ?? 'http://localhost';

$traites = 0;
while (($demande = prendreProchaineDemandeHceres($pdo)) !== null) {
    try {
        $volumes = volumesConsolidesLaboratoire($pdo, $demande['date_debut'], $demande['date_fin']);
        $contenu = genererDocxHceres($demande, $volumes);
        $chemin = cheminFichierHceres((int) $demande['id']);
        file_put_contents($chemin, $contenu);
        marquerDemandePrete($pdo, (int) $demande['id'], $chemin);
        envoyerEmailLienRapport($demande, $urlBase);
        $traites++;
        echo "Rapport HCERES #" . $demande['id'] . " généré.\n";
    } catch (Throwable $e) {
        marquerDemandeErreur($pdo, (int) $demande['id'], $e->getMessage());
        echo "Erreur sur la demande #" . $demande['id'] . " : " . $e->getMessage() . "\n";
    }
}

if ($traites === 0) {
    echo "Aucune demande en attente.\n";
}
