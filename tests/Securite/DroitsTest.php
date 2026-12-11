<?php
// tests/Securite/DroitsTest.php
// US-01 : matrice de droits, refus explicite, contenu scientifique interdit au gestionnaire RH,
// délégation temporaire retirée à échéance.

declare(strict_types=1);

require_once __DIR__ . '/SecuriteTestCase.php';

final class DroitsTest extends SecuriteTestCase
{
    public function testLAdministrateurAccedeAuContenuScientifique(): void
    {
        $GLOBALS['moi'] = chargerUtilisateur($this->baseDeTest(), 1);

        self::assertTrue(droitAccorde('ACTIVITE_COMPARE'));
    }

    public function testLeGestionnaireRhNAccedeJamaisAuContenuScientifique(): void
    {
        // La case RH x ACTIVITE_COMPARE existe en base (insérée hors grille) : elle est ignorée.
        $GLOBALS['moi'] = chargerUtilisateur($this->baseDeTest(), 2);

        self::assertFalse(droitAccorde('ACTIVITE_COMPARE'));
        self::assertTrue(droitAccorde('PROFIL_DISABLE'), 'ses autres droits sont conservés');
    }

    public function testUneDelegationNeDonnePasLeContenuScientifiqueAuGestionnaireRh(): void
    {
        $pdo = $this->baseDeTest();
        $this->deleguer($pdo, 1, 2, 1, '-1 hour', '+1 day');
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 2);

        self::assertTrue(droitAccorde('CAMPAGNE_CREATE'), "la délégation d'administration ne s'applique pas");
        self::assertFalse(droitAccorde('ACTIVITE_COMPARE'));
        self::assertFalse(droitAccorde('titulaire:ADMIN_FONCTIONNEL'), 'un rôle délégué vaut titulaire');
    }

    public function testLaGrilleVerrouilleLaCaseRhContenuScientifique(): void
    {
        self::assertTrue(caseInterdite('RESPONSABLE_RH', 'ACTIVITE_COMPARE'));
        self::assertFalse(caseInterdite('RESPONSABLE_RH', 'PROFIL_DISABLE'));
        self::assertFalse(caseInterdite('ADMIN_FONCTIONNEL', 'ACTIVITE_COMPARE'));

        self::assertArrayNotHasKey('2-2', casesGrille($this->baseDeTest()), 'case interdite affichée cochée');
    }

    public function testUneDelegationEnCoursDonneLesDroitsDuRole(): void
    {
        $pdo = $this->baseDeTest();
        $this->deleguer($pdo, 1, 3, 1, '-1 hour', '+1 hour');
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        self::assertTrue(droitAccorde('ACTIVITE_COMPARE'));
        self::assertFalse(estTitulaire('ADMIN_FONCTIONNEL'));
    }

    public function testUneDelegationEchueEstRetireeAutomatiquement(): void
    {
        $pdo = $this->baseDeTest();
        $this->deleguer($pdo, 1, 3, 1, '-2 hours', '-1 minute');

        revoquerDelegationsEchues($pdo);
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        self::assertFalse(droitAccorde('CAMPAGNE_CREATE'), 'droit conservé après échéance');
        self::assertSame(0, (int) $pdo->query('SELECT est_actif FROM delegation_droit')->fetchColumn());
    }

    public function testUneDelegationAVenirNeDonneEncoreAucunDroit(): void
    {
        $pdo = $this->baseDeTest();
        $this->deleguer($pdo, 1, 3, 1, '+1 hour', '+1 day');
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        self::assertFalse(droitAccorde('CAMPAGNE_CREATE'));
    }

    public function testLeRefusNommeLaPermissionManquante(): void
    {
        $pdo = $this->baseDeTest();
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        $message = messageRefus($pdo, 'CAMPAGNE_CREATE');

        self::assertStringContainsString('« Créer une campagne de déclaration »', $message);
        self::assertStringContainsString('matrice des droits', $message);
    }

    public function testLeRefusExpliqueLaRegleRh(): void
    {
        $pdo = $this->baseDeTest();
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 2);

        self::assertStringContainsString(
            "le gestionnaire RH n'a jamais accès au contenu scientifique",
            messageRefus($pdo, 'ACTIVITE_COMPARE')
        );
    }

    public function testLeRefusDUnePageReserveeAuxTitulairesLeDit(): void
    {
        $pdo = $this->baseDeTest();
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        $message = messageRefus($pdo, 'titulaire:ADMIN_FONCTIONNEL');

        self::assertStringContainsString('« Administrateur Fonctionnel »', $message);
        self::assertStringContainsString('délégation ne suffit pas', $message);
    }
}
