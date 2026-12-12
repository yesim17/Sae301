<?php
// scripts/relances_automatiques.php
// US-22 : envoi automatique des relances et rappels (inactivité, échéances de campagne, appels à projets).
//
// À lancer depuis le serveur avec cron, par exemple tous les jours à 8 h :
//     0 8 * * * php /chemin/du/site/scripts/relances_automatiques.php
// Le script ne fait rien si l'envoi automatique est désactivé (page « Relances et rappels »)
// ou si la périodicité choisie n'est pas encore écoulée depuis le dernier passage.
// Les envois automatiques n'ont pas d'expéditeur : la colonne envoyee_par reste vide.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(t('relance.cli_http_refuse') . "\n");
}

date_default_timezone_set('Europe/Paris');

require_once __DIR__ . '/../config/connexion.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../model/journal.php';
require_once __DIR__ . '/../model/relance.php';

definirAuteurJournal(null);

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
