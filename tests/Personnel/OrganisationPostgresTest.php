<?php
// tests/Personnel/OrganisationPostgresTest.php
// US-04 : l'organisation du laboratoire sur la vraie base PostgreSQL (changelog 12-organisation-laboratoire.sql).
//
// Utilise la base de config/param.php, à jour (liquibase update). Si elle n'est pas joignable
// ou pas à jour, le test est ignoré. Chaque test est annulé à la fin : la base n'est pas modifiée.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/organisation.php';

final class OrganisationPostgresTest extends TestCase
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
        if ($this->pdo->query("SELECT to_regclass('personnel_rattachement')")->fetchColumn() === null) {
            self::markTestSkipped("Table personnel_rattachement absente : lancez d'abord « liquibase update ».");
        }
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function testLeJeuDeTestDonneUnLaboratoireDeuxDepartementsEtTroisGroupes(): void
    {
        $arbre = arbreOrganisation($this->pdo);

        self::assertCount(1, $arbre);
        self::assertSame('LABORATOIRE', $arbre[0]['type_entite']);
        self::assertGreaterThanOrEqual(2, count($arbre[0]['enfants']));
        self::assertGreaterThanOrEqual(3, count(groupesActifs($this->pdo)));
    }

    public function testLaBaseRefuseUnTypeInconnu(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO entite (nom, type_entite, parent_id) SELECT 'X', 'EQUIPE', id FROM entite WHERE type_entite = 'LABORATOIRE'");
    }

    public function testLaBaseRefuseUnDepartementSansParent(): void
    {
        // Seul le laboratoire peut ne pas avoir de parent (CHECK de la table entite).
        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO entite (nom, type_entite) VALUES ('Département orphelin', 'DEPARTEMENT')");
    }

    public function testRattacherPuisTerminerSurLaVraieBase(): void
    {
        $personnel = (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Profil-de-test', 'Test', 'Doctorant') RETURNING id"
        )->fetchColumn();
        $groupes = groupesActifs($this->pdo);

        // Deux groupes en même temps.
        $premier = ajouterRattachement($this->pdo, $personnel, (int) $groupes[0]['id'], '2025-09-01');
        ajouterRattachement($this->pdo, $personnel, (int) $groupes[1]['id'], '2025-09-01');
        self::assertCount(2, rattachementsEnCours(rattachementsDuPersonnel($this->pdo, $personnel)));

        self::assertNull(terminerRattachement($this->pdo, $premier, $personnel, '2026-06-30'));
        $tous = rattachementsDuPersonnel($this->pdo, $personnel);
        self::assertCount(2, $tous, "le rattachement terminé reste dans l'historique");
        self::assertCount(1, rattachementsEnCours($tous));

        $actions = $this->pdo->query(
            "SELECT action FROM journal WHERE objet = 'personnel_rattachement' AND objet_id = $premier ORDER BY id"
        )->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['CREATION', 'MODIFICATION'], $actions);
    }
}
