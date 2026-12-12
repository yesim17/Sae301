<?php
// controller/alerte.php
// Alertes de participation : confirmer ou refuser.

function pageAlertes(PDO $pdo): void
{
    afficher('alerte/liste', ['alertes' => alertesDe($pdo, moi()['id'])]);
}

function repondreAlerte(PDO $pdo): void
{
    exigerPost();

    $reponses = ['confirmer' => 'CONFIRME', 'refuser' => 'REFUSE'];
    $reponse = post('reponse');
    if (!isset($reponses[$reponse])) {
        erreur(400, t('alerte.erreur_reponse'));
    }

    // La requête ne modifie que les participations de la personne connectée, et encore en attente.
    if (repondreParticipation($pdo, idDepuis(post('participation_id')), moi()['id'], $reponses[$reponse])) {
        flash('succes', $reponse === 'confirmer'
            ? t('alerte.participation_confirmee')
            : t('alerte.participation_refusee'));
    } else {
        flash('erreur', t('alerte.participation_close'));
    }
    rediriger('alertes');
}
