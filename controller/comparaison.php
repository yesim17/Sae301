<?php
// controller/comparaison.php
// compare deux campagnes pour une entité du responsable

require_once __DIR__ . '/../model/campagne.php';
require_once __DIR__ . '/../model/comparaison.php';
require_once __DIR__ . '/../model/tableau.php';

// nombre de jours d'une campagne
function dureeEnJours(array $campagne): int
{
    return (new DateTime($campagne['date_debut']))->diff(new DateTime($campagne['date_fin']))->days + 1;
}

// met les lignes sous la forme type vers total
function regrouperParType(array $lignes): array
{
    $res = [];
    foreach ($lignes as $l) {
        $res[$l['type']] = (int) $l['total'];
    }
    return $res;
}

// page de comparaison
function pageComparaison(PDO $pdo): void
{
    // seulement pour les responsables sur leur périmètre
    $perimetre = perimetreResponsable($pdo, (int) moi()['id']);
    if (!$perimetre) {
        erreur(403, t('comparaison.reserve_responsables'));
    }
    $entites = entitesDuPerimetre($pdo, $perimetre);
    $toutesEntites = $pdo->query('SELECT id, nom, type_entite, parent_id FROM entite')->fetchAll();

    // par défaut la première entité du périmètre
    $idEntite = idDepuis(get('entite'));
    if ($idEntite === 0) {
        $idEntite = (int) $entites[0]['id'];
    }
    if (!in_array($idEntite, $perimetre, true)) {
        erreur(403, t('tableau.hors_perimetre'));
    }
    $entite = null;
    foreach ($entites as $choix) {
        if ((int) $choix['id'] === $idEntite) {
            $entite = $choix;
        }
    }
    // l'entité et tout ce qui est en dessous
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
            $erreurs[] = t('comparaison.erreur_campagnes');
        } else {
            $a = $parId[$idA];
            $b = $parId[$idB];

            // comparer une campagne avec elle-même ne sert à rien
            if ($idA === $idB || ($a['date_debut'] === $b['date_debut'] && $a['date_fin'] === $b['date_fin'])) {
                $erreurs[] = t('comparaison.erreur_identiques');
            } else {
                // durées différentes donc on prévient
                $dureeA = dureeEnJours($a);
                $dureeB = dureeEnJours($b);
                if ($dureeA !== $dureeB) {
                    $alertes[] = t('comparaison.alerte_duree', ['%duree_a%' => $dureeA, '%duree_b%' => $dureeB]);
                }

                $parTypeA = regrouperParType(agregerActivitesParTypePerimetre($pdo, $entiteIds, $a['date_debut'], $a['date_fin']));
                $parTypeB = regrouperParType(agregerActivitesParTypePerimetre($pdo, $entiteIds, $b['date_debut'], $b['date_fin']));

                // sans activité on ne peut pas comparer
                if (!$parTypeA || !$parTypeB) {
                    $insuffisant = true;
                } else {
                    $types = array_unique(array_merge(array_keys($parTypeA), array_keys($parTypeB)));
                    sort($types);

                    // 0 si le type n'est pas dans la campagne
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
