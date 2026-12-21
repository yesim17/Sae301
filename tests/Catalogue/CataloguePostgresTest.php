<?php
// tests/Catalogue/CataloguePostgresTest.php
// US-23 sur la vraie base PostgreSQL (changelog 18-catalogue-gabarits.sql) :
// - les catégories sont une table (clé étrangère, renommage répercuté sur les types) ;
// - un type utilisé par une activité ne se supprime pas, il se désactive ;
// - chaque modification crée une version du catalogue ; les types existants ont leur version 1 ;
// - un gabarit chargé reste en brouillon, un gabarit invalide n'est pas activé, une seule version est active,
//   et un bilan sur une période passée retrouve l'ancienne version ;
// - la permission CATALOGUE_ADMIN est accordée à l'administrateur fonctionnel.
//
// Utilise la base de config/param.php. Si elle n'est pas joignable ou pas à jour, le test est ignoré.
// Le test crée ses propres données et les efface à la fin.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/reference.php';
require_once __DIR__ . '/../../model/catalogue.php';
require_once __DIR__ . '/../../model/gabarit.php';

final class CataloguePostgresTest extends TestCase
{
    private ?PDO $pdo = null;
    private array $maxAvant = [];
    private array $types = [];
    private array $categories = [];
    private array $gabarits = [];
    private array $personnels = [];
    private string $suffixe = '';

    protected function setUp(): void
    {
        $_SESSION = [];
        $GLOBALS['auteur_journal'] = null;
        try {
            $this->pdo = new PDO('pgsql:host=' . DB_HOST . ';dbname=' . DB_NAME, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            self::markTestSkipped('Base PostgreSQL injoignable (config/param.php) : ' . $e->getMessage());
        }
        if ($this->pdo->query("SELECT to_regclass('gabarit_version')")->fetchColumn() === null) {
            self::markTestSkipped("Table gabarit_version absente : lancez d'abord « liquibase update ».");
        }
        foreach (['journal', 'activite'] as $table) {
            $this->maxAvant[$table] = (int) $this->pdo->query("SELECT COALESCE(MAX(id), 0) FROM $table")->fetchColumn();
        }
        $this->suffixe = strtoupper(substr(md5(uniqid('', true)), 0, 8));
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['auteur_journal']);
        if ($this->pdo === null) {
            return;
        }
        $this->pdo->exec('DELETE FROM activite WHERE id > ' . $this->maxAvant['activite']);
        foreach ($this->gabarits as $id) {
            $this->pdo->exec("DELETE FROM gabarit_version WHERE gabarit_id = $id");
            $this->pdo->exec("DELETE FROM gabarit WHERE id = $id");
        }
        foreach ($this->types as $id) {
            $this->pdo->exec("DELETE FROM type_activite_champ WHERE type_activite_id = $id");
            $this->pdo->exec("DELETE FROM catalogue_version WHERE type_activite_id = $id");
            $this->pdo->exec("DELETE FROM type_activite WHERE id = $id");
        }
        foreach ($this->categories as $id) {
            $this->pdo->exec("DELETE FROM categorie_activite WHERE id = $id");
        }
        foreach ($this->personnels as $id) {
            $this->pdo->exec("DELETE FROM personnel WHERE id = $id");
        }
        $this->pdo->exec('DELETE FROM journal WHERE id > ' . $this->maxAvant['journal']);
    }

    private function valeursType(string $categorie, array $remplace = []): array
    {
        return $remplace + [
            'code' => 'TST_' . $this->suffixe, 'libelle' => 'Type de test ' . $this->suffixe, 'description' => '',
            'categorie' => $categorie, 'est_collectif' => false, 'motif' => '',
        ];
    }

    private function creerType(array $valeurs): int
    {
        self::assertSame([], erreursType($this->pdo, $valeurs, null));
        $id = creerTypeActivite($this->pdo, $valeurs);
        $this->types[] = $id;
        return $id;
    }

    public function testLeChangelogAjouteLesTablesLesVersionsInitialesEtLaPermission(): void
    {
        $sansVersion = (int) $this->pdo->query(
            'SELECT COUNT(*) FROM type_activite t WHERE NOT EXISTS
                (SELECT 1 FROM catalogue_version v WHERE v.type_activite_id = t.id AND v.numero = 1)'
        )->fetchColumn();
        $categories = array_column(categoriesCatalogue($this->pdo), 'libelle');
        $permission = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM role_permission rp
             JOIN role r ON r.id = rp.role_id JOIN permission p ON p.id = rp.permission_id
             WHERE r.code = 'ADMIN_FONCTIONNEL' AND p.code = 'CATALOGUE_ADMIN'"
        )->fetchColumn();

