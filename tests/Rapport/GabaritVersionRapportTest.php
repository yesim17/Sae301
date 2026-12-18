<?php
// tests/Rapport/GabaritVersionRapportTest.php
// US-23 : le rapport utilise la version du gabarit qui était active à la fin de la période (bilan rétroactif),
// et la mise en page d'origine quand aucune version n'a été chargée.

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';
require_once __DIR__ . '/../../model/gabarit.php';

final class GabaritVersionRapportTest extends RapportTestCase
{
    /** Base du rapport avec deux versions du gabarit ENS_COURS_MCF (id 1) : v1 le 01/03/2026, v2 le 01/09/2026. */
    private function baseAvecVersions(): PDO
    {
        $pdo = $this->baseDeTest();
        $contenu = fn (string $titre): string => json_encode([
            'titre' => $titre,
            'objet' => 'Objet du document.',
            'rubriques' => [['libelle' => 'Cours', 'types' => ['ENS']], ['libelle' => 'Recherche', 'types' => ['RECH']]],
        ], JSON_UNESCAPED_UNICODE);

        $v1 = chargerVersionGabarit($pdo, 1, 'v1.json', $contenu('Titre version 1'))['version_id'];
        self::assertSame([], activerVersionGabarit($pdo, (int) $v1, '2026-03-01 10:00:00'));
        $v2 = chargerVersionGabarit($pdo, 1, 'v2.json', $contenu('Titre version 2'))['version_id'];
        self::assertSame([], activerVersionGabarit($pdo, (int) $v2, '2026-09-01 10:00:00'));
        return $pdo;
    }

    private function valeurs(string $debut, string $fin): array
    {
        return ['date_debut' => $debut, 'date_fin' => $fin, 'gabarit' => 'ENS_COURS_MCF', 'format' => 'csv'];
    }

    public function testUnBilanSurUnePeriodePasseeUtiliseLAncienneVersion(): void
    {
        $pdo = $this->baseAvecVersions();

        $export = preparerRapport($pdo, $this->utilisateurDeTest(), $this->valeurs('2026-01-01', '2026-06-30'))['export'];

        self::assertNotNull($export);
        self::assertSame('ens_cours_mcf_v1_2026-01-01_2026-06-30.csv', $export['nom_fichier']);
    }

    public function testUnBilanRecentUtiliseLaVersionActive(): void
    {
        $pdo = $this->baseAvecVersions();

        $export = preparerRapport($pdo, $this->utilisateurDeTest(), $this->valeurs('2026-07-01', '2026-12-31'))['export'];

        self::assertSame('ens_cours_mcf_v2_2026-07-01_2026-12-31.csv', $export['nom_fichier']);
    }

    public function testSansVersionLeNomDeFichierEstCeluiDuRapportSimple(): void
    {
        $pdo = $this->baseDeTest();

        $export = preparerRapport($pdo, $this->utilisateurDeTest(), $this->valeurs('2026-01-01', '2026-06-30'))['export'];

        self::assertSame('rapport_activites_2026-01-01_2026-06-30.csv', $export['nom_fichier']);
    }

    public function testLePdfUtiliseLeTitreEtLesRubriquesDeLaVersion(): void
    {
        $pdo = $this->baseAvecVersions();
        $gabarit = appliquerVersionGabarit($pdo, gabaritParCode($pdo, 'ENS_COURS_MCF'), '2026-06-30');
        $activites = getActivitesConfirmees($pdo, 1, '2026-01-01', '2026-06-30');

        ob_start();
        $contexte = ['personnel' => $this->contexteDeTest()['personnel'], 'date_debut' => '2026-01-01', 'date_fin' => '2026-06-30', 'gabarit' => $gabarit];
        require __DIR__ . '/../../views/Rapport/pdf.php';
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Titre version 1', $html);
        self::assertStringContainsString('Objet du document.', $html);
        self::assertStringNotContainsString('Titre version 2', $html);
        self::assertStringContainsString('Cours magistraux', $html, 'les activités du rapport doivent apparaître');
    }
}
