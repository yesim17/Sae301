<?php
// tests/Rapport/StatutGabaritsTest.php
// Tâche 2 de la US : statut du personnel et filtrage dynamique des gabarits.

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class StatutGabaritsTest extends RapportTestCase
{
    public function testNormaliseLesVariantesDeGenreDUnStatut(): void
    {
        $reference = normaliserStatut('Maître de conférences');
        self::assertSame($reference, normaliserStatut('Maîtresse de conférences'), 'maître / maîtresse');
        self::assertSame($reference, normaliserStatut('MAÎTRESSE DE CONFÉRENCES'), 'casse et accents');
        self::assertSame('enseignant chercheur', normaliserStatut('Enseignante-chercheuse'), 'enseignante-chercheuse');
        self::assertSame('enseignant chercheur', normaliserStatut('Enseignant·e·s-chercheur·e·s'), 'écriture inclusive');
        self::assertSame('doctorant', normaliserStatut('Doctorante'), 'doctorante');
        self::assertSame('ingenieur systeme', normaliserStatut('Ingénieure système'), 'ingénieure système');
        self::assertSame('administrateur applicatif', normaliserStatut('Administratrice applicative'), 'administratrice applicative');
        self::assertSame('etudiant dev', normaliserStatut('Étudiant/Dev'), 'étudiant/dev');
    }

    public function testChargeDynamiquementLesGabaritsDuStatutCourant(): void
    {
        $gabarits = gabaritsDisponibles($this->baseDeTest(), 1, 'Maître de conférences');

        self::assertSame(
            ['ENS_COURS_MCF', 'ENS_COURS_MCF_F'],
            array_column($gabarits, 'code'),
            'gabarits de Jean (les deux variantes de genre du même statut)'
        );
        foreach ($gabarits as $gabarit) {
            self::assertFalse($gabarit['retroactif'], 'un gabarit courant est marqué rétroactif');
        }
    }

    public function testNeProposePasUnGabaritDUnStatutJamaisDetenu(): void
    {
        $codes = array_column(gabaritsDisponibles($this->baseDeTest(), 3, 'Enseignant-chercheur'), 'code');

        self::assertSame(['ENS_RECH_PUBLI'], $codes, 'gabarits de Thomas');
        self::assertNotContains('RECH_DOCTORAT', $codes, 'gabarit de doctorant proposé à un enseignant-chercheur');
    }

    public function testAccepteUnGabaritSaisiAvecUneAutreVarianteDeGenre(): void
    {
        $pdo = $this->baseDeTest();
        $pdo->exec("INSERT INTO gabarit (code, libelle, statut_requis) VALUES ('ENS_CHEUSE', 'Recherche', 'Enseignante-chercheuse')");

        $codes = array_column(gabaritsDisponibles($pdo, 3, 'Enseignant-chercheur'), 'code');

        self::assertContains('ENS_CHEUSE', $codes, 'variante féminine non reconnue');
    }

    public function testMarqueRetroactifLeGabaritDUnStatutAnterieur(): void
    {
        $pdo = $this->baseDeTest();
        // Jean était doctorant jusqu'au 31/12/2025, puis maître de conférences.
        $pdo->exec("UPDATE personnel_statut_historique SET date_fin = '2025-12-31' WHERE personnel_id = 1");
        $pdo->exec("INSERT INTO personnel_statut_historique (personnel_id, statut, date_debut, date_fin) VALUES (1, 'Doctorant', '2024-09-01', '2025-12-31')");

        $gabarits = gabaritsDisponibles($pdo, 1, 'Maître de conférences');
        $retroactifs = array_column(array_filter($gabarits, fn (array $g): bool => $g['retroactif']), 'code');

        self::assertSame(['RECH_DOCTORAT'], array_values($retroactifs), 'gabarits rétroactifs');
    }
}
