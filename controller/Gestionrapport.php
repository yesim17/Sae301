<?php
// controller/Gestionrapport.php
// rapport d'activités d'une personne à télécharger

require_once __DIR__ . '/../model/rapport.php';
require_once __DIR__ . '/../model/gabarit.php';

// lit les champs du formulaire
function lireFormulaireRapport(): array
{
    return [
        'date_debut' => post('date_debut'),
        'date_fin' => post('date_fin'),
        'gabarit' => post('gabarit'),
        'format' => post('format'),
    ];
}

// vérifie le formulaire et renvoie les erreurs
function validerRapport(array $valeurs): array
{
    $erreurs = [];

    if ($valeurs['date_debut'] === '') {
        $erreurs['date_debut'] = t('rapport.champ.date_debut_obligatoire');
    } elseif (!dateValide($valeurs['date_debut'])) {
        $erreurs['date_debut'] = t('rapport.champ.date_debut_invalide');
    }

    if ($valeurs['date_fin'] === '') {
        $erreurs['date_fin'] = t('rapport.champ.date_fin_obligatoire');
    } elseif (!dateValide($valeurs['date_fin'])) {
        $erreurs['date_fin'] = t('rapport.champ.date_fin_invalide');
    }

    // la fin ne doit pas être avant le début
    if (!isset($erreurs['date_debut']) && !isset($erreurs['date_fin'])
        && $valeurs['date_debut'] > $valeurs['date_fin']) {
        $erreurs['date_fin'] = t('rapport.champ.date_fin_avant_debut');
    }

    if ($valeurs['gabarit'] === '') {
        $erreurs['gabarit'] = t('rapport.champ.gabarit_obligatoire');
    }

    if (!isset(FORMATS_EXPORT[$valeurs['format']])) {
        $erreurs['format'] = t('rapport.champ.format_obligatoire');
    }

    return $erreurs;
}

// garde le message d'alerte pour la page suivante
function enregistrerAlerteRapport(string $message): void
{
    flash('erreur', $message);
}

// revérifie le gabarit côté serveur puis prépare le fichier
function preparerRapport(PDO $pdo, array $utilisateur, array $valeurs): array
{
    // le gabarit doit aller avec le statut de la personne
    $verification = verifierCompatibiliteGabarit(
        $pdo,
        $valeurs['gabarit'],
        (int) $utilisateur['id'],
        (string) $utilisateur['statut'],
        $valeurs['date_debut'],
        $valeurs['date_fin']
    );

    if (!$verification['autorise']) {
        return ['alerte' => $verification['message'], 'export' => null];
    }

    $activites = getActivitesConfirmees(
        $pdo,
        (int) $utilisateur['id'],
        $valeurs['date_debut'],
        $valeurs['date_fin']
    );

    // pour une période passée on prend la version du gabarit de l'époque
    $gabarit = appliquerVersionGabarit($pdo, $verification['gabarit'], $valeurs['date_fin']);

    return [
        'alerte' => null,
        'export' => genererExport($activites, [
            'personnel' => $utilisateur,
            'date_debut' => $valeurs['date_debut'],
            'date_fin' => $valeurs['date_fin'],
            'gabarit' => $gabarit,
        ], $valeurs['format']),
    ];
}

// affiche le formulaire et envoie le fichier
function afficherRapport(PDO $pdo): void
{
    $utilisateur = moi();
    $gabarits = gabaritsDisponibles($pdo, (int) $utilisateur['id'], (string) $utilisateur['statut']);
    $erreurs = [];
    $valeurs = ['date_debut' => '', 'date_fin' => '', 'gabarit' => '', 'format' => 'pdf'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $valeurs = lireFormulaireRapport();
        $erreurs = validerRapport($valeurs);

        if (!$erreurs) {
            $preparation = preparerRapport($pdo, $utilisateur, $valeurs);

            // gabarit refusé donc on revient au formulaire
            if ($preparation['alerte'] !== null) {
                enregistrerAlerteRapport($preparation['alerte']);
                rediriger('generer_rapport');
            }

            // on vide ce qui a déjà été écrit avant d'envoyer le fichier
            $export = $preparation['export'];
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            foreach (entetesTelechargement($export) as $entete) {
                header($entete);
            }
            echo $export['contenu'];
            exit;
        }
    }

    afficher('Rapport/ViewRapport', [
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
        'gabarits' => $gabarits,
    ]);
}
