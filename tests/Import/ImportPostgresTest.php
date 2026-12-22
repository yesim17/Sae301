<?php
// tests/Import/ImportPostgresTest.php
// US-12 : cycle complet d'un import sur la vraie base PostgreSQL (changelog 15-imports.sql).
// Critères d'acceptation vérifiés :
// - à l'import, les données sont prévisualisées avec leur rapport d'anomalies (personnel inexistant, doublons,
//   période gelée) avant tout enregistrement ;
// - à la validation, seules les lignes sans erreur bloquante sont enregistrées, rattachées au bon personnel
//   grâce à son ORCID, IdHAL ou IdRef ; un ré-import met à jour les valeurs sans créer de doublon ;
// - l'annulation d'un import validé retire ses données, sauf si la campagne de la période est close.
//
// Utilise la base de config/param.php, à jour (liquibase update). Si elle n'est pas joignable ou pas à jour,
// le test est ignoré. Les fonctions testées ouvrent leurs propres transactions : le test efface à la fin
// tout ce qu'il a créé.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/import.php';

final class ImportPostgresTest extends TestCase
{
    /** ORCID d'exemple donné par ORCID (clé de contrôle X) : il n'est pas dans les données de test. */
    private const ORCID_ALICE = '0000-0002-1694-233X';

