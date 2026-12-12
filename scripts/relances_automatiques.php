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
    exit("Ce script se lance en ligne de commande uniquement.\n");
}

date_default_timezone_set('Europe/Paris');

require_once __DIR__ . '/../config/connexion.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../model/journal.php';
require_once __DIR__ . '/../model/relance.php';

definirAuteurJournal(null);

$resultat = lancerEnvoiAutomatique($pdo);
if ($resultat === null) {
    echo "Rien à envoyer : envoi automatique désactivé ou périodicité pas encore écoulée.\n";
    exit(0);
}

echo date('Y-m-d H:i:s') . ' : ' . $resultat['inactivite'] . " relance(s) d'inactivité, "
    . $resultat['echeance'] . " rappel(s) d'échéance, "
    . $resultat['appels_projets'] . " rappel(s) d'appel à projets envoyés.\n";
