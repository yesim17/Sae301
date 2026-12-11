<?php
// controller/journal.php
// Consultation du journal des actions (US-01). Réservée à la permission JOURNAL_VIEW,
// qui n'est jamais accordée au gestionnaire RH (le journal contient du contenu scientifique).

function pageJournal(PDO $pdo): void
{
    // Un filtre inconnu est ignoré plutôt que de provoquer une erreur.
    $filtres = [
        'action' => isset(ACTIONS_JOURNAL[get('action')]) ? get('action') : '',
        'objet' => isset(OBJETS_JOURNAL[get('objet')]) ? get('objet') : '',
    ];

    afficher('journal/index', [
        'filtres' => $filtres,
        'entrees' => lireJournal($pdo, $filtres),
    ]);
}
