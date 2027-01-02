<?php
// controller/auth.php
// connexion et déconnexion
// on ne garde jamais le mot de passe seulement son hachage

require_once __DIR__ . '/../model/personnel.php';

// faux hachage pour que la réponse prenne le même temps si le compte n'existe pas
const HASH_FACTICE = '$2y$12$4MzdeKPXTs18SJ5WkfW6Cu7SpgDA7w1VqkuiJDxLMRoo2qgk6Wvya';

// vérifie l'identifiant et le mot de passe
function authentifierLocalement(PDO $pdo, string $identifiant, string $motDePasse): array
{
    $refus = ['id' => null, 'erreur' => t('auth.identifiants_incorrects')];
    // bcrypt s'arrête au caractère nul donc on le refuse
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
    // on dit que le compte est désactivé seulement si le mot de passe est bon
    if (!$compte['est_actif']) {
        return ['id' => null, 'erreur' => t('auth.compte_desactive')];
    }

    // on refait les vieux hachages avec l'algo actuel
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        remplacerHashMotDePasse($pdo, (int) $compte['id'], password_hash($motDePasse, PASSWORD_DEFAULT));
    }
    return ['id' => (int) $compte['id'], 'erreur' => null];
}

// page de connexion
function pageConnexion(PDO $pdo): void
{
    // déjà connecté donc on va sur ses activités
    if (moi() !== null) {
        rediriger('activites');
    }

    $erreur = '';
    $identifiant = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $identifiant = post('identifiant');
        // pas de trim sur le mot de passe
        $motDePasse = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        if ($identifiant === '' || $motDePasse === '') {
            $erreur = t('auth.champs_requis');
        } else {
            $resultat = authentifierLocalement($pdo, $identifiant, $motDePasse);
            if ($resultat['id'] !== null) {
                // nouvelle session et nouveau jeton après la connexion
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

// déconnexion
function deconnexion(PDO $pdo): void
{
    exigerPost();
    unset($_SESSION['personnel_id'], $_SESSION['csrf']);
    session_regenerate_id(true);
    rediriger('connexion');
}
