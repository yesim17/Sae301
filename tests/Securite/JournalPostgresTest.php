<?php
// tests/Securite/JournalPostgresTest.php
// US-01 : déclencheurs PostgreSQL du journal (bddliquibase/changelogs/06-journal.sql).
//
// Ce test a besoin de la vraie base PostgreSQL de l'application (config/param.php), à jour
// (liquibase update). Si elle n'est pas joignable, ou si le journal n'existe pas encore,
// le test est ignoré au lieu d'échouer.
// Chaque test tourne dans une transaction annulée à la fin : la base n'est jamais modifiée.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../model/journal.php';

final class JournalPostgresTest extends TestCase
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
        if ($this->pdo->query("SELECT to_regclass('journal')")->fetchColumn() === null) {
            self::markTestSkipped("Table journal absente : lancez d'abord « liquibase update ».");
        }
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /** Dernière ligne du journal pour cet élément (JSON décodé). */
    private function derniereEntree(string $objet, int $objetId): ?array
    {
        $requete = $this->pdo->prepare(
            'SELECT * FROM journal WHERE objet = :objet AND objet_id = :id ORDER BY id DESC LIMIT 1'
        );
        $requete->execute(['objet' => $objet, 'id' => $objetId]);
        $ligne = $requete->fetch();
        if (!$ligne) {
            return null;
        }
        $ligne['valeur_precedente'] = decoderValeurJournal($ligne['valeur_precedente']);
        $ligne['valeur_nouvelle'] = decoderValeurJournal($ligne['valeur_nouvelle']);
        return $ligne;
    }

    private function unProfil(): array
    {
        $profil = $this->pdo->query('SELECT id, nom_usage FROM personnel ORDER BY id LIMIT 1')->fetch();
        if (!$profil) {
            self::markTestSkipped('Aucun profil en base.');
        }
        return $profil;
    }

    public function testUneModificationEstJournaliseeAvecAuteurDateEtValeurPrecedente(): void
    {
        $profil = $this->unProfil();
        definirAuteurJournal($this->pdo, (int) $profil['id']);

        $this->pdo->prepare("UPDATE personnel SET nom_usage = 'Nom-de-test' WHERE id = :id")
            ->execute(['id' => $profil['id']]);

        $entree = $this->derniereEntree('personnel', (int) $profil['id']);
        self::assertNotNull($entree, 'aucune ligne dans le journal');
        self::assertSame('MODIFICATION', $entree['action']);
        self::assertSame((int) $profil['id'], (int) $entree['auteur_id']);
        self::assertNotNull($entree['date_action']);
        self::assertSame($profil['nom_usage'], $entree['valeur_precedente']['nom_usage'], 'valeur précédente');
        self::assertSame('Nom-de-test', $entree['valeur_nouvelle']['nom_usage']);
    }

    public function testLeHachageDuMotDePasseNEstJamaisRecopie(): void
    {
        $profil = $this->unProfil();
        $avant = $this->pdo->query('SELECT COUNT(*) FROM journal')->fetchColumn();

        // Ne changer que le hachage ne crée aucune ligne (cas de la remise à niveau à la connexion).
        $this->pdo->prepare('UPDATE personnel SET password_hash = :hash WHERE id = :id')
            ->execute(['hash' => password_hash('autre', PASSWORD_DEFAULT), 'id' => $profil['id']]);
        self::assertSame($avant, $this->pdo->query('SELECT COUNT(*) FROM journal')->fetchColumn());

        // Une vraie modification est tracée, mais sans le hachage.
        $this->pdo->prepare("UPDATE personnel SET nom_usage = 'Nom-de-test' WHERE id = :id")
            ->execute(['id' => $profil['id']]);
        $entree = $this->derniereEntree('personnel', (int) $profil['id']);
        self::assertArrayNotHasKey('password_hash', $entree['valeur_precedente']);
        self::assertArrayNotHasKey('password_hash', $entree['valeur_nouvelle']);
    }

    public function testUneActionAutomatiqueNAPasDAuteur(): void
    {
        $profil = $this->unProfil();
        definirAuteurJournal($this->pdo, null);

        $this->pdo->prepare("UPDATE personnel SET nom_usage = 'Nom-de-test' WHERE id = :id")
            ->execute(['id' => $profil['id']]);

        self::assertNull($this->derniereEntree('personnel', (int) $profil['id'])['auteur_id']);
    }

    public function testUneCreationEtUneSuppressionSontJournalisees(): void
    {
        $id = (int) $this->pdo->query(
            "INSERT INTO structure (code, nom) VALUES ('TEST-JOURNAL', 'Structure de test') RETURNING id"
        )->fetchColumn();
        self::assertSame('CREATION', $this->derniereEntree('structure', $id)['action']);

        $this->pdo->exec("DELETE FROM structure WHERE id = $id");
        $suppression = $this->derniereEntree('structure', $id);
        self::assertSame('SUPPRESSION', $suppression['action']);
        self::assertSame('TEST-JOURNAL', $suppression['valeur_precedente']['code']);
        self::assertNull($suppression['valeur_nouvelle']);
    }

    public function testUneConsultationEstJournalisee(): void
    {
        $profil = $this->unProfil();
        journaliserConsultation($this->pdo, (int) $profil['id'], 'personnel', (int) $profil['id']);

        self::assertSame('CONSULTATION', $this->derniereEntree('personnel', (int) $profil['id'])['action']);
    }

    public function testLeJournalNePeutPasEtreModifie(): void
    {
        journaliserConsultation($this->pdo, 1, 'personnel', 1);
        $id = (int) $this->pdo->query('SELECT MAX(id) FROM journal')->fetchColumn();

        $refus = null;
        try {
            $this->pdo->exec("UPDATE journal SET action = 'CREATION' WHERE id = $id");
        } catch (PDOException $e) {
            $refus = $e->getMessage();
        }
        self::assertNotNull($refus, 'une ligne du journal a pu être modifiée');
        self::assertStringContainsString('Le journal ne peut pas être modifié', $refus);
    }

    public function testLaPurgeSupprimeSeulementLesEntreesDePlusDUnAn(): void
    {
        $this->pdo->exec(
            "INSERT INTO journal (date_action, auteur_id, action, objet, objet_id)
             VALUES (NOW() - INTERVAL '2 years', 1, 'CONSULTATION', 'personnel', -1),
                    (NOW() - INTERVAL '6 months', 1, 'CONSULTATION', 'personnel', -2)"
        );

        purgerJournal($this->pdo);

        $restantes = $this->pdo->query('SELECT objet_id FROM journal WHERE objet_id < 0')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([-2], array_map('intval', $restantes), "seule l'entrée de six mois doit rester");
    }

    public function testUneEntreeRecenteNePeutPasEtreSupprimee(): void
    {
        journaliserConsultation($this->pdo, 1, 'personnel', 1);
        $id = (int) $this->pdo->query('SELECT MAX(id) FROM journal')->fetchColumn();

        $refus = null;
        try {
            $this->pdo->exec("DELETE FROM journal WHERE id = $id");
        } catch (PDOException $e) {
            $refus = $e->getMessage();
        }
        self::assertNotNull($refus, "une entrée de moins d'un an a pu être supprimée");
    }
}
