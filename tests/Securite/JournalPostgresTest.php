<?php
// tests/Securite/JournalPostgresTest.php
// journal sur la vraie base PostgreSQL
// le test est ignoré si la base n'est pas joignable
// chaque test tourne dans une transaction annulée à la fin donc la base reste propre

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/journal.php';
require_once __DIR__ . '/../../model/personnel.php';

final class JournalPostgresTest extends TestCase
{
    private ?PDO $pdo = null;

    // avant chaque test on se connecte et on ouvre une transaction
    protected function setUp(): void
    {
        // on enlève l'auteur du journal qu'un autre test a pu laisser
        unset($GLOBALS['auteur_journal']);
        try {
            // on se connecte à la vraie base avec les infos de config/param.php
            $this->pdo = new PDO('pgsql:host=' . DB_HOST . ';dbname=' . DB_NAME, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            // si la base ne répond pas on saute le test
            self::markTestSkipped('Base PostgreSQL injoignable (config/param.php) : ' . $e->getMessage());
        }
        // sans la table journal c'est que liquibase n'a pas été lancé
        if ($this->pdo->query("SELECT to_regclass('journal')")->fetchColumn() === null) {
            self::markTestSkipped("Table journal absente : lancez d'abord « liquibase update ».");
        }
        // tout ce que le test écrit sera annulé dans le tearDown
        $this->pdo->beginTransaction();
    }

    // après chaque test on annule la transaction
    protected function tearDown(): void
    {
        // on annule seulement si une transaction est encore ouverte
        if ($this->pdo !== null && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    // renvoie la dernière ligne du journal pour cet élément avec le JSON décodé
    private function derniereEntree(string $objet, int $objetId): ?array
    {
        // on prend la ligne la plus récente
        $requete = $this->pdo->prepare(
            'SELECT * FROM journal WHERE objet = :objet AND objet_id = :id ORDER BY id DESC LIMIT 1'
        );
        $requete->execute(['objet' => $objet, 'id' => $objetId]);
        $ligne = $requete->fetch();
        // rien trouvé donc null
        if (!$ligne) {
            return null;
        }
        // on décode l'avant et l'après
        $ligne['valeur_precedente'] = decoderValeurJournal($ligne['valeur_precedente']);
        $ligne['valeur_nouvelle'] = decoderValeurJournal($ligne['valeur_nouvelle']);
        return $ligne;
    }

    // profil ajouté en SQL car creerPersonnel ouvre sa transaction
    private function profilDeTest(): int
    {
        // on insère le profil et on renvoie son id
        return (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut, est_actif) VALUES ('Profil-de-test', 'Test', 'Doctorant', TRUE) RETURNING id"
        )->fetchColumn();
    }

    // une modification est notée avec l'auteur la date et l'ancienne valeur
    // on désactive un profil et on regarde la ligne écrite
    public function testUneModificationEstJournaliseeAvecAuteurDateEtValeurPrecedente(): void
    {
        // le profil fait lui-même l'action
        $id = $this->profilDeTest();
        definirAuteurJournal($id);

        // on désactive le profil
        definirActivation($this->pdo, $id, false);

        // une ligne de modification avec l'auteur et la date
        $entree = $this->derniereEntree('personnel', $id);
        self::assertNotNull($entree, 'aucune ligne dans le journal');
        self::assertSame('MODIFICATION', $entree['action']);
        self::assertSame($id, (int) $entree['auteur_id']);
        self::assertNotNull($entree['date_action']);
        // avant il était actif et après non
        self::assertTrue($entree['valeur_precedente']['est_actif'], 'valeur précédente');
        self::assertFalse($entree['valeur_nouvelle']['est_actif']);
    }

    // le hachage du mot de passe n'est jamais recopié
    // sinon le journal garderait une copie des mots de passe
    public function testLeHachageDuMotDePasseNEstJamaisRecopie(): void
    {
        // on compte les lignes du journal avant
        $id = $this->profilDeTest();
        $avant = $this->pdo->query('SELECT COUNT(*) FROM journal')->fetchColumn();

        // changer le hachage ne crée pas de ligne
        remplacerHashMotDePasse($this->pdo, $id, password_hash('autre', PASSWORD_DEFAULT));
        self::assertSame($avant, $this->pdo->query('SELECT COUNT(*) FROM journal')->fetchColumn());

        // une vraie modification est notée sans le hachage
        definirActivation($this->pdo, $id, false);
        $entree = $this->derniereEntree('personnel', $id);
        // le hachage n'est ni dans l'avant ni dans l'après
        self::assertArrayNotHasKey('password_hash', $entree['valeur_precedente']);
        self::assertArrayNotHasKey('password_hash', $entree['valeur_nouvelle']);
    }

    // une action automatique n'a pas d'auteur
    // quand c'est le système qui agit
    public function testUneActionAutomatiqueNAPasDAuteur(): void
    {
        // un profil de test sans auteur défini
        $id = $this->profilDeTest();
        definirAuteurJournal(null);

        // on désactive le profil
        definirActivation($this->pdo, $id, false);

        // la ligne n'a pas d'auteur
        self::assertNull($this->derniereEntree('personnel', $id)['auteur_id']);
    }

    // ajouter et retirer un rôle sont notés
    // on donne puis on enlève un rôle
    public function testUnAjoutEtUnRetraitDeRoleSontJournalises(): void
    {
        // un profil et le premier rôle de la base
        $id = $this->profilDeTest();
        $role = (int) $this->pdo->query("SELECT id FROM role ORDER BY id LIMIT 1")->fetchColumn();

        // on lui donne le rôle puis on le lui enlève
        remplacerRoles($this->pdo, $id, [$role]);
        remplacerRoles($this->pdo, $id, []);

        // on retrouve nos lignes par leur contenu
        $lignes = $this->pdo->query("SELECT * FROM journal WHERE objet = 'personnel_role' ORDER BY id")->fetchAll();
        // on garde seulement les lignes de notre profil
        $nos = [];
        foreach ($lignes as $ligne) {
            $valeur = decoderValeurJournal($ligne['valeur_nouvelle'] ?? $ligne['valeur_precedente']);
            if ((int) $valeur['personnel_id'] === $id) {
                $nos[] = [$ligne['action'], (int) $valeur['role_id']];
            }
        }
        // une création puis une suppression du même rôle
        self::assertSame([['CREATION', $role], ['SUPPRESSION', $role]], $nos);
    }

    // une consultation est notée
    // ouvrir une fiche laisse une trace
    public function testUneConsultationEstJournalisee(): void
    {
        // le profil consulte sa propre fiche
        $id = $this->profilDeTest();
        journaliserConsultation($this->pdo, $id, 'personnel', $id);

        // la dernière ligne est une consultation
        self::assertSame('CONSULTATION', $this->derniereEntree('personnel', $id)['action']);
    }

    // la purge enlève seulement ce qui a plus d'un an
    // le journal garde un an d'historique
    public function testLaPurgeSupprimeSeulementLesEntreesDePlusDUnAn(): void
    {
        // dates calculées en PHP comme dans purgerJournal
        $requete = $this->pdo->prepare(
            "INSERT INTO journal (date_action, auteur_id, action, objet, objet_id)
             VALUES (:il_y_a_deux_ans, NULL, 'CONSULTATION', 'personnel', -1),
                    (:il_y_a_six_mois, NULL, 'CONSULTATION', 'personnel', -2)"
        );
        // une ligne d'il y a deux ans et une d'il y a six mois avec des id négatifs pour les retrouver
        $requete->execute([
            'il_y_a_deux_ans' => date('Y-m-d H:i:s', strtotime('-2 years')),
            'il_y_a_six_mois' => date('Y-m-d H:i:s', strtotime('-6 months')),
        ]);

        // on lance la purge
        purgerJournal($this->pdo);

        // seule la ligne de six mois reste
        $restantes = $this->pdo->query('SELECT objet_id FROM journal WHERE objet_id < 0')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([-2], array_map('intval', $restantes), "seule l'entrée de six mois doit rester");
    }
}
