<?php
// controller/alerte.php
// mes alertes et les réponses aux participations

function pageAlertes(PDO $pdo): void
{
    afficher('alerte/liste', ['alertes' => alertesDe($pdo, moi()['id'])]);
}

// réponse à une proposition de participation
function repondreAlerte(PDO $pdo): void
{
    exigerPost();

    $reponses = ['confirmer' => 'CONFIRME', 'refuser' => 'REFUSE'];
    $reponse = post('reponse');
    if (!isset($reponses[$reponse])) {
        erreur(400, t('alerte.erreur_reponse'));
    }

    // si rien n'a changé c'était déjà traité
    if (repondreParticipation($pdo, idDepuis(post('participation_id')), moi()['id'], $reponses[$reponse])) {
        flash('succes', $reponse === 'confirmer'
            ? t('alerte.participation_confirmee')
            : t('alerte.participation_refusee'));
    } else {
        flash('erreur', t('alerte.participation_close'));
    }
    rediriger('alertes');
}
