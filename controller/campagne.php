<?php
// controller/campagne.php
require_once __DIR__ . '/../model/campagne.php';

function validerCampagne(array $v, PDO $pdo): array
{
    $erreurs = [];

    // Erreurs sur le titre
    if ($v['titre'] === '') {
        $erreurs['titre'] = t('campagne.erreur.titre_vide');
    } elseif (tropLong($v['titre'], 255)) {
        $erreurs['titre'] = t('campagne.erreur.titre_long');
    }

    // Erreurs sur la période et la nature
    if ($v['periode_reference'] === '') {
        $erreurs['periode_reference'] = t('campagne.erreur.periode_vide');
    }
    if ($v['nature'] === '') {
        $erreurs['nature'] = t('campagne.erreur.nature_vide');
    }

    // Erreurs d'oubli sur les dates
    if (!dateValide($v['date_debut'])) {
        $erreurs['date_debut'] = t('campagne.erreur.date_debut');
    }
    if (!dateValide($v['date_fin'])) {
        $erreurs['date_fin'] = t('campagne.erreur.date_fin');
    }

    // Règle US : La clôture antérieure à l'ouverture est refusée
    if (!isset($erreurs['date_debut']) && !isset($erreurs['date_fin']) && $v['date_fin'] < $v['date_debut']) {
        $erreurs['date_fin'] = t('campagne.erreur.date_ordre');
    }

    // Règle US : Chevauchement bloqué pour une même nature
    if (empty($erreurs) && verifierChevauchementCampagne($pdo, $v['nature'], $v['date_debut'], $v['date_fin'])) {
        $erreurs['nature'] = t('campagne.erreur.chevauchement', ['%nature%' => $v['nature']]);
    }

    return $erreurs;
}
function pageCampagnes(PDO $pdo): void
{
    $erreurs = [];
    $valeurs = ['titre' => '', 'description' => '', 'periode_reference' => '', 'nature' => '', 'date_debut' => '', 'date_fin' => ''];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $valeurs = [
            'titre' => post('titre'),
            'description' => post('description'),
            'periode_reference' => post('periode_reference'),
            'nature' => post('nature'),
            'date_debut' => post('date_debut'),
            'date_fin' => post('date_fin'),
        ];

        $erreurs = validerCampagne($valeurs, $pdo);

        if (!$erreurs) {
            ajouterCampagne(
                $pdo,
                $valeurs['titre'],
                $valeurs['description'],
                $valeurs['periode_reference'],
                $valeurs['nature'],
                $valeurs['date_debut'],
                $valeurs['date_fin'],
                moi()['id']
            );
            flash('succes', t('campagne.flash.creee', ['%titre%' => $valeurs['titre']]));
            rediriger('campagnes');
        } else {
            // Message global plus clair en haut de page
            flash('erreur', t('campagne.flash.echec'));
        }
    }

    afficher('campagne/index', [
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
        'campagnes' => listerCampagnes($pdo),
        'reouverturesActives' => reouverturesActives($pdo),
        'historiqueReouvertures' => historiqueReouvertures($pdo),
        'personnels' => personnelsActifs($pdo),
    ]);
}


function cloturerCampagne(PDO $pdo): void
{
    exigerPost();
    if (fermerCampagne($pdo, idDepuis(post('campagne_id')))) {
        flash('succes', t('campagne.flash.cloturee'));
    } else {
        flash('erreur', t('campagne.flash.introuvable'));
    }
    rediriger('campagnes');
}

/** US-14 : rouvre exceptionnellement une campagne gelée (tout le monde, ou une seule personne). */
function rouvrirCampagne(PDO $pdo): void
{
    exigerPost();

    $cible = post('personnel_cible_id');
    $cibleId = $cible === '' ? null : idDepuis($cible);
    if ($cible !== '' && $cibleId === 0) {
        flash('erreur', t('campagne.flash.personne_invalide'));
        rediriger('campagnes');
    }

    $erreur = rouvrirCampagneGelee($pdo, idDepuis(post('campagne_id')), $cibleId, post('motif'), moi()['id']);
    if ($erreur === null) {
        flash('succes', $cibleId === null
            ? t('campagne.flash.rouverte_tous')
            : t('campagne.flash.rouverte_personne'));
    } else {
        flash('erreur', $erreur);
    }
    rediriger('campagnes');
}

/** US-14 : referme une réouverture exceptionnelle, la période est de nouveau gelée. */
function regelerCampagne(PDO $pdo): void
{
    exigerPost();
    if (regelerReouverture($pdo, idDepuis(post('reouverture_id')), moi()['id'])) {
        flash('succes', t('campagne.flash.reglee'));
    } else {
        flash('erreur', t('campagne.flash.reouverture_introuvable'));
    }
    rediriger('campagnes');
}
