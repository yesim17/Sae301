<?php
// controller/tableau.php
// US-15 : tableau de bord consolidé du responsable. Une seule page :
// - en GET, elle affiche le tableau avec les réglages enregistrés (ou ceux par défaut) ;
// - en POST, elle contrôle les réglages choisis (période, périmètre, colonnes, tri, personnels inclus),
//   les enregistre pour la prochaine visite, puis réaffiche le tableau recalculé.

require_once __DIR__ . '/../model/tableau.php';

const MESSAGE_HORS_PERIMETRE = "Accès refusé : vous n'êtes pas responsable de ce périmètre.";

/** Identifiants (entiers) cochés ou envoyés dans une liste du formulaire. */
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

/** Réglages envoyés par le formulaire du tableau de bord. */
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

    // Un clic sur l'en-tête d'une colonne trie sur elle ; un deuxième clic inverse le sens.
    $tri = $anciens['tri'];
    $sens = $anciens['sens'];
    if (post('tri') !== '') {
        if (post('tri') === $anciens['tri']) {
            $sens = $anciens['sens'] === 'ASC' ? 'DESC' : 'ASC';
        } else {
            $tri = post('tri');
            // Les noms se lisent de A à Z, les chiffres du plus grand au plus petit.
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

function pageTableauDeBord(PDO $pdo): void
{
    $moi = (int) moi()['id'];
    $perimetre = perimetreResponsable($pdo, $moi);
    if (!$perimetre) {
        erreur(403, "Accès refusé : le tableau de bord est réservé aux personnes qui ont une responsabilité en cours "
            . '(direction ou responsabilité d\'un laboratoire, d\'un département ou d\'un groupe).');
    }
    $entites = entitesDuPerimetre($pdo, $perimetre);
    $reglages = chargerReglages($pdo, $moi, $entites);
    $erreurs = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post('reinitialiser') !== '') {
            effacerReglages($pdo, $moi);
            flash('succes', "Affichage par défaut rétabli.");
            rediriger('tableau-de-bord');
        }
        $saisie = reglagesPostes($reglages);
        if (!in_array($saisie['entite'], $perimetre, true)) {
            erreur(403, MESSAGE_HORS_PERIMETRE);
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
        // Lien direct vers un périmètre (tableau-de-bord&entite=3) : refusé s'il n'est pas dans le sien.
        $entite = idDepuis(get('entite'));
        if (!in_array($entite, $perimetre, true)) {
            erreur(403, MESSAGE_HORS_PERIMETRE);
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
