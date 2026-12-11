<?php
// tests/Tableau/TableauDeBordPostgresTest.php
// US-15 : tableau de bord sur la vraie base PostgreSQL (changelog 16-tableau-de-bord.sql).
// Critères d'acceptation vérifiés :
// - le responsable voit son périmètre (son département et les groupes en dessous), pas les autres ;
// - une activité qui concerne deux groupes du département n'est comptée qu'une fois au total ;
// - ses réglages (périmètre, période, colonnes, tri, personnels exclus) sont retrouvés à la visite suivante.
//
// Utilise la base de config/param.php, à jour (liquibase update). Si elle n'est pas joignable ou pas à jour,
// le test est ignoré. Le test crée son propre département et l'efface à la fin.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/tableau.php';

final class TableauDeBordPostgresTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $laboratoire = 0;
    private int $departement = 0;
    private int $groupeA = 0;
    private int $groupeB = 0;
    private int $responsable = 0;
    private int $ana = 0;
    private int $ben = 0;
    private int $autre = 0;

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
        if ($this->pdo->query("SELECT to_regclass('preference_tableau_bord')")->fetchColumn() === null) {
            self::markTestSkipped("Table preference_tableau_bord absente : lancez d'abord « liquibase update ».");
        }
        $this->laboratoire = (int) $this->pdo->query("SELECT id FROM entite WHERE type_entite = 'LABORATOIRE' ORDER BY id LIMIT 1")->fetchColumn();
        $this->departement = $this->entite('Département test US-15', 'DEPARTEMENT', $this->laboratoire);
        $this->groupeA = $this->entite('Groupe test A', 'GROUPE', $this->departement);
        $this->groupeB = $this->entite('Groupe test B', 'GROUPE', $this->departement);

        $this->responsable = $this->personnel('Rita');
        $this->ana = $this->personnel('Ana');
        $this->ben = $this->personnel('Ben');
        $this->autre = $this->personnel('Otto');
        $this->pdo->exec("INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut)
                          VALUES ({$this->responsable}, {$this->departement}, 'DIRECTION', '2025-01-01')");
        // Ana est dans les deux groupes, Ben dans le groupe B.
        foreach ([[$this->ana, $this->groupeA], [$this->ana, $this->groupeB], [$this->ben, $this->groupeB]] as [$personnel, $groupe]) {
            $this->pdo->exec("INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
                              VALUES ($personnel, $groupe, '2025-09-01')");
        }
        // L'article d'Ana, l'événement de Ben avec Ana (confirmée), et un brouillon de Ben qui ne compte pas.
        $this->activite($this->ana, 'Article test US-15', '2026-02-01', 'PUBLI_ARTICLE', 'soumise');
        $evenement = $this->activite($this->ben, 'Événement test US-15', '2026-03-01', 'ORG_EVENT', 'soumise');
        $this->pdo->exec("INSERT INTO activite_participant (activite_id, personnel_id, role, est_confirme, statut)
                          VALUES ($evenement, {$this->ana}, 'Co-organisatrice', TRUE, 'CONFIRME')");
        $this->activite($this->ben, 'Brouillon test US-15', '2026-04-01', 'PUBLI_ARTICLE', 'brouillon');
    }

    protected function tearDown(): void
    {
        if ($this->pdo === null || $this->departement === 0) {
            return;
        }
        $personnels = implode(',', [$this->responsable, $this->ana, $this->ben, $this->autre]);
        $entites = implode(',', [$this->groupeA, $this->groupeB, $this->departement]);
        $this->pdo->exec("DELETE FROM activite WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM responsabilite WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM personnel_rattachement WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM personnel WHERE id IN ($personnels)");
        $this->pdo->exec("DELETE FROM entite WHERE id IN ({$this->groupeA}, {$this->groupeB})");
        $this->pdo->exec("DELETE FROM entite WHERE id = {$this->departement}");
    }

    private function entite(string $nom, string $type, int $parent): int
    {
        $requete = $this->pdo->prepare('INSERT INTO entite (nom, type_entite, parent_id) VALUES (:nom, :type, :parent) RETURNING id');
        $requete->execute(['nom' => $nom, 'type' => $type, 'parent' => $parent]);
        return (int) $requete->fetchColumn();
    }

    private function personnel(string $prenom): int
    {
        return (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Test US-15', '$prenom', 'Doctorant') RETURNING id"
        )->fetchColumn();
    }

    private function activite(int $personnel, string $titre, string $date, string $type, string $statut): int
    {
        $requete = $this->pdo->prepare(
            'INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id)
             SELECT :personnel, :titre, :date, FALSE, :statut, id FROM type_activite WHERE code = :type RETURNING id'
        );
        $requete->execute(['personnel' => $personnel, 'titre' => $titre, 'date' => $date, 'statut' => $statut, 'type' => $type]);
        return (int) $requete->fetchColumn();
    }

    public function testLeResponsableVoitSonDepartementEtLesGroupesEnDessousSeulement(): void
    {
        $perimetre = perimetreResponsable($this->pdo, $this->responsable);

        self::assertSame([$this->departement, $this->groupeA, $this->groupeB], $perimetre);
        self::assertFalse(estResponsableDe($this->pdo, $this->responsable, $this->laboratoire));
        self::assertSame([], perimetreResponsable($this->pdo, $this->autre), 'pas de responsabilité : pas de tableau de bord');
    }

    public function testUneActivitePartageeEntreLesDeuxGroupesNEstCompteeQuUneFois(): void
    {
        $tableau = tableauDeBord($this->pdo, $this->departement, '2026-01-01', '2026-12-31', []);

        self::assertSame('Groupe', $tableau['libelle_lignes']);
        self::assertSame([2, 2], array_column($tableau['lignes'], 'total'), 'chaque groupe voit l\'article et l\'événement');
        self::assertSame(4, $tableau['somme']['total']);
        self::assertSame(2, $tableau['total']['total'], 'le brouillon ne compte pas, le reste une fois');
        self::assertSame(1, $tableau['total']['publications']);
        self::assertSame(1, $tableau['total']['rayonnement']);
        self::assertSame(2, $tableau['total']['effectif'], 'Ana compte une fois');
        self::assertCount(2, $tableau['activites_partagees']);
        self::assertSame(['Doctorant' => 2], $tableau['statuts']);
    }

    public function testUnPersonnelExcluEstRetireDesVolumes(): void
    {
        $tableau = tableauDeBord($this->pdo, $this->departement, '2026-01-01', '2026-12-31', [$this->ana]);

        self::assertSame(1, $tableau['total']['effectif']);
        self::assertSame(1, $tableau['total']['total'], 'il reste l\'événement de Ben');
        self::assertCount(2, $tableau['membres'], 'Ana reste dans la liste, décochée');
    }

    public function testLesReglagesSontRetrouvesALaVisiteSuivante(): void
    {
        $entites = entitesDuPerimetre($this->pdo, perimetreResponsable($this->pdo, $this->responsable));
        $reglages = [
            'entite_id' => $this->groupeB, 'debut' => '2026-01-01', 'fin' => '2026-06-30', 'tri' => 'total', 'sens' => 'DESC',
            'colonnes' => ['total', 'publications'], 'exclus' => [$this->ben],
        ];
        enregistrerReglages($this->pdo, $this->responsable, $reglages);

        self::assertSame($reglages, chargerReglages($this->pdo, $this->responsable, $entites));

        // Le responsable n'a plus ce groupe dans son périmètre : on revient au périmètre par défaut.
        $autresEntites = [['id' => $this->departement, 'nom' => 'Département test US-15', 'type_entite' => 'DEPARTEMENT', 'parent_id' => $this->laboratoire]];
        self::assertSame($this->departement, chargerReglages($this->pdo, $this->responsable, $autresEntites)['entite_id']);

        effacerReglages($this->pdo, $this->responsable);
        self::assertSame(reglagesParDefaut($entites), chargerReglages($this->pdo, $this->responsable, $entites));
    }
}
