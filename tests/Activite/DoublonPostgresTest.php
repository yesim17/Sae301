<?php
// tests/Activite/DoublonPostgresTest.php
// US-08 : doublons et fusion réversible sur la vraie base PostgreSQL (changelog 14-fusion-doublons.sql).
//
// Utilise la base de config/param.php, à jour (liquibase update). Si elle n'est pas joignable
// ou pas à jour, le test est ignoré. fusionnerDeclaration() et annulerFusion() ouvrent leur propre
// transaction : le test ne peut donc pas tout annuler d'un coup, il efface à la fin ce qu'il a créé.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/doublon.php';

final class DoublonPostgresTest extends TestCase
{
    private ?PDO $pdo = null;
    /** Plus grands identifiants avant le test : tout ce qui est au-dessus a été créé par le test. */
    private array $avant = [];
    private array $personnels = [];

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
        if ($this->pdo->query("SELECT to_regclass('fusion_activite')")->fetchColumn() === null) {
            self::markTestSkipped("Table fusion_activite absente : lancez d'abord « liquibase update ».");
        }
        foreach (['activite', 'journal', 'notification', 'fusion_activite'] as $table) {
            $this->avant[$table] = (int) $this->pdo->query("SELECT COALESCE(MAX(id), 0) FROM $table")->fetchColumn();
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo === null || !$this->avant) {
            return;
        }
        // Dans l'ordre des clés étrangères : fusions, activités (et leurs participants), alertes, journal, personnels.
        $this->pdo->exec('DELETE FROM fusion_activite WHERE id > ' . $this->avant['fusion_activite']);
        $this->pdo->exec('DELETE FROM activite WHERE id > ' . $this->avant['activite']);
        $this->pdo->exec('DELETE FROM notification WHERE id > ' . $this->avant['notification']);
        $this->pdo->exec('DELETE FROM journal WHERE id > ' . $this->avant['journal']);
        foreach ($this->personnels as $id) {
            $this->pdo->exec("DELETE FROM personnel WHERE id = $id");
        }
    }

    private function personnel(string $nom): int
    {
        $id = (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('$nom', 'Test', 'Doctorant') RETURNING id"
        )->fetchColumn();
        $this->personnels[] = $id;
        return $id;
    }

    private function typeCollectif(): int
    {
        return (int) $this->pdo->query('SELECT id FROM type_activite WHERE est_collectif = TRUE ORDER BY id LIMIT 1')->fetchColumn();
    }

    public function testDetecterFusionnerPuisAnnulerSurLaVraieBase(): void
    {
        $declarante = $this->personnel('Doublon-A');
        $moi = $this->personnel('Doublon-B');
        $type = $this->typeCollectif();
        $existante = (int) $this->pdo->query(
            "INSERT INTO activite (personnel_id, titre, date_activite, est_collective, type_activite_id)
             VALUES ($declarante, 'Projet ANR SmartLab', '2024-02-20', TRUE, $type) RETURNING id"
        )->fetchColumn();

        // Détection : même type, 19 jours d'écart, titre proche.
        $doublons = activitesCollectivesSimilaires($this->pdo, 'projet anr smartlab 2026', $type, '2024-02-01', $moi);
        self::assertContains($existante, array_map('intval', array_column($doublons, 'id')));

        // Fusion : je deviens participant confirmé, sans nouvelle activité.
        $nbActivites = (int) $this->pdo->query('SELECT COUNT(*) FROM activite')->fetchColumn();
        $fusion = fusionnerDeclaration($this->pdo, $existante, $moi, [
            'titre' => 'projet anr smartlab 2026', 'description' => null, 'date_activite' => '2024-02-01',
            'type_activite_id' => $type, 'structure_id' => null,
        ], [['personnel_id' => $declarante, 'role' => 'Contributeur']], 'Co-responsable', 'Test Doublon-B');
        self::assertSame($nbActivites, (int) $this->pdo->query('SELECT COUNT(*) FROM activite')->fetchColumn());
        self::assertSame('CONFIRME', $this->pdo->query(
            "SELECT statut FROM activite_participant WHERE activite_id = $existante AND personnel_id = $moi"
        )->fetchColumn());

        // Annulation : ma déclaration revient, je ne participe plus à l'autre, la fusion reste tracée.
        $retablie = annulerFusion($this->pdo, $fusion, $moi, 'Test Doublon-B');
        self::assertGreaterThan(0, $retablie);
        self::assertSame(0, (int) $this->pdo->query(
            "SELECT COUNT(*) FROM activite_participant WHERE activite_id = $existante AND personnel_id = $moi"
        )->fetchColumn());
        $activite = $this->pdo->query("SELECT * FROM activite WHERE id = $retablie")->fetch();
        self::assertTrue($activite['est_collective']);
        self::assertSame('brouillon', $activite['statut']);
        self::assertNotNull($this->pdo->query("SELECT annule_le FROM fusion_activite WHERE id = $fusion")->fetchColumn());
    }

    public function testLaBaseGardeLaFusionTantQueLActiviteExiste(): void
    {
        // La fusion pointe vers l'activité existante : elle disparaît avec elle (ON DELETE CASCADE).
        $declarante = $this->personnel('Doublon-C');
        $type = $this->typeCollectif();
        $existante = (int) $this->pdo->query(
            "INSERT INTO activite (personnel_id, titre, date_activite, est_collective, type_activite_id)
             VALUES ($declarante, 'Colloque test', '2024-03-01', TRUE, $type) RETURNING id"
        )->fetchColumn();
        $this->pdo->exec(
            "INSERT INTO fusion_activite (activite_id, personnel_id, titre, date_activite, role)
             VALUES ($existante, $declarante, 'Colloque test', '2024-03-01', 'Contributeur')"
        );

        $this->pdo->exec("DELETE FROM activite WHERE id = $existante");

        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM fusion_activite WHERE activite_id = $existante")->fetchColumn());
    }
}
