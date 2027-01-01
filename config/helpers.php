<?php
// config/helpers.php
// petites fonctions utilisées partout

// pour la fonction t des traductions
require_once __DIR__ . '/traduction.php';

// affichage et pages

// protège un texte contre les failles XSS
function e($texte): string
{
    return htmlspecialchars((string) ($texte ?? ''), ENT_QUOTES, 'UTF-8');
}

// construit l'adresse d'une page
function lien(string $page, array $params = []): string
{
    return 'index.php?' . http_build_query(['page' => $page] + $params);
}

// redirige vers une autre page
function rediriger(string $page, array $params = []): void
{
    header('Location: ' . lien($page, $params));
    exit;
}

// affiche une vue avec l'entête et le pied de page
function afficher(string $vue, array $variablesDeLaVue = []): void
{
    extract($variablesDeLaVue, EXTR_SKIP);
    require __DIR__ . '/../views/layout/entete.php';
    require __DIR__ . '/../views/' . $vue . '.php';
    require __DIR__ . '/../views/layout/pied.php';
}

// affiche la page d'erreur et arrête tout
function erreur(int $code, string $message): void
{
    http_response_code($code);
    afficher('erreur', ['code' => $code, 'message' => $message]);
    exit;
}

// message affiché une seule fois sur la page d'après
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

// récupère les messages et les efface
function lireFlashs(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

// date au format français
function dateFr(?string $date): string
{
    return $date ? date('d/m/Y', strtotime($date)) : '';
}

// date et heure dans la langue choisie
function dateHeureFr(?string $date): string
{
    if (!$date) {
        return '';
    }
    return t('commun.date_heure', [
        '%date%' => date('d/m/Y', strtotime($date)),
        '%heure%' => date('H:i', strtotime($date)),
    ]);
}

// prénom puis nom d'usage ou nom
function nomComplet(array $p): string
{
    return trim($p['prenom'] . ' ' . (($p['nom_usage'] ?? '') ?: $p['nom']));
}

// nom avec l'identifiant pour les homonymes
function libellePersonnel(array $p): string
{
    $identifiant = $p['identifiant_scientifique'] ?? '';
    return nomComplet($p) . ($identifiant !== '' ? ' (' . $identifiant . ')' : '');
}

// lecture des formulaires

// lit un champ de formulaire
function post(string $nom): string
{
    $valeur = $_POST[$nom] ?? '';
    return is_string($valeur) ? trim($valeur) : '';
}

// pareil pour un paramètre de l'adresse
function get(string $nom): string
{
    $valeur = $_GET[$nom] ?? '';
    return is_string($valeur) ? trim($valeur) : '';
}

// transforme un id reçu en entier sinon 0
function idDepuis(string $valeur): int
{
    return (ctype_digit($valeur) && strlen($valeur) <= 9) ? (int) $valeur : 0;
}

// vérifie qu'une date existe vraiment
function dateValide(string $date): bool
{
    $objet = DateTime::createFromFormat('Y-m-d', $date);
    return $objet !== false && $objet->format('Y-m-d') === $date;
}

// pareil avec l'heure
function dateHeureValide(string $date): bool
{
    $objet = DateTime::createFromFormat('Y-m-d\TH:i', $date);
    return $objet !== false && $objet->format('Y-m-d\TH:i') === $date;
}

// vrai si le texte est trop long
function tropLong(string $texte, int $maximum): bool
{
    return mb_strlen($texte, 'UTF-8') > $maximum;
}

// la page doit venir d'un formulaire en POST
function exigerPost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        erreur(405, t('commun.action_depuis_formulaire'));
    }
}

// protection CSRF
// chaque formulaire envoie un jeton secret que les autres sites ne connaissent pas

// jeton de la session créé la première fois
function jetonCsrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

// champ caché à mettre dans les formulaires
function champCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(jetonCsrf()) . '">';
}

// vérifie le jeton reçu
function csrfValide(): bool
{
    $jeton = $_POST['csrf'] ?? '';
    return is_string($jeton) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $jeton);
}

// personne connectée et droits

// la personne connectée ou null
function moi(): ?array
{
    return $GLOBALS['moi'] ?? null;
}

// vrai si la personne a cette permission
function peut(string $permission): bool
{
    $utilisateur = moi();
    return $utilisateur !== null && in_array($permission, $utilisateur['permissions'], true);
}

// vrai si elle a le rôle elle-même sans délégation
function estTitulaire(string $codeRole): bool
{
    $utilisateur = moi();
    return $utilisateur !== null && in_array($codeRole, $utilisateur['roles_titulaires'], true);
}

// vérifie le droit demandé par une page dans routes.php
function droitAccorde(string $droit): bool
{
    if ($droit === 'public') {
        return true;
    }
    // il faut être connecté
    if (moi() === null) {
        return false;
    }
    if ($droit === 'connecte') {
        return true;
    }
    // il faut avoir le rôle soi-même
    if (strpos($droit, 'titulaire:') === 0) {
        return estTitulaire(substr($droit, strlen('titulaire:')));
    }
    // sinon c'est une permission
    return peut($droit);
}

// sert à cacher les liens qu'on ne peut pas ouvrir
function peutAcceder(string $page): bool
{
    $route = $GLOBALS['routes'][$page] ?? null;
    return $route !== null && droitAccorde($route[2]);
}
