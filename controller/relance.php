<?php
// controller/relance.php
// US-22 : relances d'inactivité, rappels d'échéance et d'appels à projets, réglages des durées.
// Permission RELANCE_SEND, vérifiée dans index.php. Les envois eux-mêmes sont dans model/relance.php :
// le script automatique (scripts/relances_automatiques.php) utilise les mêmes fonctions.
//
require_once __DIR__ . '/../model/relance.php';

const TYPES_RELANCE_LIBELLES = [
    'INACTIVITE' => "Relance d'inactivité",
    'RAPPEL_ECHEANCE' => "Rappel d'échéance",
    'RAPPEL_APPEL_PROJETS' => "Rappel d'appel à projets",
];

function pageRelances(PDO $pdo): void
{
    $reglages = reglagesRelance($pdo);
    afficher('relance/index', [
        'reglages' => $reglages,
        'inactifs' => personnelsInactifsARelancer($pdo, $reglages),
        'echeances' => rappelsEcheanceARelancer($pdo, $reglages),
        'rappelsAppels' => rappelsAppelsProjetsARelancer($pdo, $reglages),
        'appels' => appelsProjetsEnCours($pdo),
        'personnels' => personnelsActifsPourAppel($pdo),
        'historique' => dernieresRelances($pdo),
    ]);
}

function envoyerRelances(PDO $pdo): void
{
    exigerPost();
    $type = post('type');
    $moiId = (int) moi()['id'];

    if ($type === 'inactivite') {
        $envoyees = envoyerRelancesInactivite($pdo, $moiId);
    } elseif ($type === 'echeance') {
        $envoyees = envoyerRappelsEcheance($pdo, $moiId);
    } elseif ($type === 'appels') {
        $envoyees = envoyerRappelsAppelsProjets($pdo, $moiId);
    } else {
        erreur(400, t('relance.erreur_type'));
    }

    if ($envoyees > 0) {
        flash('succes', t($envoyees > 1 ? 'relance.envoyees_pluriel' : 'relance.envoyee_unique', ['%nombre%' => $envoyees]));
    } else {
        flash('erreur', t('relance.aucune_envoyee'));
    }
    rediriger('relances');
}

function enregistrerReglagesRelances(PDO $pdo): void
{
    exigerPost();
    [$valeurs, $erreurs] = validerReglagesRelance($_POST);
    if ($erreurs) {
        foreach ($erreurs as $erreur) {
            flash('erreur', $erreur);
        }
        rediriger('relances');
    }
    enregistrerReglagesRelance($pdo, $valeurs);
    flash('succes', t('relance.reglages_enregistres'));
    rediriger('relances');
}

function ajouterAppelProjets(PDO $pdo): void
{
    exigerPost();
    $titre = post('titre');
    $dateRetour = post('date_retour');
    $destinataires = [];
    foreach (is_array($_POST['destinataires'] ?? null) ? $_POST['destinataires'] : [] as $valeur) {
        $id = is_string($valeur) ? idDepuis($valeur) : 0;
        if ($id > 0) {
            $destinataires[] = $id;
        }
    }

    $erreurs = validerAppelProjets($titre, $dateRetour, $destinataires);
    if ($erreurs) {
        foreach ($erreurs as $erreur) {
            flash('erreur', $erreur);
        }
        rediriger('relances');
    }
    creerAppelProjets($pdo, $titre, $dateRetour, $destinataires, (int) moi()['id']);
    flash('succes', t('relance.appel_ajoute'));
    rediriger('relances');
}

function retirerAppelProjetsPage(PDO $pdo): void
{
    exigerPost();
    $id = idDepuis(post('id'));
    if ($id > 0 && retirerAppelProjets($pdo, $id)) {
        flash('succes', t('relance.appel_retire'));
    } else {
        flash('erreur', t('relance.appel_inconnu'));
    }
    rediriger('relances');
}
