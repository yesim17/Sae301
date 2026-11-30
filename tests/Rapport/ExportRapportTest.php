<?php
// tests/Rapport/ExportRapportTest.php
// Tâche 4 de la US : exports CSV et PDF, en-têtes et garde-fous.

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class ExportRapportTest extends RapportTestCase
{
    public function testLeCsvEstEnUtf8AvecBomEtSeparateurPointVirgule(): void
    {
        $csv = contenuCsv(getActivitesConfirmees($this->baseDeTest(), 1, '2026-01-01', '2026-06-30'));

        self::assertSame("\xEF\xBB\xBF", substr($csv, 0, 3), 'BOM UTF-8');

        $lignes = explode("\n", substr($csv, 3));
        self::assertSame('Date;Titre;Type;Nature;Statut;Description;Participation', $lignes[0] ?? null, 'en-tête');
        self::assertGreaterThanOrEqual(4, count($lignes), 'lignes manquantes dans le CSV');
    }

    public function testLeCsvNeContientQueLesActivitesConfirmeesDuPersonnel(): void
    {
        $csv = contenuCsv(getActivitesConfirmees($this->baseDeTest(), 1, '2026-01-01', '2026-06-30'));

        self::assertStringNotContainsString('Brouillon en cours', $csv, 'un brouillon figure dans le CSV');
        self::assertStringNotContainsString('Cours de Nadia', $csv, "activité d'un autre personnel dans le CSV");
        self::assertStringContainsString('Cours magistraux', $csv, 'activité confirmée absente du CSV');
        self::assertStringNotContainsString('Hors période', $csv, 'activité hors période dans le CSV');
    }

    public function testLeCsvEchappeLesSeparateursEtLesGuillemets(): void
    {
        $csv = contenuCsv([
            [
                'date_activite' => '2026-02-10',
                'titre' => 'Déjeuner; "département"',
                'type_libelle' => 'Réunion',
                'est_collective' => 0,
                'statut' => 'soumise',
                'description' => "Ligne 1\nLigne 2",
            ],
        ]);

        self::assertStringContainsString('"Déjeuner; ""département"""', $csv, 'échappement CSV incorrect : ' . $csv);
        self::assertStringContainsString("\"Ligne 1\nLigne 2\"", $csv, 'saut de ligne non échappé');
    }

    public function testLeCsvNeutraliseUneCelluleInterpreteeCommeFormule(): void
    {
        $csv = contenuCsv([[
            'date_activite' => '2026-02-10',
            'titre' => '=1+1',
            'type_libelle' => 'Test',
            'est_collective' => 0,
            'statut' => 'soumise',
            'description' => '',
        ]]);

        self::assertStringContainsString("'=1+1", $csv, 'formule non neutralisée');
    }

    public function testLePdfEstUnDocumentBinaireNonVide(): void
    {
        $pdf = contenuPdf(
            getActivitesConfirmees($this->baseDeTest(), 1, '2026-01-01', '2026-06-30'),
            $this->contexteDeTest()
        );

        self::assertSame('%PDF-', substr($pdf, 0, 5), 'signature PDF');
        self::assertGreaterThan(1000, strlen($pdf), 'PDF trop petit : ' . strlen($pdf) . ' octets');
        self::assertStringContainsString('%%EOF', $pdf, 'PDF non terminé');
    }

    public function testLesEntetesDeTelechargementSontCeuxDuFormatDemande(): void
    {
        $csv = genererExport([], $this->contexteDeTest(), 'csv');

        self::assertSame('text/csv; charset=UTF-8', $csv['type_mime'], 'type MIME CSV');
        self::assertSame('rapport_activites_2026-01-01_2026-06-30.csv', $csv['nom_fichier'], 'nom du fichier CSV');

        $entetes = entetesTelechargement($csv);
        self::assertContains(
            'Content-Disposition: attachment; filename="rapport_activites_2026-01-01_2026-06-30.csv"',
            $entetes,
            'en-tête de téléchargement CSV'
        );
        self::assertContains('Content-Length: ' . strlen($csv['contenu']), $entetes, 'taille annoncée');
    }

    public function testRefuseUnFormatDExportInconnu(): void
    {
        $this->expectException(InvalidArgumentException::class);

        genererExport([], $this->contexteDeTest(), 'docx');
    }
}
