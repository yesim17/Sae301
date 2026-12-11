<?php
// tests/Personnel/ResponsabilitePostgresTest.php
// US-04 : les responsabilités sur la vraie base PostgreSQL (changelog 13-responsabilites.sql).
//
// Utilise la base de config/param.php, à jour (liquibase update). Si elle n'est pas joignable
// ou pas à jour, le test est ignoré. Chaque test est annulé à la fin : la base n'est pas modifiée.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/organisation.php';
require_once __DIR__ . '/../../model/droits.php';

final class ResponsabilitePostgresTest extends TestCase
{
    private ?PDO $pdo = null;

    protected function setUp(): void
    {
        unset($GLOBALS['auteur_journal']);
        try {
            $this->pdo = new PDO('pgsql:host=' . DB_HOST . ';dbname=' . DB_NAME, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            self::markTestSkipped('Base PostgreSQL injoignable (config/param.php) : ' . $e->getMessage());
        }
        if ($this->pdo->query("SELECT to_regclass('responsabilite')")->fetchColumn() === null) {
            self::markTestSkipped("Table responsabilite absente : lancez d'abord « liquibase update ».");
        }
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function idPersonnel(string $identifiant): int
    {
        $requete = $this->pdo->prepare('SELECT id FROM personnel WHERE identifiant_scientifique = :id');
        $requete->execute(['id' => $identifiant]);
        return (int) $requete->fetchColumn();
    }

    private function idEntite(string $nom): int
    {
        $requete = $this->pdo->prepare('SELECT id FROM entite WHERE nom = :nom');
        $requete->execute(['nom' => $nom]);
        return (int) $requete->fetchColumn();
    }

    public function testLeJeuDeTestDonneLeRoleResponsableAMarieMaisPlusANadia(): void
    {
        $marie = chargerUtilisateur($this->pdo, $this->idPersonnel('MLEROY2026'));
        $nadia = chargerUtilisateur($this->pdo, $this->idPersonnel('NHADDAD2026'));

        self::assertContains('RESPONSABLE', $marie['roles_titulaires']);
        self::assertContains('ACTIVITE_COMPARE', $marie['permissions']);
        // Nadia a été responsable du même groupe, mais son mandat est terminé.
        self::assertNotContains('RESPONSABLE', $nadia['roles_titulaires']);
        self::assertCount(1, responsabilitesDuPersonnel($this->pdo, $this->idPersonnel('NHADDAD2026')), "le mandat reste dans l'historique");
    }

    public function testLePerimetreDuDirecteurDeDepartementContientSesGroupes(): void
    {
        $perimetre = perimetreResponsable($this->pdo, $this->idPersonnel('TPETIT2026'));

        self::assertContains($this->idEntite('Département Automatique'), $perimetre);
        self::assertContains($this->idEntite('Groupe Commande et contrôle'), $perimetre);
        self::assertNotContains($this->idEntite('Département Informatique'), $perimetre);
    }

    public function testLaBaseRefuseUneFonctionInconnue(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec(
            "INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut)
             SELECT p.id, e.id, 'CHEF', '2026-01-01' FROM personnel p, entite e
             WHERE p.identifiant_scientifique = 'JDUPONT2026' AND e.type_entite = 'LABORATOIRE'"
        );
    }

    public function testLaBaseRefuseUneFinDeMandatAvantSonDebut(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec(
            "INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut, date_fin)
             SELECT p.id, e.id, 'DIRECTION', '2026-01-01', '2025-12-31' FROM personnel p, entite e
             WHERE p.identifiant_scientifique = 'JDUPONT2026' AND e.type_entite = 'LABORATOIRE'"
        );
    }

    public function testConfierPuisTerminerUnMandatSurLaVraieBase(): void
    {
        $jean = $this->idPersonnel('JDUPONT2026');
        $groupe = $this->idEntite('Groupe Systèmes intelligents');

        $id = ajouterResponsabilite($this->pdo, $jean, $groupe, 'RESPONSABLE', date('Y-m-d', strtotime('-1 month')));
        self::assertContains('RESPONSABLE', chargerUtilisateur($this->pdo, $jean)['roles_titulaires']);
        self::assertTrue(estResponsableDe($this->pdo, $jean, $groupe));

        self::assertNull(terminerResponsabilite($this->pdo, $id, $jean, date('Y-m-d', strtotime('-1 day'))));
        self::assertNotContains('RESPONSABLE', chargerUtilisateur($this->pdo, $jean)['roles_titulaires']);
        self::assertFalse(estResponsableDe($this->pdo, $jean, $groupe));

        $actions = $this->pdo->query(
            "SELECT action FROM journal WHERE objet = 'responsabilite' AND objet_id = $id ORDER BY id"
        )->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['CREATION', 'MODIFICATION'], $actions);
    }
}
