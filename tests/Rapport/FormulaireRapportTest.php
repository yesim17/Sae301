<?php
// tests/Rapport/FormulaireRapportTest.php
// Tâche 5 de la US : formulaire, validation du contrôleur et déclenchement de l'export.

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class FormulaireRapportTest extends RapportTestCase
{
    public function testValideLesChampsObligatoiresDuFormulaire(): void
    {
        $erreurs = validerRapport(['date_debut' => '', 'date_fin' => '', 'gabarit' => '', 'format' => 'docx']);

        self::assertArrayHasKey('date_debut', $erreurs, 'date de début non contrôlée');
        self::assertArrayHasKey('date_fin', $erreurs, 'date de fin non contrôlée');
        self::assertArrayHasKey('gabarit', $erreurs, 'gabarit non contrôlé');
        self::assertArrayHasKey('format', $erreurs, 'format non contrôlé');
    }

    public function testRefuseUnePeriodeInverseeDansLeFormulaire(): void
    {
        $erreurs = validerRapport([
            'date_debut' => '2026-06-30',
            'date_fin' => '2026-01-01',
            'gabarit' => 'ENS_COURS_MCF',
            'format' => 'pdf',
        ]);

        self::assertArrayHasKey('date_fin', $erreurs, 'période inversée acceptée');
    }

    public function testAccepteUnFormulaireCompletEtValide(): void
    {
        self::assertSame([], validerRapport($this->formulaireValide()), 'erreurs signalées');
    }

    public function testBloqueLaGenerationEtNeProduitAucunFichierPourUnGabaritEtranger(): void
    {
        $valeurs = $this->formulaireValide();
        $valeurs['gabarit'] = 'RECH_DOCTORAT';

        $resultat = preparerRapport($this->baseDeTest(), $this->utilisateurDeTest(), $valeurs);

        self::assertNotNull($resultat['alerte'], 'aucune alerte pour un gabarit incompatible');
        self::assertNull($resultat['export'], 'un fichier a été généré malgré le blocage');
    }

    public function testPoseLeMessageDeBlocageEnSession(): void
    {
        enregistrerAlerteRapport("Signal d'alerte : ce gabarit est inapplicable à votre statut.");

        self::assertSame('erreur', $_SESSION['flash'][0]['type'] ?? null, 'type de message');
        self::assertSame(
            "Signal d'alerte : ce gabarit est inapplicable à votre statut.",
            $_SESSION['flash'][0]['message'] ?? null,
            'message de session'
        );
    }

    public function testGenereLeFichierDemandePourUnGabaritCompatible(): void
    {
        $resultat = preparerRapport($this->baseDeTest(), $this->utilisateurDeTest(), $this->formulaireValide());

        self::assertNull($resultat['alerte'], 'alerte inattendue');
        self::assertSame('text/csv; charset=UTF-8', $resultat['export']['type_mime'] ?? null, 'type MIME');
        self::assertStringStartsWith("\xEF\xBB\xBF", $resultat['export']['contenu'] ?? '', 'BOM absent');
    }

    public function testNExporteQueLesActivitesDuPersonnelConnecte(): void
    {
        $resultat = preparerRapport($this->baseDeTest(), $this->utilisateurDeTest(), $this->formulaireValide());
        $contenu = $resultat['export']['contenu'];

        self::assertStringNotContainsString('Cours de Nadia', $contenu, "activité d'un autre personnel exportée");
        self::assertStringNotContainsString('Brouillon en cours', $contenu, 'brouillon exporté');
        self::assertStringContainsString('Cours magistraux', $contenu, 'activité du personnel absenté');
    }

    public function testGenereUnPdfQuandCeFormatEstDemande(): void
    {
        $valeurs = $this->formulaireValide();
        $valeurs['format'] = 'pdf';

        $resultat = preparerRapport($this->baseDeTest(), $this->utilisateurDeTest(), $valeurs);

        self::assertSame('application/pdf', $resultat['export']['type_mime'] ?? null, 'type MIME');
        self::assertSame('%PDF-', substr($resultat['export']['contenu'] ?? '', 0, 5), 'signature PDF');
    }
}
