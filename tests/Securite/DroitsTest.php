<?php
// tests/Securite/DroitsTest.php
// droits contenu scientifique interdit au RH et délégations
// Yesim est admin Sophie est RH Jean est personnel et Lucas est désactivé

declare(strict_types=1);

require_once __DIR__ . '/SecuriteTestCase.php';

final class DroitsTest extends SecuriteTestCase
{
    // l'admin a accès au contenu scientifique
    // Yesim est admin donc elle a toutes les permissions
    public function testLAdministrateurAccedeAuContenuScientifique(): void
    {
        // on connecte Yesim
        $GLOBALS['moi'] = chargerUtilisateur($this->baseDeTest(), 1);

        // elle peut comparer les activités
        self::assertTrue(droitAccorde('ACTIVITE_COMPARE'));
    }

    // le gestionnaire RH n'y a jamais accès
    // même si la permission est cochée pour son rôle dans la base
    public function testLeGestionnaireRhNAccedeJamaisAuContenuScientifique(): void
    {
        // la case RH ajoutée en base est ignorée
        $GLOBALS['moi'] = chargerUtilisateur($this->baseDeTest(), 2);

        // la comparaison lui est refusée
        self::assertFalse(droitAccorde('ACTIVITE_COMPARE'));
        // mais elle garde ses droits sur les profils
        self::assertTrue(droitAccorde('PROFIL_DISABLE'), 'ses autres droits sont conservés');
    }

    // une délégation ne donne pas le contenu scientifique au RH
    // Yesim délègue son rôle admin à Sophie
    public function testUneDelegationNeDonnePasLeContenuScientifiqueAuGestionnaireRh(): void
    {
        // délégation du rôle admin de Yesim vers Sophie depuis une heure et pour un jour
        $pdo = $this->baseDeTest();
        $this->deleguer($pdo, 1, 2, 1, '-1 hour', '+1 day');
        // on connecte Sophie
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 2);

        // elle a les droits admin comme créer une campagne
        self::assertTrue(droitAccorde('CAMPAGNE_CREATE'), "la délégation d'administration ne s'applique pas");
        // sauf le contenu scientifique
        self::assertFalse(droitAccorde('ACTIVITE_COMPARE'));
        // et elle n'est pas titulaire du rôle admin
        self::assertFalse(droitAccorde('titulaire:ADMIN_FONCTIONNEL'), 'un rôle délégué vaut titulaire');
    }

    // la grille bloque la case RH du contenu scientifique
    // la case ne peut pas être cochée dans la page des droits
    public function testLaGrilleVerrouilleLaCaseRhContenuScientifique(): void
    {
        // la case RH contenu scientifique est interdite et les autres non
        self::assertTrue(caseInterdite('RESPONSABLE_RH', 'ACTIVITE_COMPARE'));
        self::assertFalse(caseInterdite('RESPONSABLE_RH', 'PROFIL_DISABLE'));
        self::assertFalse(caseInterdite('ADMIN_FONCTIONNEL', 'ACTIVITE_COMPARE'));

        // elle n'est pas cochée dans la grille même si la base l'a
        self::assertArrayNotHasKey('2-2', casesGrille($this->baseDeTest()), 'case interdite affichée cochée');
    }

    // une délégation en cours donne les droits du rôle
    // Yesim délègue son rôle admin à Jean pour deux heures
    public function testUneDelegationEnCoursDonneLesDroitsDuRole(): void
    {
        // délégation de l'admin vers Jean qui finit dans une heure
        $pdo = $this->baseDeTest();
        $this->deleguer($pdo, 1, 3, 1, '-1 hour', '+1 hour');
        // on connecte Jean
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        // il peut comparer les activités mais il n'est pas titulaire
        self::assertTrue(droitAccorde('ACTIVITE_COMPARE'));
        self::assertFalse(estTitulaire('ADMIN_FONCTIONNEL'));
    }

    // une délégation finie est retirée toute seule
    // la délégation de Jean a fini il y a une minute
    public function testUneDelegationEchueEstRetireeAutomatiquement(): void
    {
        // délégation finie juste avant
        $pdo = $this->baseDeTest();
        $this->deleguer($pdo, 1, 3, 1, '-2 hours', '-1 minute');

        // on lance le retrait des délégations finies puis on connecte Jean
        revoquerDelegationsEchues($pdo);
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        // il n'a plus les droits et la délégation est désactivée en base
        self::assertFalse(droitAccorde('CAMPAGNE_CREATE'), 'droit conservé après échéance');
        self::assertSame(0, (int) $pdo->query('SELECT est_actif FROM delegation_droit')->fetchColumn());
    }

    // une délégation à venir ne donne encore rien
    // elle commence dans une heure
    public function testUneDelegationAVenirNeDonneEncoreAucunDroit(): void
    {
        // délégation qui n'a pas encore commencé
        $pdo = $this->baseDeTest();
        $this->deleguer($pdo, 1, 3, 1, '+1 hour', '+1 day');
        // on connecte Jean
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        // il n'a pas encore les droits
        self::assertFalse(droitAccorde('CAMPAGNE_CREATE'));
    }

    // le refus donne la permission qui manque
    // Jean n'a pas le droit de créer une campagne
    public function testLeRefusNommeLaPermissionManquante(): void
    {
        // on connecte Jean
        $pdo = $this->baseDeTest();
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        // on lit le message de refus
        $message = messageRefus($pdo, 'CAMPAGNE_CREATE');

        // il donne le nom de la permission et parle de la matrice des droits
        self::assertStringContainsString('« Créer une campagne de déclaration »', $message);
        self::assertStringContainsString('matrice des droits', $message);
    }

    // le refus explique la règle du RH
    // Sophie demande à comparer les activités
    public function testLeRefusExpliqueLaRegleRh(): void
    {
        // on connecte Sophie
        $pdo = $this->baseDeTest();
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 2);

        // le message explique que le RH n'a jamais accès
        self::assertStringContainsString(
            "le gestionnaire RH n'a jamais accès au contenu scientifique",
            messageRefus($pdo, 'ACTIVITE_COMPARE')
        );
    }

    // le refus d'une page pour titulaires le dit
    // une page réservée au vrai admin et pas à un délégué
    public function testLeRefusDUnePageReserveeAuxTitulairesLeDit(): void
    {
        // on connecte Jean
        $pdo = $this->baseDeTest();
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 3);

        // on lit le message de refus
        $message = messageRefus($pdo, 'titulaire:ADMIN_FONCTIONNEL');

        // il cite le rôle et dit qu'une délégation ne suffit pas
        self::assertStringContainsString('« Administrateur Fonctionnel »', $message);
        self::assertStringContainsString('délégation ne suffit pas', $message);
    }
}
