<?php
// tests/Comparaison/ComparaisonPerimetrePostgresTest.php
// US-17 : comparaison de périodes par niveau de l'organisation, sur la vraie base PostgreSQL.
// Critères vérifiés :
// - le niveau choisi (département) compte les activités de ses groupes, pas celles d'un autre département ;
// - choisir un groupe ne compte que ce groupe ;
// - une activité partagée entre deux personnes du département n'est comptée qu'une fois ;
// - les brouillons ne comptent pas, et une personne n'est comptée que pendant son rattachement ;
// - le périmètre d'un responsable est limité à ses entités (une personne sans responsabilité n'a rien).
//
// Le test crée ses propres entités et personnes et les efface à la fin. Ignoré si la base n'est pas joignable.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/tableau.php';
require_once __DIR__ . '/../../model/comparaison.php';

final class ComparaisonPerimetrePostgresTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $laboratoire = 0;
    private int $departement = 0;
    private int $autreDepartement = 0;
    private int $groupeA = 0;
    private int $groupeB = 0;
    private int $groupeAutre = 0;
    private int $responsable = 0;
    private int $ana = 0;
    private int $ben = 0;
    private int $otto = 0;
    private int $sansResponsabilite = 0;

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
        $this->laboratoire = (int) $this->pdo->query("SELECT id FROM entite WHERE type_entite = 'LABORATOIRE' ORDER BY id LIMIT 1")->fetchColumn();
        $this->departement = $this->entite('Département test US-17', 'DEPARTEMENT', $this->laboratoire);
        $this->autreDepartement = $this->entite('Autre département test US-17', 'DEPARTEMENT', $this->laboratoire);
        $this->groupeA = $this->entite('Groupe test A US-17', 'GROUPE', $this->departement);
        $this->groupeB = $this->entite('Groupe test B US-17', 'GROUPE', $this->departement);
        $this->groupeAutre = $this->entite('Groupe test autre US-17', 'GROUPE', $this->autreDepartement);

        $this->responsable = $this->personnel('Rita');
        $this->ana = $this->personnel('Ana');
        $this->ben = $this->personnel('Ben');
        $this->otto = $this->personnel('Otto');
        $this->sansResponsabilite = $this->personnel('Sam');
        $this->pdo->exec("INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut)
                          VALUES ({$this->responsable}, {$this->departement}, 'DIRECTION', '2025-01-01')");
        $this->rattacher($this->ana, $this->groupeA, '2025-09-01', null);
        $this->rattacher($this->ben, $this->groupeB, '2025-09-01', null);
        $this->rattacher($this->otto, $this->groupeAutre, '2025-09-01', null);

        // Période 2026 : un article d'Ana, un article d'Otto (autre département), un brouillon d'Ana,
        // un événement de Ben avec Ana confirmée (partagé entre les deux groupes du département).
        $this->activite($this->ana, 'Article Ana', '2026-02-01', 'PUBLI_ARTICLE', 'soumise');
        $this->activite($this->otto, 'Article Otto', '2026-02-02', 'PUBLI_ARTICLE', 'soumise');
        $this->activite($this->ana, 'Brouillon Ana', '2026-02-03', 'PUBLI_ARTICLE', 'brouillon');
        $evenement = $this->activite($this->ben, 'Événement Ben', '2026-03-01', 'ORG_EVENT', 'soumise');
        $this->pdo->exec("INSERT INTO activite_participant (activite_id, personnel_id, role, est_confirme, statut)
                          VALUES ($evenement, {$this->ana}, 'Co-organisatrice', TRUE, 'CONFIRME')");
        // Période 2025 : un article d'Ana avant son rattachement (elle n'était pas encore dans le groupe).
        $this->activite($this->ana, 'Article Ana avant', '2025-03-01', 'PUBLI_ARTICLE', 'soumise');
    }

    protected function tearDown(): void
    {
        if ($this->pdo === null || $this->departement === 0) {
            return;
        }
        $personnels = implode(',', [$this->responsable, $this->ana, $this->ben, $this->otto, $this->sansResponsabilite]);
        $this->pdo->exec("DELETE FROM activite WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM responsabilite WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM personnel_rattachement WHERE personnel_id IN ($personnels)");
        $this->pdo->exec("DELETE FROM personnel WHERE id IN ($personnels)");
        $this->pdo->exec("DELETE FROM entite WHERE id IN ({$this->groupeA}, {$this->groupeB}, {$this->groupeAutre})");
        $this->pdo->exec("DELETE FROM entite WHERE id IN ({$this->departement}, {$this->autreDepartement})");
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
            "INSERT INTO personnel (nom, prenom, statut) VALUES ('Test US-17', '$prenom', 'Doctorant') RETURNING id"
        )->fetchColumn();
    }

    private function rattacher(int $personnel, int $entite, string $debut, ?string $fin): void
    {
        $requete = $this->pdo->prepare(
            'INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut, date_fin) VALUES (:p, :e, :d, :f)'
        );
        $requete->execute(['p' => $personnel, 'e' => $entite, 'd' => $debut, 'f' => $fin]);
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

    /** Totaux par type, sous la forme [type => total]. */
    private function totaux(int $entite, string $debut, string $fin): array
    {
        $toutes = $this->pdo->query('SELECT id, nom, type_entite, parent_id FROM entite')->fetchAll();
        $ids = sousEntites($toutes, $entite);
        $res = [];
        foreach (agregerActivitesParTypePerimetre($this->pdo, $ids, $debut, $fin) as $ligne) {
            $res[$ligne['type']] = (int) $ligne['total'];
        }
        return $res;
    }

    public function testLeDepartementCompteSesGroupesEtPasUnAutreDepartement(): void
    {
        $totaux = $this->totaux($this->departement, '2026-01-01', '2026-12-31');

        self::assertSame(2, array_sum($totaux), "l'article d'Ana et l'événement de Ben : ni le brouillon ni l'article d'Otto");
    }

    public function testUneActivitePartageeNEstCompteeQuUneFois(): void
    {
        // L'événement de Ben compte Ana (groupe A) et Ben (groupe B) : une seule activité pour le département.
        $totaux = $this->totaux($this->departement, '2026-03-01', '2026-03-31');

        self::assertSame(1, array_sum($totaux));
    }

    public function testChoisirUnGroupeNeCompteQueCeGroupe(): void
    {
        $groupeA = $this->totaux($this->groupeA, '2026-01-01', '2026-12-31');
        $groupeB = $this->totaux($this->groupeB, '2026-01-01', '2026-12-31');

        self::assertSame(2, array_sum($groupeA), "Ana : son article et l'événement où elle est confirmée");
        self::assertSame(1, array_sum($groupeB), "Ben : l'événement");
    }

    public function testLeLaboratoireCompteTousSesDepartements(): void
    {
        $totaux = $this->totaux($this->laboratoire, '2026-02-01', '2026-02-28');

        self::assertGreaterThanOrEqual(2, array_sum($totaux), "au moins l'article d'Ana et celui d'Otto");
    }

    public function testUnePersonneNEstCompteeQuePendantSonRattachement(): void
    {
        // Ana est rattachée depuis septembre 2025 : son article de mars 2025 ne compte pas pour le groupe A.
        self::assertSame([], $this->totaux($this->groupeA, '2025-01-01', '2025-06-30'));
    }

    public function testLesDeuxPeriodesSontCompteesSeparement(): void
    {
        $a = $this->totaux($this->departement, '2025-01-01', '2025-12-31');
        $b = $this->totaux($this->departement, '2026-01-01', '2026-12-31');

        self::assertSame([], $a);
        self::assertSame(2, array_sum($b));
    }

    public function testLePerimetreDUnResponsableSeLimiteAuxSiennes(): void
    {
        $perimetre = perimetreResponsable($this->pdo, $this->responsable);

        self::assertEqualsCanonicalizing([$this->departement, $this->groupeA, $this->groupeB], $perimetre);
        self::assertNotContains($this->autreDepartement, $perimetre);
        self::assertNotContains($this->laboratoire, $perimetre);
        self::assertSame([], perimetreResponsable($this->pdo, $this->sansResponsabilite), 'pas de responsabilité : comparaison refusée');
    }

    public function testUnePeriodeSansDonneeDonneUneListeVide(): void
    {
        self::assertSame([], $this->totaux($this->groupeB, '2024-01-01', '2024-12-31'));
        self::assertSame([], agregerActivitesParTypePerimetre($this->pdo, [], '2026-01-01', '2026-12-31'));
    }
}
