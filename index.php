<?php
// index.php
// Point d'entrée unique : toutes les pages passent par ici (index.php?page=...).
// La connexion, les droits et le jeton CSRF sont vérifiés ici, avant d'appeler le contrôleur.

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();


require_once __DIR__ . '/config/connexion.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/model/droits.php';
require_once __DIR__ . '/model/participation.php';
require_once __DIR__ . '/model/personnel.php';
require_once __DIR__ . '/model/journal.php';
require_once __DIR__ . '/model/gel.php';

// Même fuseau pour PHP et PostgreSQL : les dates de délégation sont saisies en heure française.
date_default_timezone_set('Europe/Paris');
$pdo->exec("SET TIME ZONE 'Europe/Paris'");

$routes = require __DIR__ . '/config/routes.php';
$moi = null;
$nbAlertes = 0;
$page = '';

try {
    // Tant que la personne connectée n'est pas chargée, les actions sont tracées comme automatiques.
    definirAuteurJournal($pdo, null);
    // Les entrées du journal plus anciennes que la durée de conservation sont supprimées.
    purgerJournal($pdo);

    // Les délégations arrivées à échéance sont révoquées à chaque requête.
    revoquerDelegationsEchues($pdo);

    // Les droits sont rechargés à chaque requête : une révocation s'applique immédiatement.
    if (isset($_SESSION['personnel_id'])) {
        $moi = chargerUtilisateur($pdo, (int) $_SESSION['personnel_id']);
        if ($moi === null) {
            unset($_SESSION['personnel_id']);
            flash('erreur', 'Votre profil a été désactivé : vous avez été déconnecté.');
        } else {
            $nbAlertes = compterAlertesNonLues($pdo, $moi['id']);
            // À partir d'ici, toute création, modification ou suppression est attribuée à cette personne.
            definirAuteurJournal($pdo, (int) $moi['id']);
        }
    }

    $page = get('page') ?: ($moi ? 'activites' : 'connexion');

    if (!isset($routes[$page])) {
        erreur(404, "Cette page n'existe pas.");
    }
    [$controleur, $action, $droit] = $routes[$page];

    if (!droitAccorde($droit)) {
        if ($moi === null) {
            rediriger('connexion');
        }
        erreur(403, messageRefus($pdo, $droit));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrfValide()) {
        erreur(403, 'Le formulaire a expiré. Rechargez la page puis réessayez.');
    }

    require_once __DIR__ . '/controller/' . $controleur . '.php';
    $action($pdo);
} catch (PDOException $e) {
    // US-14 : écriture refusée par un déclencheur de gel (période d'une campagne clôturée).
    if ($e->getCode() === 'GEL01') {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        erreur(423, messageGelDepuisException($e));
    }
    echo "<h1>Erreur SQL Critique :</h1>";
    echo "<p>" . $e->getMessage() . "</p>";
    exit();
}
