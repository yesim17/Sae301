<?php
// tests/Relance/RelanceTest.php
// US-22 : règles de calcul des relances, sans base de données :
// - les durées saisies dans les réglages sont validées (entiers entre 1 et 365 jours) ;
// - l'envoi automatique ne part que si la périodicité est écoulée ;
// - la saisie d'un appel à projets est vérifiée (titre, date de retour, destinataires).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/relance.php';

final class RelanceTest extends TestCase
{
    private function reglages(array $changements = []): array
    {
        return array_merge(REGLAGES_RELANCE_PAR_DEFAUT, $changements);
    }

    public function testDesDureesCorrectesSontAcceptees(): void
    {
        [$valeurs, $erreurs] = validerReglagesRelance([
            'seuil_inactivite_jours' => '45', 'fenetre_rappel_jours' => '10',
            'delai_entre_relances_jours' => '14', 'periodicite_envoi_jours' => '3', 'envoi_automatique' => '1',
        ]);

        self::assertSame([], $erreurs);
        self::assertSame(45, $valeurs['seuil_inactivite_jours']);
        self::assertSame(3, $valeurs['periodicite_envoi_jours']);
        self::assertTrue($valeurs['envoi_automatique']);
    }

    public function testLaCaseEnvoiAutomatiqueNonCocheeDesactiveLEnvoi(): void
    {
        [$valeurs] = validerReglagesRelance([
            'seuil_inactivite_jours' => '30', 'fenetre_rappel_jours' => '7',
            'delai_entre_relances_jours' => '7', 'periodicite_envoi_jours' => '7',
        ]);

        self::assertFalse($valeurs['envoi_automatique']);
    }

    public function testUneDureeInvalideEstRefusee(): void
    {
        foreach (['0', '-3', '366', 'abc', '', '1.5', '99999'] as $saisie) {
            [, $erreurs] = validerReglagesRelance([
                'seuil_inactivite_jours' => $saisie, 'fenetre_rappel_jours' => '7',
                'delai_entre_relances_jours' => '7', 'periodicite_envoi_jours' => '7',
            ]);

            self::assertCount(1, $erreurs, "la saisie « $saisie » doit être refusée");
            self::assertStringContainsString("durée d'inactivité", $erreurs[0]);
        }
    }

    public function testUnReglageAbsentEstUneErreur(): void
    {
        [, $erreurs] = validerReglagesRelance([]);

        self::assertCount(4, $erreurs);
    }

    public function testPasDEnvoiAutomatiqueSiLOptionEstDesactivee(): void
    {
        self::assertFalse(envoiAutomatiqueDu($this->reglages(['envoi_automatique' => false]), '2026-12-10 08:00:00'));
    }

    public function testPremierPassageAutomatiqueImmediat(): void
    {
        self::assertTrue(envoiAutomatiqueDu($this->reglages(['envoi_automatique' => true]), '2026-12-10 08:00:00'));
    }

    public function testPasDEnvoiAvantLaFinDeLaPeriodicite(): void
    {
        $reglages = $this->reglages(['envoi_automatique' => true, 'periodicite_envoi_jours' => 7, 'dernier_envoi_auto' => '2026-12-03 08:00:00']);

        self::assertFalse(envoiAutomatiqueDu($reglages, '2026-12-10 07:59:59'));
        self::assertTrue(envoiAutomatiqueDu($reglages, '2026-12-10 08:00:00'));
        self::assertTrue(envoiAutomatiqueDu($reglages, '2026-12-20 08:00:00'));
    }

    public function testUnAppelCorrectEstAccepte(): void
    {
        self::assertSame([], validerAppelProjets('ANR 2027', '2027-01-15', [3, 4], '2026-12-10'));
        self::assertSame([], validerAppelProjets('ANR 2027', '2026-12-10', [3], '2026-12-10'), "le jour même est accepté");
    }

    public function testUnAppelIncorrectEstRefuse(): void
    {
        self::assertCount(1, validerAppelProjets('', '2027-01-15', [3], '2026-12-10'), 'titre vide');
        self::assertCount(1, validerAppelProjets(str_repeat('a', 256), '2027-01-15', [3], '2026-12-10'), 'titre trop long');
        self::assertCount(1, validerAppelProjets('ANR', 'pas une date', [3], '2026-12-10'), 'date invalide');
        self::assertCount(1, validerAppelProjets('ANR', '2026-12-09', [3], '2026-12-10'), 'date passée');
        self::assertCount(1, validerAppelProjets('ANR', '2027-01-15', [], '2026-12-10'), 'aucun destinataire');
    }
}