    private ?PDO $pdo = null;
    /** Plus grands identifiants avant le test : tout ce qui est au-dessus a été créé par le test. */
    private array $avant = [];
    private array $personnels = [];
    private int $alice = 0;
    private int $bruno = 0;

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
        if ($this->pdo->query("SELECT to_regclass('import_fichier')")->fetchColumn() === null) {
            self::markTestSkipped("Table import_fichier absente : lancez d'abord « liquibase update ».");
        }
        foreach (['activite', 'journal', 'notification', 'import_fichier', 'campagne'] as $table) {
            $this->avant[$table] = (int) $this->pdo->query("SELECT COALESCE(MAX(id), 0) FROM $table")->fetchColumn();
        }
        // Restes d'un lancement interrompu (Ctrl+C, plantage) : on retire Alice, Bruno et la campagne 2019.
        $this->pdo->exec("DELETE FROM personnel WHERE nom = 'Test' AND (orcid = '" . self::ORCID_ALICE . "' OR identifiant_scientifique = 'TESTIMPORT-BRUNO')");
        $this->pdo->exec("DELETE FROM campagne WHERE titre = 'Campagne test 2019'");
        // Alice est reconnue par son ORCID, Bruno par son identifiant du laboratoire.
        $this->alice = $this->personnel('Alice', "orcid = '" . self::ORCID_ALICE . "'");
        $this->bruno = $this->personnel('Bruno', "identifiant_scientifique = 'TESTIMPORT-BRUNO'");
    }

    protected function tearDown(): void
    {
        if ($this->pdo === null || !$this->avant) {
            return;
        }
        // Dans l'ordre des clés étrangères : imports (et leurs lignes), activités, alertes, journal, campagnes, personnels.
        $this->pdo->exec('DELETE FROM import_fichier WHERE id > ' . $this->avant['import_fichier']);
        $this->pdo->exec('DELETE FROM activite WHERE id > ' . $this->avant['activite']);
        $this->pdo->exec('DELETE FROM notification WHERE id > ' . $this->avant['notification']);
        $this->pdo->exec('DELETE FROM journal WHERE id > ' . $this->avant['journal']);
        $this->pdo->exec('DELETE FROM campagne WHERE id > ' . $this->avant['campagne']);
        foreach ($this->personnels as $id) {
            $this->pdo->exec("DELETE FROM personnel WHERE id = $id");
        }
    }

    private function personnel(string $prenom, string $identifiant): int
    {
        $id = (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Test', '$prenom', 'Doctorant') RETURNING id"
        )->fetchColumn();
        $this->personnels[] = $id;
        $this->pdo->exec("UPDATE personnel SET $identifiant WHERE id = $id");
        return $id;
    }

    /** Campagne close (gelée) qui couvre toute l'année 2019. */
    private function campagneClose2019(): void
    {
        $this->pdo->exec(
            "INSERT INTO campagne (titre, description, periode_reference, nature, date_debut, date_fin, est_actif)
             VALUES ('Campagne test 2019', '', '2019', 'Saisie des activités', '2019-01-01', '2019-12-31', FALSE)"
        );
    }

    private function fichierEnseignement(string $heuresAlice = '24,5'): string
    {
        return "identifiant;date;enseignement;type;formation;heures\n"
            . self::ORCID_ALICE . ";15/01/2026;R3.07 SQL;TD;BUT Info;$heuresAlice\n"
            . "testimport-bruno;2026-01-20;R1.05 Bases de données;CM;BUT Info;10\n"
            . "INCONNU-XYZ;2026-01-20;Cours fantôme;CM;BUT;8\n"
            . self::ORCID_ALICE . ";15/01/2026;R3.07 SQL;TD;BUT Info;30\n";
    }

    private function lignes(int $importId): array
    {
        $requete = $this->pdo->prepare('SELECT * FROM import_ligne WHERE import_id = :id ORDER BY numero');
        $requete->execute(['id' => $importId]);
        return $requete->fetchAll();
    }

    private function enseignements(int $personnelId): array
    {
        $requete = $this->pdo->prepare(
            "SELECT a.* FROM activite a JOIN type_activite t ON t.id = a.type_activite_id
             WHERE a.personnel_id = :p AND t.code = 'ENS' ORDER BY a.id"
        );
        $requete->execute(['p' => $personnelId]);
        return $requete->fetchAll();
    }

    public function testLaPrevisualisationNEnregistreRienEtSignaleLesAnomalies(): void
    {
        $importId = previsualiserEnseignement($this->pdo, $this->fichierEnseignement(), 'ens.csv', $this->bruno);
        $lignes = $this->lignes($importId);

        self::assertSame([], $this->enseignements($this->alice), 'rien n\'est enregistré avant la validation');
        self::assertCount(4, $lignes);
        self::assertSame($this->alice, (int) $lignes[0]['personnel_id'], 'rattachée à Alice par son ORCID');
        self::assertSame($this->bruno, (int) $lignes[1]['personnel_id'], 'rattachée à Bruno par son identifiant');
        self::assertSame(['CREATION', 'CREATION'], [$lignes[0]['action'], $lignes[1]['action']]);
        self::assertTrue($lignes[2]['bloquante']);
        self::assertStringContainsString('Personnel inexistant', $lignes[2]['anomalie']);
        self::assertTrue($lignes[3]['bloquante']);
        self::assertStringContainsString('Doublon : même enseignement que la ligne 2', $lignes[3]['anomalie']);
    }

    public function testLaValidationNEnregistreQueLesLignesSansErreurEnBrouillon(): void
    {
        $importId = previsualiserEnseignement($this->pdo, $this->fichierEnseignement(), 'ens.csv', $this->bruno);
        $compteRendu = validerImport($this->pdo, $importId);

        self::assertSame(['CREATION' => 2, 'MISE_A_JOUR' => 0, 'IDENTIQUE' => 0, 'ignorees' => 2], $compteRendu);
        $alice = $this->enseignements($this->alice);
        self::assertCount(1, $alice);
        self::assertSame('R3.07 SQL (TD)', $alice[0]['titre']);
        self::assertSame('brouillon', $alice[0]['statut'], 'la personne contrôle avant de soumettre');
        self::assertStringContainsString('Volume horaire (heures) : 24.5', $alice[0]['description']);
        self::assertNull(validerImport($this->pdo, $importId), 'un import ne se valide qu\'une fois');

        $alertes = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM notification WHERE type_notification = 'IMPORT' AND personnel_id = {$this->alice}"
        )->fetchColumn();
        self::assertSame(1, $alertes, 'Alice est prévenue');
    }

    public function testUnReImportMetAJourLesValeursSansCreerDeDoublon(): void
    {
        validerImport($this->pdo, previsualiserEnseignement($this->pdo, $this->fichierEnseignement(), 'ens.csv', $this->bruno));
        $deuxieme = previsualiserEnseignement($this->pdo, $this->fichierEnseignement('26'), 'ens2.csv', $this->bruno);

        $lignes = $this->lignes($deuxieme);
        self::assertSame('MISE_A_JOUR', $lignes[0]['action'], 'les heures d\'Alice ont changé');
        self::assertSame('IDENTIQUE', $lignes[1]['action'], 'rien n\'a changé pour Bruno');

        validerImport($this->pdo, $deuxieme);
        $alice = $this->enseignements($this->alice);
        self::assertCount(1, $alice, 'toujours un seul enseignement');
        self::assertStringContainsString('Volume horaire (heures) : 26', $alice[0]['description']);
        self::assertCount(1, $this->enseignements($this->bruno));
    }

    public function testLAnnulationRetireLesDonneesEtRemetLesAnciennesValeurs(): void
    {
        $premier = previsualiserEnseignement($this->pdo, $this->fichierEnseignement(), 'ens.csv', $this->bruno);
        validerImport($this->pdo, $premier);
        $deuxieme = previsualiserEnseignement($this->pdo, $this->fichierEnseignement('26'), 'ens2.csv', $this->bruno);
        validerImport($this->pdo, $deuxieme);

        self::assertStringStartsWith('Annulation impossible', (string) annulerImport($this->pdo, $premier),
            'le plus récent doit être annulé d\'abord');

        self::assertNull(annulerImport($this->pdo, $deuxieme));
        self::assertStringContainsString('Volume horaire (heures) : 24.5', $this->enseignements($this->alice)[0]['description']);

        self::assertNull(annulerImport($this->pdo, $premier));
        self::assertSame([], $this->enseignements($this->alice));
        self::assertSame([], $this->enseignements($this->bruno));
        self::assertSame('ANNULE', trouverImport($this->pdo, $premier)['statut']);
        self::assertSame('Seul un import validé peut être annulé.', annulerImport($this->pdo, $premier));
    }

    public function testLAnnulationEstRefuseeSiLaCampagneDeLaPeriodeEstClose(): void
    {
        $fichier = "identifiant;date;enseignement;heures\n" . self::ORCID_ALICE . ";10/03/2019;Cours de 2019;6\n";
        $importId = previsualiserEnseignement($this->pdo, $fichier, 'ens2019.csv', $this->bruno);
        self::assertSame('CREATION', $this->lignes($importId)[0]['action'], 'la campagne n\'est pas encore close');
        validerImport($this->pdo, $importId);
        $this->campagneClose2019();

        $erreur = annulerImport($this->pdo, $importId);
        self::assertStringContainsString('Campagne test 2019', (string) $erreur);
        self::assertCount(1, $this->enseignements($this->alice), 'les données restent');
        self::assertSame('VALIDE', trouverImport($this->pdo, $importId)['statut']);
    }

    public function testUnePeriodeGeleeBloqueLaLigneDesLaPrevisualisation(): void
    {
        $this->campagneClose2019();
        $fichier = "identifiant;date;enseignement;heures\n" . self::ORCID_ALICE . ";10/03/2019;Cours de 2019;6\n";
        $importId = previsualiserEnseignement($this->pdo, $fichier, 'ens2019.csv', $this->bruno);

        $ligne = $this->lignes($importId)[0];
        self::assertTrue($ligne['bloquante']);
        self::assertStringContainsString('est gelée', $ligne['anomalie']);
        self::assertSame(['CREATION' => 0, 'MISE_A_JOUR' => 0, 'IDENTIQUE' => 0, 'ignorees' => 1], validerImport($this->pdo, $importId));
    }

    public function testUnePublicationDUnAutreOuDejaDansLeDossierEstBloquee(): void
    {
        $this->pdo->exec(
            "INSERT INTO activite (personnel_id, titre, date_activite, type_activite_id)
             SELECT {$this->alice}, 'Article déjà déclaré', '2026-02-01', id FROM type_activite WHERE code = 'PUBLI_ARTICLE'"
        );
        $bibtex = "@article{a, title={Mon article}, author={Test, Alice}, journal={Revue}, year={2026}, doi={10.9/a}}\n"
            . "@article{b, title={Article de Bruno}, author={Test, Bruno}, journal={Revue}, year={2026}, idhal={testimport-bruno}}\n"
            . "@article{c, title={Article déjà déclaré}, author={Test, Alice}, journal={Revue}, year={2026}}\n";
        $importId = previsualiserPublications($this->pdo, $bibtex, 'pub.bib', $this->alice, $this->alice);
        $lignes = $this->lignes($importId);

        self::assertSame('CREATION', $lignes[0]['action']);
        self::assertTrue($lignes[1]['bloquante']);
        self::assertStringContainsString('identifiant de Bruno Test', $lignes[1]['anomalie']);
        self::assertTrue($lignes[2]['bloquante']);
        self::assertStringContainsString('déjà dans votre dossier', $lignes[2]['anomalie']);

        validerImport($this->pdo, $importId);
        $cle = $this->pdo->query("SELECT cle_import FROM activite WHERE personnel_id = {$this->alice} AND titre = 'Mon article'")->fetchColumn();
        self::assertSame('doi:10.9/a', $cle);
    }

    public function testLesIdentifiantsSontVerifiesEtNePeuventPasEtrePartages(): void
    {
        $refus = validerIdentifiantsChercheur($this->pdo, ['orcid' => '0000-0002-1694-2330', 'idhal' => '', 'idref' => ''], $this->bruno);
        self::assertArrayHasKey('orcid', $refus['erreurs'], 'mauvaise clé de contrôle');

        $pris = validerIdentifiantsChercheur($this->pdo, ['orcid' => self::ORCID_ALICE, 'idhal' => '', 'idref' => ''], $this->bruno);
        self::assertStringContainsString("profil de Alice Test", $pris['erreurs']['orcid']);

        $bon = validerIdentifiantsChercheur($this->pdo, ['orcid' => '', 'idhal' => 'Bruno-Test', 'idref' => 'https://www.idref.fr/12345679x'], $this->bruno);
        self::assertSame([], $bon['erreurs']);
        enregistrerIdentifiantsChercheur($this->pdo, $this->bruno, $bon['valeurs']);
        self::assertSame(['orcid' => null, 'idhal' => 'bruno-test', 'idref' => '12345679X'], identifiantsChercheur($this->pdo, $this->bruno));
        self::assertSame($this->bruno, (int) personnelParIdentifiant($this->pdo, '12345679X')['id'], 'retrouvé par son IdRef');
    }
}
