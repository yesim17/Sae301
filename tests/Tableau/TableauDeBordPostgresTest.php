<?php
// tests/Tableau/TableauDeBordPostgresTest.php
// tableau de bord sur la vraie base PostgreSQL
// le test est ignoré si la base n'est pas joignable
// on crée tout dans le setUp et on supprime tout dans le tearDown

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/tableau.php';

final class TableauDeBordPostgresTest extends TestCase
{
    private ?PDO $pdo = null;
    // les entités créées pour le test
    private int $laboratoire = 0;
    private int $departement = 0;
    private int $groupeA = 0;
    private int $groupeB = 0;
    // la responsable et les personnes de test
    private int $responsable = 0;
    private int $ana = 0;
    private int $ben = 0;
    private int $autre = 0;

    // avant chaque test on crée un département deux groupes des personnes et des activités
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
        // sans la table des préférences c'est que liquibase n'a pas été lancé
        if ($this->pdo->query("SELECT to_regclass('preference_tableau_bord')")->fetchColumn() === null) {
            self::markTestSkipped("Table preference_tableau_bord absente : lancez d'abord « liquibase update ».");
        }
        // on prend le vrai labo puis on crée un département avec deux groupes
        $this->laboratoire = (int) $this->pdo->query("SELECT id FROM entite WHERE type_entite = 'LABORATOIRE' ORDER BY id LIMIT 1")->fetchColumn();
        $this->departement = $this->entite('Département test US-15', 'DEPARTEMENT', $this->laboratoire);
        $this->groupeA = $this->entite('Groupe test A', 'GROUPE', $this->departement);
        $this->groupeB = $this->entite('Groupe test B', 'GROUPE', $this->departement);

