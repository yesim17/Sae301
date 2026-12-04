<?php
// tests/Activite/GelCampagnePostgresTest.php
// US-14 : les requêtes du gel sur la vraie base PostgreSQL (changelog 11-gel-campagne.sql).
//
// Utilise la base de config/param.php, à jour (liquibase update). Si elle n'est pas joignable
// ou pas à jour, le test est ignoré. Chaque test est annulé à la fin : la base n'est pas modifiée.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/activite.php';
require_once __DIR__ . '/../../model/gel.php';

final class GelCampagnePostgresTest extends TestCase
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
        if ($this->pdo->query("SELECT to_regclass('campagne_reouverture')")->fetchColumn() === null) {
            self::markTestSkipped("Table campagne_reouverture absente : lancez d'abord « liquibase update ».");
        }
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /** Campagne de test déjà arrivée à échéance, et un profil de test (insérés directement en SQL). */
    private function campagneEchueEtProfil(): array
    {
        $campagne = (int) $this->pdo->query(
            "INSERT INTO campagne (titre, periode_reference, nature, date_debut, date_fin, est_actif)
             VALUES ('Campagne-de-test', '1990', 'test-gel', '1990-01-01', '1990-12-31', TRUE) RETURNING id"
        )->fetchColumn();
        $personnel = (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Profil-de-test', 'Test', 'Doctorant') RETURNING id"
        )->fetchColumn();
        return [$campagne, $personnel];
    }

    public function testUnePeriodeEchueEstGeleePuisRouverteEtRegelee(): void
    {
        [$campagne, $personnel] = $this->campagneEchueEtProfil();

        self::assertSame($campagne, (int) campagneGelantLaPeriode($this->pdo, '1990-06-15', $personnel)['id']);

        self::assertNull(rouvrirCampagneGelee($this->pdo, $campagne, $personnel, 'Correction de test', $personnel));
        self::assertNull(campagneGelantLaPeriode($this->pdo, '1990-06-15', $personnel), 'rouverte pour cette personne');

        $reouverture = (int) $this->pdo->query("SELECT id FROM campagne_reouverture WHERE campagne_id = $campagne")->fetchColumn();
        self::assertTrue(regelerReouverture($this->pdo, $reouverture, $personnel));
        self::assertNotNull(campagneGelantLaPeriode($this->pdo, '1990-06-15', $personnel), 'de nouveau gelée');
        self::assertSame('Campagne-de-test', historiqueReouvertures($this->pdo, 1)[0]['campagne_titre']);
    }

    public function testDeclarerDansLaPeriodeGeleeEstRefuse(): void
    {
        [, $personnel] = $this->campagneEchueEtProfil();

        $this->expectException(PeriodeGeleeException::class);
        creerActivite($this->pdo, [
            'personnel_id' => $personnel, 'titre' => 'Activité de test', 'description' => '',
            'date_activite' => '1990-06-15', 'est_collective' => false, 'type_activite_id' => null, 'structure_id' => null,
        ], [], 'Test');
    }
}
