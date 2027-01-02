<?php
// controller/tableau.php
// tableau de bord du responsable
// en GET on affiche avec les réglages enregistrés
// en POST on recalcule et on enregistre

require_once __DIR__ . '/../model/tableau.php';

// id cochés dans une liste du formulaire
function identifiantsPostes(string $nom): array
{
    $valeurs = is_array($_POST[$nom] ?? null) ? $_POST[$nom] : [];
    $ids = [];
    foreach ($valeurs as $valeur) {
        if (is_string($valeur) && ctype_digit($valeur)) {
            $ids[] = (int) $valeur;
        }
    }
    return $ids;
}

// réglages envoyés par le formulaire
function reglagesPostes(array $anciens): array
{
    $colonnes = [];
    foreach (is_array($_POST['colonnes'] ?? null) ? $_POST['colonnes'] : [] as $colonne) {
        if (is_string($colonne)) {
            $colonnes[] = $colonne;
        }
    }
    $ordre = [];
    foreach (is_array($_POST['ordre'] ?? null) ? $_POST['ordre'] : [] as $colonne => $position) {
        $ordre[(string) $colonne] = is_string($position) ? trim($position) : '';
    }

    // un clic trie la colonne et un deuxième clic inverse
    $tri = $anciens['tri'];
    $sens = $anciens['sens'];
    if (post('tri') !== '') {
        if (post('tri') === $anciens['tri']) {
            $sens = $anciens['sens'] === 'ASC' ? 'DESC' : 'ASC';
        } else {
            $tri = post('tri');
            // les noms de A à Z et les nombres du plus grand au plus petit
            $sens = $tri === 'nom' ? 'ASC' : 'DESC';
        }
    }
    return [
        'debut' => post('debut'),
        'fin' => post('fin'),
        'entite' => idDepuis(post('entite')),
        'colonnes' => $colonnes,
        'ordre' => $ordre,
        'tri' => $tri,
        'sens' => $sens,
    ];
}

// page du tableau de bord
function pageTableauDeBord(PDO $pdo): void
{
    // il faut une responsabilité en cours
    $moi = (int) moi()['id'];
    $perimetre = perimetreResponsable($pdo, $moi);
    if (!$perimetre) {
        erreur(403, t('tableau.reserve_tableau'));
    }
    $entites = entitesDuPerimetre($pdo, $perimetre);
    $reglages = chargerReglages($pdo, $moi, $entites);
    $erreurs = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // bouton réinitialiser
        if (post('reinitialiser') !== '') {
            effacerReglages($pdo, $moi);
            flash('succes', t('tableau.defaut_retabli'));
            rediriger('tableau-de-bord');
        }
        // l'entité doit être dans le périmètre
        $saisie = reglagesPostes($reglages);
        if (!in_array($saisie['entite'], $perimetre, true)) {
            erreur(403, t('tableau.hors_perimetre'));
        }
        $resultat = validerReglages($saisie, $reglages);
        $resultat['reglages']['exclus'] = exclusApresChoix(
            $reglages['exclus'], identifiantsPostes('affiches'), identifiantsPostes('inclus')
        );
        $erreurs = $resultat['erreurs'];
        $reglages = $resultat['reglages'];
        if (!$erreurs) {
            enregistrerReglages($pdo, $moi, $reglages);
            rediriger('tableau-de-bord');
        }
    } elseif (get('entite') !== '') {
        // lien direct vers une entité hors périmètre refusé
        $entite = idDepuis(get('entite'));
        if (!in_array($entite, $perimetre, true)) {
            erreur(403, t('tableau.hors_perimetre'));
        }
        $reglages['entite_id'] = $entite;
    }

    $tableau = tableauDeBord($pdo, $reglages['entite_id'], $reglages['debut'], $reglages['fin'], $reglages['exclus']);
    afficher('tableau/index', [
        'entites' => $entites,
        'reglages' => $reglages,
        'erreurs' => $erreurs,
        'tableau' => $tableau,
        'lignes' => trierLignes($tableau['lignes'], $reglages['tri'], $reglages['sens']),
    ]);
}