        // quatre personnes de test
        $this->responsable = $this->personnel('Rita');
        $this->ana = $this->personnel('Ana');
        $this->ben = $this->personnel('Ben');
        $this->autre = $this->personnel('Otto');
        // Rita dirige le département
        $this->pdo->exec("INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut)
                          VALUES ({$this->responsable}, {$this->departement}, 'DIRECTION', '2025-01-01')");
        // Ana est dans les deux groupes et Ben dans le B
        foreach ([[$this->ana, $this->groupeA], [$this->ana, $this->groupeB], [$this->ben, $this->groupeB]] as [$personnel, $groupe]) {
            $this->pdo->exec("INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
                              VALUES ($personnel, $groupe, '2025-09-01')");
        }
        // l'article d'Ana l'événement de Ben avec Ana et un brouillon qui ne compte pas
        $this->activite($this->ana, 'Article test US-15', '2026-02-01', 'PUBLI_ARTICLE', 'soumise');
        $evenement = $this->activite($this->ben, 'Événement test US-15', '2026-03-01', 'ORG_EVENT', 'soumise');
        // Ana est confirmée sur l'événement de Ben
        $this->pdo->exec("INSERT INTO activite_participant (activite_id, personnel_id, role, est_confirme, statut)
                          VALUES ($evenement, {$this->ana}, 'Co-organisatrice', TRUE, 'CONFIRME')");
        $this->activite($this->ben, 'Brouillon test US-15', '2026-04-01', 'PUBLI_ARTICLE', 'brouillon');
    }

    // après chaque test on supprime ce que setUp a créé
    protected function tearDown(): void
    {
        // si le test a été sauté il n'y a rien à nettoyer
        if ($this->pdo === null || $this->departement === 0) {
            return;
        }
        // on supprime dans l'ordre des clés étrangères
        $personnels = implode(',', [$this->responsable, $this->ana, $this->ben, $this->autre]);
        $entites = implode(',', [$this->groupeA, $this->groupeB, $this->departement]);
        $this->pdo->exec("DELETE FROM activite WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM responsabilite WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM personnel_rattachement WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM personnel WHERE id IN ($personnels)");
        // puis les groupes avant le département
        $this->pdo->exec("DELETE FROM entite WHERE id IN ({$this->groupeA}, {$this->groupeB})");
        $this->pdo->exec("DELETE FROM entite WHERE id = {$this->departement}");
    }

    // crée une entité sous son parent et renvoie son id
    private function entite(string $nom, string $type, int $parent): int
    {
        $requete = $this->pdo->prepare('INSERT INTO entite (nom, type_entite, parent_id) VALUES (:nom, :type, :parent) RETURNING id');
        $requete->execute(['nom' => $nom, 'type' => $type, 'parent' => $parent]);
        return (int) $requete->fetchColumn();
    }

    // crée un personnel de test
    private function personnel(string $prenom): int
    {
        return (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Test US-15', '$prenom', 'Doctorant') RETURNING id"
        )->fetchColumn();
    }

    // crée une activité du type donné et renvoie son id
    private function activite(int $personnel, string $titre, string $date, string $type, string $statut): int
    {
        // on retrouve l'id du type avec son code dans la même requête
        $requete = $this->pdo->prepare(
            'INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id)
             SELECT :personnel, :titre, :date, FALSE, :statut, id FROM type_activite WHERE code = :type RETURNING id'
        );
        $requete->execute(['personnel' => $personnel, 'titre' => $titre, 'date' => $date, 'statut' => $statut, 'type' => $type]);
        return (int) $requete->fetchColumn();
    }

    // le responsable voit son département et les groupes en dessous
    // Rita ne voit pas le reste du labo
    public function testLeResponsableVoitSonDepartementEtLesGroupesEnDessousSeulement(): void
    {
        // on lit le périmètre de Rita
        $perimetre = perimetreResponsable($this->pdo, $this->responsable);

        // son département puis ses deux groupes
        self::assertSame([$this->departement, $this->groupeA, $this->groupeB], $perimetre);
        // elle n'est pas responsable du labo
        self::assertFalse(estResponsableDe($this->pdo, $this->responsable, $this->laboratoire));
        // Otto n'a aucune responsabilité donc rien
        self::assertSame([], perimetreResponsable($this->pdo, $this->autre), 'pas de responsabilité : pas de tableau de bord');
    }

    // une activité partagée entre les deux groupes compte une fois
    // Ana est dans les deux groupes donc ses activités sont dans les deux lignes
    public function testUneActivitePartageeEntreLesDeuxGroupesNEstCompteeQuUneFois(): void
    {
        // on calcule le tableau du département sur 2026
        $tableau = tableauDeBord($this->pdo, $this->departement, '2026-01-01', '2026-12-31', []);

        // une ligne par groupe
        self::assertSame('Groupe', $tableau['libelle_lignes']);
        // chaque groupe compte 2 donc la somme des lignes fait 4
        self::assertSame([2, 2], array_column($tableau['lignes'], 'total'), 'chaque groupe voit l\'article et l\'événement');
        self::assertSame(4, $tableau['somme']['total']);
        // mais le vrai total fait 2 sans le brouillon
        self::assertSame(2, $tableau['total']['total'], 'le brouillon ne compte pas, le reste une fois');
        // un article et un événement
        self::assertSame(1, $tableau['total']['publications']);
        self::assertSame(1, $tableau['total']['rayonnement']);
        // Ana compte une fois dans l'effectif
        self::assertSame(2, $tableau['total']['effectif'], 'Ana compte une fois');
        // les deux activités sont marquées partagées et tout le monde est doctorant
        self::assertCount(2, $tableau['activites_partagees']);
        self::assertSame(['Doctorant' => 2], $tableau['statuts']);
    }

    // une personne exclue est retirée des volumes
    // on décoche Ana
    public function testUnPersonnelExcluEstRetireDesVolumes(): void
    {
        // on calcule le tableau sans Ana
        $tableau = tableauDeBord($this->pdo, $this->departement, '2026-01-01', '2026-12-31', [$this->ana]);

        // l'effectif et le total baissent
        self::assertSame(1, $tableau['total']['effectif']);
        self::assertSame(1, $tableau['total']['total'], 'il reste l\'événement de Ben');
        // mais Ana reste dans la liste pour pouvoir la recocher
        self::assertCount(2, $tableau['membres'], 'Ana reste dans la liste, décochée');
    }

    // les réglages sont retrouvés à la visite suivante
    // Rita enregistre ses réglages et les retrouve
    public function testLesReglagesSontRetrouvesALaVisiteSuivante(): void
    {
        // les entités que Rita peut choisir
        $entites = entitesDuPerimetre($this->pdo, perimetreResponsable($this->pdo, $this->responsable));
        // des réglages complets sur le groupe B
        $reglages = [
            'entite_id' => $this->groupeB, 'debut' => '2026-01-01', 'fin' => '2026-06-30', 'tri' => 'total', 'sens' => 'DESC',
            'colonnes' => ['total', 'publications'], 'exclus' => [$this->ben],
        ];
        // on les enregistre
        enregistrerReglages($this->pdo, $this->responsable, $reglages);

        // on les relit pareil
        self::assertSame($reglages, chargerReglages($this->pdo, $this->responsable, $entites));

        // groupe plus dans le périmètre donc on revient au défaut
        $autresEntites = [['id' => $this->departement, 'nom' => 'Département test US-15', 'type_entite' => 'DEPARTEMENT', 'parent_id' => $this->laboratoire]];
        self::assertSame($this->departement, chargerReglages($this->pdo, $this->responsable, $autresEntites)['entite_id']);

        // on efface les réglages et on revient au défaut
        effacerReglages($this->pdo, $this->responsable);
        self::assertSame(reglagesParDefaut($entites), chargerReglages($this->pdo, $this->responsable, $entites));
    }
}
