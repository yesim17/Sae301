<?php
// tests/Relance/RelanceTest.php
// règles des relances sans base
// on teste la validation des réglages et le calcul du prochain envoi automatique

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/relance.php';

final class RelanceTest extends TestCase
{
    // réglages par défaut avec les changements du test par-dessus
    private function reglages(array $changements = []): array
    {
        return array_merge(REGLAGES_RELANCE_PAR_DEFAUT, $changements);
    }

    // des durées correctes sont acceptées
    // quatre durées en jours et la case cochée
    public function testDesDureesCorrectesSontAcceptees(): void
    {
        // on envoie des réglages comme le formulaire
        [$valeurs, $erreurs] = validerReglagesRelance([
            'seuil_inactivite_jours' => '45', 'fenetre_rappel_jours' => '10',
            'delai_entre_relances_jours' => '14', 'periodicite_envoi_jours' => '3', 'envoi_automatique' => '1',
        ]);

        // aucune erreur et les textes sont devenus des nombres
        self::assertSame([], $erreurs);
        self::assertSame(45, $valeurs['seuil_inactivite_jours']);
        self::assertSame(3, $valeurs['periodicite_envoi_jours']);
        // la case cochée devient true
        self::assertTrue($valeurs['envoi_automatique']);
    }

    // la case envoi automatique décochée le désactive
    // une case décochée n'est pas envoyée par le navigateur
    public function testLaCaseEnvoiAutomatiqueNonCocheeDesactiveLEnvoi(): void
    {
        // on envoie les réglages sans la case
        [$valeurs] = validerReglagesRelance([
            'seuil_inactivite_jours' => '30', 'fenetre_rappel_jours' => '7',
            'delai_entre_relances_jours' => '7', 'periodicite_envoi_jours' => '7',
        ]);

        // l'envoi automatique est désactivé
        self::assertFalse($valeurs['envoi_automatique']);
    }

    // une durée invalide est refusée
    // zéro puis négatif puis plus d'un an puis un mot puis vide puis décimal puis trop grand
    public function testUneDureeInvalideEstRefusee(): void
    {
        // on essaie chaque mauvaise valeur dans la durée d'inactivité
        foreach (['0', '-3', '366', 'abc', '', '1.5', '99999'] as $saisie) {
            [, $erreurs] = validerReglagesRelance([
                'seuil_inactivite_jours' => $saisie, 'fenetre_rappel_jours' => '7',
                'delai_entre_relances_jours' => '7', 'periodicite_envoi_jours' => '7',
            ]);

            // une seule erreur et elle parle de la durée d'inactivité
            self::assertCount(1, $erreurs, "la saisie « $saisie » doit être refusée");
            self::assertStringContainsString("durée d'inactivité", $erreurs[0]);
        }
    }

    // un réglage absent est une erreur
    // un formulaire vide donne une erreur par durée
    public function testUnReglageAbsentEstUneErreur(): void
    {
        // on n'envoie rien
        [, $erreurs] = validerReglagesRelance([]);

        // quatre erreurs pour les quatre durées
        self::assertCount(4, $erreurs);
    }

    // pas d'envoi automatique si l'option est désactivée
    // même si la date est bonne
    public function testPasDEnvoiAutomatiqueSiLOptionEstDesactivee(): void
    {
        // avec la case décochée rien ne part
        self::assertFalse(envoiAutomatiqueDu($this->reglages(['envoi_automatique' => false]), '2026-12-10 08:00:00'));
    }

    // le premier passage automatique part tout de suite
    // il n'y a pas encore eu d'envoi automatique
    public function testPremierPassageAutomatiqueImmediat(): void
    {
        // case cochée et aucun envoi avant donc ça part
        self::assertTrue(envoiAutomatiqueDu($this->reglages(['envoi_automatique' => true]), '2026-12-10 08:00:00'));
    }

    // pas d'envoi avant la fin de la périodicité
    // le dernier envoi date du 3 décembre et la périodicité est de 7 jours
    public function testPasDEnvoiAvantLaFinDeLaPeriodicite(): void
    {
        // dernier envoi le 3 décembre à 8 heures
        $reglages = $this->reglages(['envoi_automatique' => true, 'periodicite_envoi_jours' => 7, 'dernier_envoi_auto' => '2026-12-03 08:00:00']);

        // une seconde avant les 7 jours rien ne part
        self::assertFalse(envoiAutomatiqueDu($reglages, '2026-12-10 07:59:59'));
        // pile 7 jours après ça part et plus tard aussi
        self::assertTrue(envoiAutomatiqueDu($reglages, '2026-12-10 08:00:00'));
        self::assertTrue(envoiAutomatiqueDu($reglages, '2026-12-20 08:00:00'));
    }

    // un appel correct est accepté
    // un titre une date future et des destinataires
    public function testUnAppelCorrectEstAccepte(): void
    {
        // une date dans plus d'un mois puis le jour même
        self::assertSame([], validerAppelProjets('ANR 2027', '2027-01-15', [3, 4], '2026-12-10'));
        self::assertSame([], validerAppelProjets('ANR 2027', '2026-12-10', [3], '2026-12-10'), "le jour même est accepté");
    }

    // un appel incorrect est refusé
    // chaque problème donne une erreur
    public function testUnAppelIncorrectEstRefuse(): void
    {
        // titre vide puis trop long puis date fausse puis date passée puis aucun destinataire
        self::assertCount(1, validerAppelProjets('', '2027-01-15', [3], '2026-12-10'), 'titre vide');
        self::assertCount(1, validerAppelProjets(str_repeat('a', 256), '2027-01-15', [3], '2026-12-10'), 'titre trop long');
        self::assertCount(1, validerAppelProjets('ANR', 'pas une date', [3], '2026-12-10'), 'date invalide');
        self::assertCount(1, validerAppelProjets('ANR', '2026-12-09', [3], '2026-12-10'), 'date passée');
        self::assertCount(1, validerAppelProjets('ANR', '2027-01-15', [], '2026-12-10'), 'aucun destinataire');
    }
}
