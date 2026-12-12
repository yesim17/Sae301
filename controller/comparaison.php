<?php
require_once __DIR__ . '/../model/campagne.php';
require_once __DIR__ . '/../model/comparaison.php';
require_once __DIR__ . '/../model/tableau.php';

function dureeEnJours(array $campagne): int
{
    return (new DateTime($campagne['date_debut']))->diff(new DateTime($campagne['date_fin']))->days + 1;
}

/** Transforme les lignes SQL en tableau [type => total]. */
function regrouperParType(array $lignes): array
{
    $res = [];
    foreach ($lignes as $l) {
        $res[$l['type']] = (int) $l['total'];
    }
    return $res;
}

function pageComparaison(PDO $pdo): void
{
    // US-17 : la comparaison est réservée aux responsables (direction ou responsabilité en cours),
    // et elle porte sur un niveau de leur périmètre : laboratoire, département ou groupe.
    $perimetre = perimetreResponsable($pdo, (int) moi()['id']);
    if (!$perimetre) {
        erreur(403, "Accès refusé : la comparaison de périodes est réservée aux personnes qui ont une responsabilité en cours "
            . "(direction ou responsabilité d'un laboratoire, d'un département ou d'un groupe).");
    }
    $entites = entitesDuPerimetre($pdo, $perimetre);
    $toutesEntites = $pdo->query('SELECT id, nom, type_entite, parent_id FROM entite')->fetchAll();
    $idEntite = idDepuis(get('entite'));
    if ($idEntite === 0) {
        $idEntite = (int) $entites[0]['id'];
    }
    if (!in_array($idEntite, $perimetre, true)) {
        erreur(403, "Accès refusé : vous n'êtes pas responsable de ce périmètre.");
    }
    $entite = null;
    foreach ($entites as $choix) {
        if ((int) $choix['id'] === $idEntite) {
            $entite = $choix;
        }
    }
    $entiteIds = sousEntites($toutesEntites, $idEntite);

    $campagnes = listerCampagnes($pdo);
    $parId = array_column($campagnes, null, 'id');
    $idA = idDepuis(get('a'));
    $idB = idDepuis(get('b'));
    $soumis = get('comparer') !== '';

    $erreurs = [];
    $alertes = [];
    $resultat = null;
    $insuffisant = false;

    if ($soumis) {
        if (!isset($parId[$idA]) || !isset($parId[$idB])) {
            $erreurs[] = 'Choisissez deux campagnes à comparer.';
        } else {
            $a = $parId[$idA];
            $b = $parId[$idB];

            if ($idA === $idB || ($a['date_debut'] === $b['date_debut'] && $a['date_fin'] === $b['date_fin'])) {
                $erreurs[] = 'Les deux périodes sont identiques : choisissez deux périodes différentes.';
            } else {
                $dureeA = dureeEnJours($a);
                $dureeB = dureeEnJours($b);
                if ($dureeA !== $dureeB) {
                    $alertes[] = "Attention : les deux campagnes n'ont pas la même durée ($dureeA jours contre $dureeB jours). La comparaison peut être biaisée.";
                }

                $parTypeA = regrouperParType(agregerActivitesParTypePerimetre($pdo, $entiteIds, $a['date_debut'], $a['date_fin']));
                $parTypeB = regrouperParType(agregerActivitesParTypePerimetre($pdo, $entiteIds, $b['date_debut'], $b['date_fin']));

                if (!$parTypeA || !$parTypeB) {
                    $insuffisant = true;
                } else {
                    $types = array_unique(array_merge(array_keys($parTypeA), array_keys($parTypeB)));
                    sort($types);

                    $serieA = [];
                    $serieB = [];
                    foreach ($types as $type) {
                        $serieA[] = $parTypeA[$type] ?? 0;
                        $serieB[] = $parTypeB[$type] ?? 0;
                    }

                    $resultat = [
                        'entite' => $entite,
                        'a' => $a,
                        'b' => $b,
                        'types' => array_values($types),
                        'serie_a' => $serieA,
                        'serie_b' => $serieB,
                        'total_a' => array_sum($serieA),
                        'total_b' => array_sum($serieB),
                    ];
                }
            }
        }
    }

    afficher('comparaison/index', [
        'entites' => $entites,
        'idEntite' => $idEntite,
        'entite' => $entite,
        'campagnes' => $campagnes,
        'idA' => $idA,
        'idB' => $idB,
        'erreurs' => $erreurs,
        'alertes' => $alertes,
        'resultat' => $resultat,
        'insuffisant' => $insuffisant,
    ]);
}