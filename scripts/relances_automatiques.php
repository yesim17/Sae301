<?php
// scripts/relances_automatiques.php
// envoi automatique des relances lancé par cron
// exemple 0 8 * * * php /chemin/du/site/scripts/relances_automatiques.php
// il ne fait rien si l'envoi auto est désactivé ou si c'est trop tôt

// seulement en ligne de commande
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(t('relance.cli_http_refuse') . "\n");
}

date_default_timezone_set('Europe/Paris');

require_once __DIR__ . '/../config/connexion.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../model/journal.php';
require_once __DIR__ . '/../model/relance.php';

// pas d'auteur dans le journal car c'est automatique
definirAuteurJournal(null);

// null veut dire qu'il n'y avait rien à envoyer
$resultat = lancerEnvoiAutomatique($pdo);
if ($resultat === null) {
    echo t('relance.cli_rien_a_envoyer') . "\n";
    exit(0);
}

echo t('relance.cli_resume', [
    '%date%' => date('Y-m-d H:i:s'),
    '%inactivite%' => $resultat['inactivite'],
    '%echeance%' => $resultat['echeance'],
    '%appels%' => $resultat['appels_projets'],
]) . "\n";
