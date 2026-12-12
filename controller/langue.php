<?php
// controller/langue.php
// Changement de langue de l'interface (bouton Français / English).

/** Enregistre la langue choisie, puis revient sur la page d'où vient le clic. */
function changerLangue(PDO $pdo): void
{
    exigerPost();

    $langue = post('langue');
    $_SESSION['langue'] = isset(LANGUES[$langue]) ? $langue : 'fr';

    // Retour sur la page d'origine. Seule une chaîne de requête interne « page=... » est acceptée.
    $retour = post('retour');
    if (!preg_match('/^page=[a-z0-9_-]+(&[A-Za-z0-9_%\[\]=&.\-]*)?$/', $retour)) {
        $retour = '';
    }
    parse_str($retour, $parametres);
    $pageDemandee = is_string($parametres['page'] ?? null) ? $parametres['page'] : '';
    if ($pageDemandee === '' || !peutAcceder($pageDemandee)) {
        rediriger(moi() !== null ? 'activites' : 'connexion');
    }

    header('Location: index.php?' . $retour);
    exit;
}
