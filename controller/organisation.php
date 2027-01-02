<?php
// controller/organisation.php
// arbre du labo et ajout d'un département ou d'un groupe

require_once __DIR__ . '/../model/organisation.php';

function pageOrganisation(PDO $pdo): void
{
    $erreurs = [];
    $valeurs = ['nom' => '', 'type_entite' => 'GROUPE', 'parent_id' => 0];

    // on vérifie l'entité puis on la crée
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        exigerPost();
        $valeurs = [
            'nom' => post('nom'),
            'type_entite' => post('type_entite'),
            'parent_id' => idDepuis(post('parent_id')),
        ];
        $erreurs = validerEntite($pdo, $valeurs);
        if (!$erreurs) {
            // le labo n'a pas de parent donc null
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
        // responsables affichés à côté du nom
        'responsables' => responsablesParEntite($pdo),
        'parents' => parentsPossibles($pdo),
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
    ]);
}
