<?php
// config/traduction.php
// traduction avec symfony translation
// les textes sont dans les fichiers yaml du dossier Traduction

require_once __DIR__ . '/../vendor/autoload.php';

use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

// langues du bouton
const LANGUES = ['fr' => 'Français', 'en' => 'English'];

// langue de la page fr ou en
function langueCourante(): string
{
    $langue = $_SESSION['langue'] ?? 'fr';
    return isset(LANGUES[$langue]) ? $langue : 'fr';
}

// le traducteur est créé une seule fois
function traducteur(): Translator
{
    static $traducteur = null;
    if ($traducteur === null) {
        $traducteur = new Translator(langueCourante());
        // si une clé manque en anglais on prend le français
        $traducteur->setFallbackLocales(['fr']);
        $traducteur->addLoader('yaml', new YamlFileLoader());
        foreach (array_keys(LANGUES) as $langue) {
            $fichier = __DIR__ . '/../Traduction/message.' . $langue . '.yaml';
            if (is_file($fichier)) {
                $traducteur->addResource('yaml', $fichier, $langue, 'message');
            }
        }
    }
    return $traducteur;
}

// renvoie le texte traduit d'une clé
function t(string $cle, array $parametres = []): string
{
    return traducteur()->trans($cle, $parametres, 'message', langueCourante());
}
