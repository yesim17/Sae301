<?php
// tests/Rapport/GenerationActivitesTest.php
// Tâche 1 de la US : service de génération (activités confirmées sur une période, brouillons exclus).

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class GenerationActivitesTest extends RapportTestCase
{
    public function testExclutLesBrouillonsDuRapportDefinitif(): void
    {
        $activites = getActivitesConfirmees($this->baseDeTest(), 1, '2026-01-01', '2026-06-30');

        self::assertSame([1, 2, 6], array_column($activites, 'id'), 'activités retenues');
        foreach ($activites as $activite) {
            self::assertNotSame(STATUT_ACTIVITE_BROUILLON, $activite['statut'], 'un brouillon figure dans le rapport');
        }
    }

    public function testNeRetientQueLesActivitesDuPersonnelDemande(): void
    {
        $activites = getActivitesConfirmees($this->baseDeTest(), 2, '2026-01-01', '2026-06-30');

        self::assertSame([4], array_column($activites, 'id'), 'activités de Nadia');
    }

    public function testAppliqueLesBornesDePeriodeIncluses(): void
    {
        $activites = getActivitesConfirmees($this->baseDeTest(), 1, '2026-02-10', '2026-03-05');

        self::assertSame([1, 2], array_column($activites, 'id'), 'bornes incluses');
    }

    public function testJointLeLibelleDuTypeActivite(): void
    {
        $activites = getActivitesConfirmees($this->baseDeTest(), 1, '2026-02-10', '2026-02-10');

        self::assertSame('Enseignement', $activites[0]['type_libelle'] ?? null, 'libellé du type');
    }

    public function testRefuseUnePeriodeInversee(): void
    {
        $this->expectException(InvalidArgumentException::class);

        getActivitesConfirmees($this->baseDeTest(), 1, '2026-06-30', '2026-01-01');
    }

    public function testRefuseUneDateMalFormee(): void
    {
        $this->expectException(InvalidArgumentException::class);

        getActivitesConfirmees($this->baseDeTest(), 1, '01/01/2026', '2026-06-30');
    }
}
