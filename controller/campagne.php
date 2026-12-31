<?php
// controller/campagne.php
// campagnes création clôture et réouverture
require_once __DIR__ . '/../model/campagne.php';

// nature de la campagne traduite seulement à l'affichage
function libelleNature(string $nature): string
{
    $cles = ['Saisie des activités' => 'saisie', 'Validation annuelle' => 'validation', 'Autre' => 'autre'];
    return isset($cles[$nature]) ? t('campagne.nature.' . $cles[$nature]) : $nature;
}

// vérifie une campagne avant de la créer
function validerCampagne(array $v, PDO $pdo): array
{
    $erreurs = [];

    if ($v['titre'] === '') {
        $erreurs['titre'] = t('campagne.erreur.titre_vide');
    } elseif (tropLong($v['titre'], 255)) {
        $erreurs['titre'] = t('campagne.erreur.titre_long');
    }

    if ($v['periode_reference'] === '') {
        $erreurs['periode_reference'] = t('campagne.erreur.periode_vide');
    }
    if ($v['nature'] === '') {
        $erreurs['nature'] = t('campagne.erreur.nature_vide');
    }

    if (!dateValide($v['date_debut'])) {
        $erreurs['date_debut'] = t('campagne.erreur.date_debut');
    }
    if (!dateValide($v['date_fin'])) {
        $erreurs['date_fin'] = t('campagne.erreur.date_fin');
    }

    // la clôture ne peut pas être avant l'ouverture
    if (!isset($erreurs['date_debut']) && !isset($erreurs['date_fin']) && $v['date_fin'] < $v['date_debut']) {
        $erreurs['date_fin'] = t('campagne.erreur.date_ordre');
    }

    // deux campagnes de même nature ne doivent pas se chevaucher
    if (empty($erreurs) && verifierChevauchementCampagne($pdo, $v['nature'], $v['date_debut'], $v['date_fin'])) {
        $erreurs['nature'] = t('campagne.erreur.chevauchement', ['%nature%' => libelleNature($v['nature'])]);
    }

    return $erreurs;
}
// liste des campagnes et création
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


// clôture une campagne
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

// rouvre une campagne gelée pour tout le monde ou une personne
function rouvrirCampagne(PDO $pdo): void
{
    exigerPost();

    // vide veut dire tout le monde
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

// referme une réouverture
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
