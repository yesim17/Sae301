<?php
// controller/auth.php
// Connexion et déconnexion par identifiant et mot de passe. Seul le hachage du mot de passe est stocké.

require_once __DIR__ . '/../model/personnel.php';

/**
 * Hachage d'un texte aléatoire, vérifié quand l'identifiant n'existe pas : le temps de réponse
 * est le même, et ne révèle donc pas quels identifiants existent.
 */
const HASH_FACTICE = '$2y$12$4MzdeKPXTs18SJ5WkfW6Cu7SpgDA7w1VqkuiJDxLMRoo2qgk6Wvya';

/**
 * Vérifie un identifiant et un mot de passe. Renvoie ['id' => ?int, 'erreur' => ?string].
 * Le mot de passe n'est jamais comparé en clair : il est vérifié contre son hachage (password_verify).
 */
function authentifierLocalement(PDO $pdo, string $identifiant, string $motDePasse): array
{
    $refus = ['id' => null, 'erreur' => 'Identifiant ou mot de passe incorrect.'];
    // bcrypt s'arrête au caractère nul : « 1234\0abc » serait accepté comme « 1234 ».
    if (strpos($motDePasse, "\0") !== false) {
        return $refus;
    }

    $compte = compteParIdentifiant($pdo, $identifiant);
    $hash = $compte['password_hash'] ?? null;
    $hash = is_string($hash) && $hash !== '' ? $hash : null;

    $correct = password_verify($motDePasse, $hash ?? HASH_FACTICE) && $hash !== null;
    if (!$correct) {
        return $refus;
    }
    // Un compte désactivé n'est signalé qu'après un mot de passe correct.
    if (!$compte['est_actif']) {
        return ['id' => null, 'erreur' => 'Ce compte a été désactivé.'];
    }

    // Les hachages créés par la migration SQL ($2a$) sont remplacés par l'algorithme actuel de PHP.
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        remplacerHashMotDePasse($pdo, (int) $compte['id'], password_hash($motDePasse, PASSWORD_DEFAULT));
    }
    return ['id' => (int) $compte['id'], 'erreur' => null];
}

function pageConnexion(PDO $pdo): void
{
    if (moi() !== null) {
        rediriger('activites');
    }

    $erreur = '';
    $identifiant = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $identifiant = post('identifiant');
        // Le mot de passe n'est pas nettoyé (trim) : les espaces en font partie.
        $motDePasse = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        if ($identifiant === '' || $motDePasse === '') {
            $erreur = 'Veuillez renseigner votre identifiant et votre mot de passe.';
        } else {
            $resultat = authentifierLocalement($pdo, $identifiant, $motDePasse);
            if ($resultat['id'] !== null) {
                // Nouvel identifiant de session et nouveau jeton CSRF : protège contre la fixation de session.
                session_regenerate_id(true);
                unset($_SESSION['csrf']);
                $_SESSION['personnel_id'] = $resultat['id'];
                rediriger('activites');
            }
            $erreur = $resultat['erreur'];
        }
    }

    afficher('auth/connexion', [
        'erreur' => $erreur,
        'identifiant' => $identifiant,
    ]);
}

function deconnexion(PDO $pdo): void
{
    exigerPost();
    unset($_SESSION['personnel_id'], $_SESSION['csrf']);
    session_regenerate_id(true);
    rediriger('connexion');
}
