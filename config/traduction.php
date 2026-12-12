<?php
// config/traduction.php
// Traduction de l'interface avec symfony/translation (domaine « message »).
// Les textes sont dans Traduction/message.fr.yaml et Traduction/message.en.yaml.
// La langue choisie est gardée en session ; le français est la langue par défaut.

require_once __DIR__ . '/../vendor/autoload.php';

use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

/** Langues proposées par le bouton de changement de langue. */
const LANGUES = ['fr' => 'Français', 'en' => 'English'];

/** Langue de la page en cours : 'fr' ou 'en'. */
function langueCourante(): string
{
    $langue = $_SESSION['langue'] ?? 'fr';
    return isset(LANGUES[$langue]) ? $langue : 'fr';
}

/** Traducteur partagé, chargé une seule fois par requête. */
function traducteur(): Translator
{
    static $traducteur = null;
    if ($traducteur === null) {
        $traducteur = new Translator(langueCourante());
        // Une clé absente en anglais s'affiche en français plutôt que sous forme de clé.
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

/**
 * Texte traduit. Exemple : t('activite.liste.titre'). Les valeurs sont données avec %nom% :
 * t('activite.supprimee', ['%titre%' => $titre]).
 */
function t(string $cle, array $parametres = []): string
{
    return traducteur()->trans($cle, $parametres, 'message', langueCourante());
}
