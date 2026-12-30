<?php
// tests/Hceres/demander_rapport.php
// petit script lancé par HceresPostgresTest pour envoyer le formulaire
// on ne peut pas appeler le contrôleur dans le test car rediriger fait exit
// php demander_rapport.php id debut fin

// on charge la connexion et le contrôleur comme le vrai site
require_once __DIR__ . '/../../config/connexion.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../controller/hceres.php';

// on fait comme si cette personne était connectée
$GLOBALS['moi'] = ['id' => (int) $argv[1]];
// on fait comme si le formulaire était envoyé en POST avec les dates passées au script
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['date_debut'] = $argv[2];
$_POST['date_fin'] = $argv[3];
// session vide pour récupérer seulement le message de ce formulaire
$_SESSION = [];

// juste avant la fin on affiche le message pour le test
register_shutdown_function(function (): void {
    // on écrit chaque message flash sur une ligne
    foreach ($_SESSION['flash'] ?? [] as $message) {
        echo $message['type'] . ' : ' . $message['message'] . "\n";
    }
});

// on lance le contrôleur qui finit par une redirection
demanderRapportHceres($pdo);
