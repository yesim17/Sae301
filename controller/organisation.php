<?php
// controller/organisation.php
// US-04 : page « Organisation » — l'arbre laboratoire > départements > groupes,
// l'ajout d'un département ou d'un groupe par le gestionnaire RH, et les responsables en cours de chaque entité.

require_once __DIR__ . '/../model/organisation.php';

function pageOrganisation(PDO $pdo): void
{
    $erreurs = [];
    $valeurs = ['nom' => '', 'type_entite' => 'GROUPE', 'parent_id' => 0];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        exigerPost();
        $valeurs = [
            'nom' => post('nom'),
            'type_entite' => post('type_entite'),
            'parent_id' => idDepuis(post('parent_id')),
        ];
        $erreurs = validerEntite($pdo, $valeurs);
        if (!$erreurs) {
            $parent = $valeurs['parent_id'] !== 0 ? $valeurs['parent_id'] : null;
            creerEntite($pdo, $valeurs['nom'], $valeurs['type_entite'], $parent);
            flash('succes', t('organisation.flash.ajout', [
                '%type%' => t('organisation.type.' . $valeurs['type_entite']),
                '%nom%' => trim($valeurs['nom']),
            ]));
            rediriger('organisation');
        }
    }

    afficher('organisation/index', [
        'arbre' => arbreOrganisation($pdo),
        // Responsables en cours de chaque entité, affichés à côté de son nom (US-04).
        'responsables' => responsablesParEntite($pdo),
        'parents' => parentsPossibles($pdo),
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
    ]);
}
