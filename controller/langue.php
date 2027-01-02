<?php
// controller/langue.php
// change la langue du site

function changerLangue(PDO $pdo): void
{
    exigerPost();

    // langue inconnue donc français
    $langue = post('langue');
    $_SESSION['langue'] = isset(LANGUES[$langue]) ? $langue : 'fr';

    // on revient seulement vers une page du site
    $retour = post('retour');
    if (!preg_match('/^page=[a-z0-9_-]+(&[A-Za-z0-9_%\[\]=&.\-]*)?$/', $retour)) {
        $retour = '';
    }
    // sinon on va sur ses activités
    parse_str($retour, $parametres);
    $pageDemandee = is_string($parametres['page'] ?? null) ? $parametres['page'] : '';
    if ($pageDemandee === '' || !peutAcceder($pageDemandee)) {
        rediriger(moi() !== null ? 'activites' : 'connexion');
    }

    header('Location: index.php?' . $retour);
    exit;
}
