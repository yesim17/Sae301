<?php
// tests/Personnel/HistoriquePostgresTest.php
// US-02 : ce que seule la vraie base PostgreSQL peut vérifier (changelog 07-historique-nom-usage.sql) :
// un profil qui a un historique ne peut pas être supprimé, et l'historique est suivi par le journal.
//
// Utilise la base de config/param.php, à jour (liquibase update). Si elle n'est pas joignable
// ou pas à jour, le test est ignoré. Chaque test est annulé à la fin : la base n'est pas modifiée.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/personnel.php';
require_once __DIR__ . '/../../model/journal.php';

final class HistoriquePostgresTest extends TestCase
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
        if ($this->pdo->query("SELECT to_regclass('personnel_nom_usage_historique')")->fetchColumn() === null) {
            self::markTestSkipped("Table personnel_nom_usage_historique absente : lancez d'abord « liquibase update ».");
        }
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    // Les profils de test sont insérés directement en SQL, sans passer par creerPersonnel() :
    // cette fonction ouvre sa propre transaction, ce qui empêcherait d'annuler le test à la fin.

    public function testUnProfilAvecHistoriqueNePeutPasEtreSupprime(): void
    {
        $id = (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Profil-de-test', 'Test', 'Doctorant') RETURNING id"
        )->fetchColumn();
        enregistrerNomUsage($this->pdo, $id, 'Ancien-nom');

        $refus = null;
        try {
            $this->pdo->exec("DELETE FROM personnel WHERE id = $id");
        } catch (PDOException $e) {
            $refus = $e->getMessage();
        }
        self::assertNotNull($refus, 'un profil avec un historique a pu être supprimé');
    }

    public function testUnChangementDeNomDUsageEstTraceDansLeJournal(): void
    {
        $id = (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Profil-de-test', 'Test', 'Doctorant') RETURNING id"
        )->fetchColumn();
        enregistrerNomUsage($this->pdo, $id, 'Ancien-nom');
        enregistrerNomUsage($this->pdo, $id, 'Nouveau-nom', true);

        // Le journal garde la ligne au format JSON : on la décode en PHP pour garder celles de ce profil.
        $lignes = $this->pdo->query(
            "SELECT action, valeur_nouvelle FROM journal WHERE objet = 'personnel_nom_usage_historique' ORDER BY id"
        )->fetchAll();
        $suivi = [];
        foreach ($lignes as $ligne) {
            $valeur = decoderValeurJournal($ligne['valeur_nouvelle']);
            if ($valeur !== null && (int) $valeur['personnel_id'] === $id) {
                $suivi[] = [$ligne['action'], $valeur['nom_usage']];
            }
        }

        // Ouverture de la 1re période, clôture de la 1re (date de fin), ouverture de la 2e.
        self::assertSame(
            [['CREATION', 'Ancien-nom'], ['MODIFICATION', 'Ancien-nom'], ['CREATION', 'Nouveau-nom']],
            $suivi
        );
    }
}