        self::assertSame(0, $sansVersion, 'un type existant n\'a pas de version 1');
        self::assertContains('Publications', $categories);
        self::assertContains('Responsabilités', $categories);
        self::assertSame(1, $permission, 'CATALOGUE_ADMIN non accordée à ADMIN_FONCTIONNEL');
    }

    public function testUneCategorieInconnueEstRefuseeParLaBase(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec(
            "INSERT INTO type_activite (code, libelle, categorie) VALUES ('TST_KO_{$this->suffixe}', 'Refusé', 'Catégorie inventée')"
        );
    }

    public function testRenommerUneCategorieRenommeCelleDesTypes(): void
    {
        self::assertNull(enregistrerCategorie($this->pdo, 0, 'Cat test ' . $this->suffixe, true));
        $categorie = $this->pdo->query("SELECT id FROM categorie_activite WHERE libelle = 'Cat test {$this->suffixe}'")->fetchColumn();
        $this->categories[] = (int) $categorie;
        $id = $this->creerType($this->valeursType('Cat test ' . $this->suffixe));

        self::assertNull(enregistrerCategorie($this->pdo, (int) $categorie, 'Cat renommée ' . $this->suffixe, true));

        self::assertSame('Cat renommée ' . $this->suffixe, typeParId($this->pdo, $id)['categorie']);
    }

    public function testUnTypeUtiliseSeDesactiveMaisNeSeSupprimePas(): void
    {
        $id = $this->creerType($this->valeursType('Publications'));
        $personnel = (int) $this->pdo->query("INSERT INTO personnel (nom, prenom, statut) VALUES ('Catalogue-{$this->suffixe}', 'Test', 'Doctorant') RETURNING id")->fetchColumn();
        $this->personnels[] = $personnel;
        $this->pdo->exec("INSERT INTO activite (personnel_id, titre, date_activite, type_activite_id) VALUES ($personnel, 'Utilise le type', '2026-03-01', $id)");

        $erreur = supprimerTypeActivite($this->pdo, $id);
        $autre = changerEtatTypeActivite($this->pdo, $id, false);

        self::assertNotNull($erreur, 'un type utilisé a été supprimé');
        self::assertNull($autre);
        self::assertNotNull(typeParId($this->pdo, $id));
        self::assertFalse(versBooleen(typeParId($this->pdo, $id)['est_actif']));
        self::assertSame(1, usagesTypeActivite($this->pdo, $id));
        $codes = array_column(typesActivite($this->pdo), 'code');
        self::assertNotContains('TST_' . $this->suffixe, $codes, 'un type désactivé est encore proposé');
    }

    public function testUnTypeJamaisUtiliseSeSupprime(): void
    {
        $id = $this->creerType($this->valeursType('Publications'));
        ajouterChampType($this->pdo, $id, [
            'nom' => 'nb_pages', 'libelle' => 'Pages', 'format' => 'nombre', 'obligatoire' => true, 'ordre' => 1, 'date_effet' => '2026-01-01',
        ]);

        self::assertNull(supprimerTypeActivite($this->pdo, $id));

        self::assertNull(typeParId($this->pdo, $id));
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM catalogue_version WHERE type_activite_id = $id")->fetchColumn());
    }

    public function testLesVersionsDuCatalogueGardentLHistorique(): void
    {
        $id = $this->creerType($this->valeursType('Publications'));
        $champ = ajouterChampType($this->pdo, $id, [
            'nom' => 'nb_pages', 'libelle' => 'Pages', 'format' => 'nombre', 'obligatoire' => true, 'ordre' => 1, 'date_effet' => '2026-09-01',
        ]);
        modifierTypeActivite($this->pdo, $id, $this->valeursType('Publications', ['libelle' => 'Renommé']), 'Renommage');
        changerEtatChampType($this->pdo, $champ, false);

        $versions = versionsType($this->pdo, $id);

        self::assertCount(4, $versions);
        self::assertSame(4, (int) typeParId($this->pdo, $id)['version']);
        self::assertFalse($versions[0]['donnees']['champs'][0]['est_actif']);
        self::assertSame('Renommé', $versions[1]['donnees']['libelle']);
        self::assertSame('Type de test ' . $this->suffixe, $versions[3]['donnees']['libelle']);
        // Le champ ajouté ne s'impose qu'à partir de sa date d'effet.
        $types = chargerChampsCatalogue($this->pdo, [typeParId($this->pdo, $id)]);
        self::assertSame([], champsDuType($types[0], '2026-12-01'), 'champ désactivé encore demandé');
        changerEtatChampType($this->pdo, $champ, true);
        $types = chargerChampsCatalogue($this->pdo, [typeParId($this->pdo, $id)]);
        self::assertArrayNotHasKey('nb_pages', champsDuType($types[0], '2026-08-31'));
        self::assertArrayHasKey('nb_pages', champsDuType($types[0], '2026-09-01'));
    }

    private function creerGabaritDeTest(): int
    {
        $valeurs = ['code' => 'TST_G_' . $this->suffixe, 'libelle' => 'Gabarit de test', 'statut_requis' => 'Doctorant', 'description' => ''];
        self::assertSame([], erreursNouveauGabarit($this->pdo, $valeurs));
        $id = creerGabarit($this->pdo, $valeurs);
        $this->gabarits[] = $id;
        return $id;
    }

    private function json(string $titre, string $codeType): string
    {
        return json_encode(['titre' => $titre, 'objet' => 'Objet', 'rubriques' => [['libelle' => 'Rubrique', 'types' => [$codeType]]]], JSON_UNESCAPED_UNICODE);
    }

    public function testGabaritsBrouillonActivationArchivageEtBilanRetroactif(): void
    {
        $gabarit = $this->creerGabaritDeTest();
        $type = (string) $this->pdo->query("SELECT code FROM type_activite WHERE code = 'ENS'")->fetchColumn();

        $v1 = (int) chargerVersionGabarit($this->pdo, $gabarit, 'v1.json', $this->json('Version 1', $type), '2026-01-01 08:00:00')['version_id'];
        $invalide = (int) chargerVersionGabarit($this->pdo, $gabarit, 'cassé.json', '{"titre": ', '2026-01-01 08:00:00')['version_id'];
        $inconnu = (int) chargerVersionGabarit($this->pdo, $gabarit, 'inconnu.json', $this->json('Inconnu', 'TYPE_INEXISTANT'), '2026-01-01 08:00:00')['version_id'];

        self::assertNull(versionActiveGabarit($this->pdo, $gabarit), 'un brouillon est actif');
        self::assertNotSame([], activerVersionGabarit($this->pdo, $invalide), 'JSON corrompu activé');
        self::assertNotSame([], activerVersionGabarit($this->pdo, $inconnu), 'type inconnu activé');
        self::assertSame([], activerVersionGabarit($this->pdo, $v1, '2026-03-01 10:00:00'));

        $v2 = (int) chargerVersionGabarit($this->pdo, $gabarit, 'v2.json', $this->json('Version 2', $type), '2026-08-01 08:00:00')['version_id'];
        self::assertSame([], activerVersionGabarit($this->pdo, $v2, '2026-09-01 10:00:00'));

        self::assertSame('ARCHIVE', versionGabaritParId($this->pdo, $v1)['statut']);
        self::assertSame('ACTIF', versionGabaritParId($this->pdo, $v2)['statut']);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM gabarit_version WHERE gabarit_id = $gabarit AND statut = 'ACTIF'")->fetchColumn());
        $fiche = gabaritParId($this->pdo, $gabarit);
        self::assertSame('Version 1', definitionGabaritPourDate($this->pdo, $fiche, '2026-06-30')['titre']);
        self::assertSame('Version 2', definitionGabaritPourDate($this->pdo, $fiche, '2026-12-31')['titre']);
        self::assertNull(definitionGabaritPourDate($this->pdo, $fiche, '2026-02-01'));
    }

    public function testLeFichierGabaritDExempleEstValideAvecLeVraiCatalogue(): void
    {
        $contenu = (string) file_get_contents(__DIR__ . '/../../exemples/gabarit-exemple.json');

        $verification = verifierContenuGabarit($this->pdo, $contenu);

        self::assertSame([], $verification['erreurs']);
        self::assertCount(3, $verification['definition']['rubriques']);
    }

    public function testLaBaseRefuseDeuxVersionsActivesPourUnMemeGabarit(): void
    {
        $gabarit = $this->creerGabaritDeTest();
        $this->pdo->exec("INSERT INTO gabarit_version (gabarit_id, numero, contenu, statut) VALUES ($gabarit, 1, '{}', 'ACTIF')");

        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO gabarit_version (gabarit_id, numero, contenu, statut) VALUES ($gabarit, 2, '{}', 'ACTIF')");
    }

    public function testModifierLaCorrespondanceSurLaVraieBase(): void
    {
        $gabarit = $this->creerGabaritDeTest();
        $ens = (int) $this->pdo->query("SELECT id FROM type_activite WHERE code = 'ENS'")->fetchColumn();
        $rech = (int) $this->pdo->query("SELECT id FROM type_activite WHERE code = 'PROJ_RECH'")->fetchColumn();
        $contenu = json_encode(['titre' => 'T', 'objet' => 'O', 'rubriques' => [
            ['libelle' => 'A', 'types' => ['ENS']], ['libelle' => 'B', 'types' => ['PROJ_RECH']],
        ]]);
        $v1 = (int) chargerVersionGabarit($this->pdo, $gabarit, 'a.json', $contenu)['version_id'];
        self::assertSame([], activerVersionGabarit($this->pdo, $v1, '2026-03-01 10:00:00'));

        self::assertSame([], enregistrerCorrespondance($this->pdo, $gabarit, [$ens => 'B', $rech => 'A'], '2026-09-01 10:00:00'));

        $courante = definitionCourante($this->pdo, gabaritParId($this->pdo, $gabarit));
        self::assertSame(2, $courante['version']);
        self::assertSame(['A' => ['PROJ_RECH'], 'B' => ['ENS']], $courante['rubriques']);
        self::assertSame('ARCHIVE', versionGabaritParId($this->pdo, $v1)['statut']);
    }
}
