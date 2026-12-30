<?php
// tests/Hceres/HceresTest.php
// tests du rapport HCERES sans base
// on teste l'avertissement des campagnes et le fichier Word avec des tableaux écrits à la main

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/hceres.php';

final class HceresTest extends TestCase
{
    // pas d'avertissement si toutes les campagnes sont fermées
    // une liste vide de campagnes ouvertes donne null
    public function testPasDAvertissementQuandToutesLesCampagnesSontCloses(): void
    {
        self::assertNull(construireAvertissement([]));
    }

    // l'avertissement donne le titre de la campagne ouverte
    // ici une seule campagne donc le message est au singulier
    public function testLAvertissementDonneLeTitreDeLaCampagneOuverte(): void
    {
        // une campagne pas fermée
        $avertissement = construireAvertissement([['titre' => 'Campagne 2026']]);

        // le message donne le nombre puis le titre de la campagne
        self::assertStringContainsString('1 campagne non clôturée', $avertissement);
        self::assertStringContainsString('Campagne 2026', $avertissement);
    }

    // l'avertissement passe au pluriel
    // par exemple 2 campagnes non clôturées
    public function testLAvertissementPasseAuPlurielAvecPlusieursCampagnes(): void
    {
        // deux campagnes pas fermées
        $avertissement = construireAvertissement([['titre' => 'Campagne A'], ['titre' => 'Campagne B']]);

        // le nombre est au pluriel et les titres sont mis à la suite
        self::assertStringContainsString('2 campagnes non clôturées', $avertissement);
        self::assertStringContainsString('Campagne A, Campagne B', $avertissement);
    }

    // le fichier Word contient le titre la période et les chiffres
    // on fabrique le fichier avec des chiffres simples et on lit son contenu
    public function testLeFichierWordContientLeTitreLaPeriodeEtLesChiffres(): void
    {
        // une demande sur le premier semestre 2026 sans avertissement
        $demande = ['date_debut' => '2026-01-01', 'date_fin' => '2026-06-30', 'avertissement' => null];
        // des chiffres faits à la main comme si la base les avait calculés
        $volumes = [
            'effectifs' => [['statut' => 'Doctorant', 'nombre' => 3]],
            'activites_par_type' => [['type' => 'Article dans une revue', 'nombre' => 2]],
            'total_activites' => 5,
            'nombre_publications' => 2,
        ];

        // on écrit le fichier dans un dossier temporaire pour l'ouvrir comme un zip
        $chemin = tempnam(sys_get_temp_dir(), 'hceres');
        file_put_contents($chemin, genererDocxHceres($demande, $volumes));
        // un docx est un zip donc on l'ouvre avec ZipArchive
        $zip = new ZipArchive();
        self::assertTrue($zip->open($chemin), 'le fichier est un zip valide');
        // le texte du document est dans word/document.xml
        $document = $zip->getFromName('word/document.xml');
        $zip->close();
        // on supprime le fichier temporaire
        unlink($chemin);

        // le document existe et contient le titre la date et les chiffres
        self::assertNotFalse($document, 'le zip contient word/document.xml');
        self::assertStringContainsString('Rapport HCERES', $document);
        self::assertStringContainsString('01/01/2026', $document);
        self::assertStringContainsString('Doctorant : 3', $document);
        self::assertStringContainsString('Nombre de publications sur la période : 2', $document);
        self::assertStringContainsString('Article dans une revue : 2', $document);
    }
}
