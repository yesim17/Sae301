<?php
// tests/Securite/JournalPostgresTest.php
// US-01 : le journal (model/journal.php) sur la vraie base PostgreSQL de l'application.
//
// Ce test a besoin de la base de config/param.php, à jour (liquibase update). Si elle n'est pas
// joignable, ou si le journal n'existe pas encore, le test est ignoré au lieu d'échouer.
// Chaque test tourne dans une transaction annulée à la fin : la base n'est jamais modifiée.
// On n'utilise donc ici que des fonctions du modèle qui n'ouvrent pas leur propre transaction.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/journal.php';
require_once __DIR__ . '/../../model/personnel.php';

final class JournalPostgresTest extends TestCase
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

    /** Profil de test inséré directement en SQL (creerPersonnel() ouvre sa propre transaction). */
    private function profilDeTest(): int
    {
        return (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut, est_actif) VALUES ('Profil-de-test', 'Test', 'Doctorant', TRUE) RETURNING id"
        )->fetchColumn();
    }

    public function testUneModificationEstJournaliseeAvecAuteurDateEtValeurPrecedente(): void
    {
        $id = $this->profilDeTest();
        definirAuteurJournal($id);

        definirActivation($this->pdo, $id, false);

        $entree = $this->derniereEntree('personnel', $id);
        self::assertNotNull($entree, 'aucune ligne dans le journal');
        self::assertSame('MODIFICATION', $entree['action']);
        self::assertSame($id, (int) $entree['auteur_id']);
        self::assertNotNull($entree['date_action']);
        self::assertTrue($entree['valeur_precedente']['est_actif'], 'valeur précédente');
        self::assertFalse($entree['valeur_nouvelle']['est_actif']);
    }

    public function testLeHachageDuMotDePasseNEstJamaisRecopie(): void
    {
        $id = $this->profilDeTest();
        $avant = $this->pdo->query('SELECT COUNT(*) FROM journal')->fetchColumn();

        // Changer le hachage (remise à niveau à la connexion) ne crée aucune ligne.
        remplacerHashMotDePasse($this->pdo, $id, password_hash('autre', PASSWORD_DEFAULT));
        self::assertSame($avant, $this->pdo->query('SELECT COUNT(*) FROM journal')->fetchColumn());

        // Une vraie modification est tracée, mais sans le hachage.
        definirActivation($this->pdo, $id, false);
        $entree = $this->derniereEntree('personnel', $id);
        self::assertArrayNotHasKey('password_hash', $entree['valeur_precedente']);
        self::assertArrayNotHasKey('password_hash', $entree['valeur_nouvelle']);
    }

    public function testUneActionAutomatiqueNAPasDAuteur(): void
    {
        $id = $this->profilDeTest();
        definirAuteurJournal(null);

        definirActivation($this->pdo, $id, false);

        self::assertNull($this->derniereEntree('personnel', $id)['auteur_id']);
    }

    public function testUnAjoutEtUnRetraitDeRoleSontJournalises(): void
    {
        $id = $this->profilDeTest();
        $role = (int) $this->pdo->query("SELECT id FROM role ORDER BY id LIMIT 1")->fetchColumn();

        remplacerRoles($this->pdo, $id, [$role]);
        remplacerRoles($this->pdo, $id, []);

        // La clé de personnel_role est un couple (personnel, rôle) : on retrouve nos lignes par leur contenu.
        $lignes = $this->pdo->query("SELECT * FROM journal WHERE objet = 'personnel_role' ORDER BY id")->fetchAll();
        $nos = [];
        foreach ($lignes as $ligne) {
            $valeur = decoderValeurJournal($ligne['valeur_nouvelle'] ?? $ligne['valeur_precedente']);
            if ((int) $valeur['personnel_id'] === $id) {
                $nos[] = [$ligne['action'], (int) $valeur['role_id']];
            }
        }
        self::assertSame([['CREATION', $role], ['SUPPRESSION', $role]], $nos);
    }

    public function testUneConsultationEstJournalisee(): void
    {
        $id = $this->profilDeTest();
        journaliserConsultation($this->pdo, $id, 'personnel', $id);

        self::assertSame('CONSULTATION', $this->derniereEntree('personnel', $id)['action']);
    }

    public function testLaPurgeSupprimeSeulementLesEntreesDePlusDUnAn(): void
    {
        // Dates calculées en PHP, comme dans purgerJournal().
        $requete = $this->pdo->prepare(
            "INSERT INTO journal (date_action, auteur_id, action, objet, objet_id)
             VALUES (:il_y_a_deux_ans, NULL, 'CONSULTATION', 'personnel', -1),
                    (:il_y_a_six_mois, NULL, 'CONSULTATION', 'personnel', -2)"
        );
        $requete->execute([
            'il_y_a_deux_ans' => date('Y-m-d H:i:s', strtotime('-2 years')),
            'il_y_a_six_mois' => date('Y-m-d H:i:s', strtotime('-6 months')),
        ]);

        purgerJournal($this->pdo);

        $restantes = $this->pdo->query('SELECT objet_id FROM journal WHERE objet_id < 0')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([-2], array_map('intval', $restantes), "seule l'entrée de six mois doit rester");
    }
}
