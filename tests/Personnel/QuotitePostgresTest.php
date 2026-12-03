<?php
// tests/Personnel/QuotitePostgresTest.php
// US-04 : ce que seule la vraie base PostgreSQL peut vérifier (changelog 10-quotite-recherche.sql) :
// la base refuse une quotité hors de 0-100 %, et un changement garde l'ancienne valeur et passe au journal.
//
// Utilise la base de config/param.php, à jour (liquibase update). Si elle n'est pas joignable
// ou pas à jour, le test est ignoré. Chaque test est annulé à la fin : la base n'est pas modifiée.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/personnel.php';
require_once __DIR__ . '/../../model/journal.php';

final class QuotitePostgresTest extends TestCase
{
    private ?PDO $pdo = null;

    protected function setUp(): void
    {
        try {
            $this->pdo = new PDO('pgsql:host=' . DB_HOST . ';dbname=' . DB_NAME, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            self::markTestSkipped('Base PostgreSQL injoignable (config/param.php) : ' . $e->getMessage());
        }
        if ($this->pdo->query("SELECT to_regclass('personnel_quotite_historique')")->fetchColumn() === null) {
            self::markTestSkipped("Table personnel_quotite_historique absente : lancez d'abord « liquibase update ».");
        }
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    // Le profil de test est inséré directement en SQL, sans passer par creerPersonnel() :
    // cette fonction ouvre sa propre transaction, ce qui empêcherait d'annuler le test à la fin.
    private function profilDeTest(): int
    {
        return (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Profil-de-test', 'Test', 'Doctorant') RETURNING id"
        )->fetchColumn();
    }

    public function testLaBaseRefuseUneQuotiteHorsDeLaPlage(): void
    {
        $id = $this->profilDeTest();

        $refus = null;
        try {
            $this->pdo->exec("INSERT INTO personnel_quotite_historique (personnel_id, quotite, date_debut) VALUES ($id, 101, '2026-09-01')");
        } catch (PDOException $e) {
            $refus = $e->getMessage();
        }
        self::assertNotNull($refus, 'une quotité de 101 % a été acceptée par la base');
        self::assertStringContainsString('check', $refus, 'le refus doit venir du CHECK de la table');
    }

    public function testUnChangementDeQuotiteGardeLAncienneValeurEtPasseAuJournal(): void
    {
        $id = $this->profilDeTest();
        enregistrerQuotite($this->pdo, $id, 80, '2026-09-01');
        enregistrerQuotite($this->pdo, $id, 50, '2027-01-15');

        // L'ancienne valeur reste dans l'historique, fermée à la date d'effet de la nouvelle.
        self::assertSame(
            [[50, '2027-01-15', null], [80, '2026-09-01', '2027-01-15']],
            array_map(fn ($p) => [(int) $p['quotite'], $p['date_debut'], $p['date_fin']], historiqueQuotites($this->pdo, $id))
        );

        // Le journal garde la ligne au format JSON : on la décode en PHP pour garder celles de ce profil.
        $lignes = $this->pdo->query(
            "SELECT action, valeur_nouvelle FROM journal WHERE objet = 'personnel_quotite_historique' ORDER BY id"
        )->fetchAll();
        $suivi = [];
        foreach ($lignes as $ligne) {
            $valeur = decoderValeurJournal($ligne['valeur_nouvelle']);
            if ($valeur !== null && (int) $valeur['personnel_id'] === $id) {
                $suivi[] = [$ligne['action'], (int) $valeur['quotite']];
            }
        }
        // Ouverture de la 1re période, fermeture de la 1re (date de fin), ouverture de la 2e.
        self::assertSame([['CREATION', 80], ['MODIFICATION', 80], ['CREATION', 50]], $suivi);
    }
}
