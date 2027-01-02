<?php
// controller/journal.php
// journal des actions jamais donné au gestionnaire RH

// affiche le journal avec les filtres
function pageJournal(PDO $pdo): void
{
    // un filtre inconnu est ignoré
    $filtres = [
        'action' => isset(ACTIONS_JOURNAL[get('action')]) ? get('action') : '',
        'objet' => isset(OBJETS_JOURNAL[get('objet')]) ? get('objet') : '',
    ];

    afficher('journal/index', [
        'filtres' => $filtres,
        'entrees' => lireJournal($pdo, $filtres),
    ]);
}
