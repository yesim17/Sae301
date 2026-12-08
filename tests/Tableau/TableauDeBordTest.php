<?php
// tests/Tableau/TableauDeBordTest.php
// US-15 : calculs du tableau de bord du responsable (tests unitaires, sans base de données).
// Règles vérifiées :
// - une activité partagée entre plusieurs lignes (groupes, départements) n'est comptée qu'une fois au total ;
// - une activité compte pour le groupe où son membre était rattaché le jour de l'activité (personnel parti) ;
// - changer de groupe à l'intérieur du périmètre n'est ni une entrée ni une sortie ;
// - un personnel exclu n'est plus compté, un périmètre vide donne des indicateurs à zéro ;
// - colonnes, ordre des colonnes et tri sont ceux choisis par le responsable.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/tableau.php';

final class TableauDeBordTest extends TestCase
{
    /** Laboratoire 1 > départements 2 et 3 > groupes 4 et 5 (département 2) et 6 (département 3). */
    private const ENTITES = [
        ['id' => 1, 'nom' => 'Laboratoire', 'type_entite' => 'LABORATOIRE', 'parent_id' => null],
        ['id' => 2, 'nom' => 'Informatique', 'type_entite' => 'DEPARTEMENT', 'parent_id' => 1],
        ['id' => 3, 'nom' => 'Automatique', 'type_entite' => 'DEPARTEMENT', 'parent_id' => 1],
        ['id' => 4, 'nom' => 'Systèmes', 'type_entite' => 'GROUPE', 'parent_id' => 2],
        ['id' => 5, 'nom' => 'Réseaux', 'type_entite' => 'GROUPE', 'parent_id' => 2],
        ['id' => 6, 'nom' => 'Commande', 'type_entite' => 'GROUPE', 'parent_id' => 3],
    ];

    private static function rattachement(int $personnel, int $entite, string $debut, ?string $fin = null): array
    {
        return ['personnel_id' => $personnel, 'entite_id' => $entite, 'date_debut' => $debut, 'date_fin' => $fin,
                'prenom' => 'P' . $personnel, 'nom' => 'Nom' . $personnel, 'nom_usage' => null];
    }

    private static function participation(int $activite, int $personnel, string $date, string $categorie = 'Publications'): array
    {
        return ['activite_id' => $activite, 'titre' => 'Activité ' . $activite, 'date_activite' => $date,
                'categorie' => $categorie, 'personnel_id' => $personnel];
    }

    /** Lignes du département Informatique : ses deux groupes. */
    private static function lignesDuDepartement(): array
    {
        return lignesDuPerimetre(self::ENTITES[1], self::ENTITES, [], '2026-01-01', '2026-12-31', []);
    }

    public function testLesLignesSontLesEntitesEnDessousOuLesMembresDuGroupe(): void
    {
        $laboratoire = lignesDuPerimetre(self::ENTITES[0], self::ENTITES, [], '2026-01-01', '2026-12-31', []);
        self::assertSame(['Informatique', 'Automatique'], array_column($laboratoire, 'nom'));
        self::assertSame([2, 4, 5], $laboratoire[0]['entites'], 'un département compte avec ses groupes');

        $rattachements = [self::rattachement(10, 5, '2025-09-01'), self::rattachement(11, 5, '2020-01-01', '2024-12-31'),
                          self::rattachement(12, 5, '2025-09-01')];
        $groupe = lignesDuPerimetre(self::ENTITES[4], self::ENTITES, $rattachements, '2026-01-01', '2026-12-31', [12]);
        self::assertSame(['P10 Nom10'], array_column($groupe, 'nom'), 'ni le personnel parti avant la période, ni l\'exclu');
    }

    public function testUneActivitePartageeEntreDeuxGroupesNeCompteQuUneFoisAuTotal(): void
    {
        // 10 est dans les deux groupes, 11 dans le groupe Réseaux. L'activité 1 est celle de 10 ;
        // l'activité 2 a pour membres 10 et 11 ; l'activité 3 est celle de 11.
        $rattachements = [self::rattachement(10, 4, '2025-09-01'), self::rattachement(10, 5, '2025-09-01'),
                          self::rattachement(11, 5, '2025-09-01')];
        $participations = [self::participation(1, 10, '2026-02-10'), self::participation(2, 10, '2026-03-12', 'Rayonnement'),
                           self::participation(2, 11, '2026-03-12', 'Rayonnement'), self::participation(3, 11, '2026-05-01')];

        $resultat = consoliderPerimetre(self::lignesDuDepartement(), $rattachements, $participations, '2026-01-01', '2026-12-31', []);

        self::assertSame([2, 3], array_column($resultat['lignes'], 'total'), 'Systèmes : 1 et 2 ; Réseaux : 1, 2 et 3');
        self::assertSame(5, $resultat['somme']['total']);
        self::assertSame(3, $resultat['total']['total'], 'chaque activité une seule fois');
        self::assertSame(2, $resultat['total']['publications']);
        self::assertSame(1, $resultat['total']['rayonnement']);
        self::assertSame([1, 2], array_column($resultat['activites_partagees'], 'id'));
        self::assertSame(['Systèmes', 'Réseaux'], $resultat['activites_partagees'][0]['lignes']);
        self::assertSame(3, $resultat['somme']['effectif']);
        self::assertSame(2, $resultat['total']['effectif'], 'le membre des deux groupes est compté une fois');
        self::assertSame([10], $resultat['personnes_partagees']);
    }

    public function testUneActiviteCompteDansLeGroupeOuEtaitLaPersonneCeJourLa(): void
    {
        // 20 était au groupe Réseaux jusqu'au 31/08/2025, puis au groupe Commande (autre département).
        $rattachements = [self::rattachement(20, 5, '2023-09-01', '2025-08-31'), self::rattachement(20, 6, '2025-09-01')];
        $participations = [self::participation(1, 20, '2025-06-12'), self::participation(2, 20, '2026-03-01', 'Encadrement doctoral')];
        $laboratoire = lignesDuPerimetre(self::ENTITES[0], self::ENTITES, [], '2025-01-01', '2026-12-31', []);

        $resultat = consoliderPerimetre($laboratoire, $rattachements, $participations, '2025-01-01', '2026-12-31', []);

        self::assertSame(1, $resultat['lignes'][0]['publications'], 'la publication de juin 2025 reste à Informatique');
        self::assertSame(0, $resultat['lignes'][0]['encadrement']);
        self::assertSame(1, $resultat['lignes'][1]['encadrement'], 'l\'encadrement de 2026 est à Automatique');
        self::assertSame(2, $resultat['total']['total']);
        self::assertSame([], $resultat['activites_partagees']);
    }

    public function testUneActiviteDAvantLArriveeNEstPasComptee(): void
    {
        $rattachements = [self::rattachement(10, 4, '2026-03-01')];
        $participations = [self::participation(1, 10, '2026-02-01'), self::participation(2, 10, '2026-04-01')];

        $resultat = consoliderPerimetre(self::lignesDuDepartement(), $rattachements, $participations, '2026-01-01', '2026-12-31', []);
        self::assertSame(1, $resultat['total']['total']);
    }

    public function testUnPersonnelExcluNEstPlusCompte(): void
    {
        $rattachements = [self::rattachement(10, 4, '2025-09-01'), self::rattachement(11, 4, '2025-09-01')];
        $participations = [self::participation(1, 10, '2026-02-10'), self::participation(2, 11, '2026-02-11'),
                           self::participation(3, 10, '2026-02-12'), self::participation(3, 11, '2026-02-12')];

        $resultat = consoliderPerimetre(self::lignesDuDepartement(), $rattachements, $participations, '2026-01-01', '2026-12-31', [11]);

        self::assertSame(1, $resultat['total']['effectif']);
        self::assertSame(2, $resultat['total']['total'], 'l\'activité 3 reste comptée grâce à 10');
    }

    public function testUnPerimetreVideDonneDesIndicateursAZero(): void
    {
        $resultat = consoliderPerimetre(self::lignesDuDepartement(), [], [], '2026-01-01', '2026-12-31', []);

        self::assertSame(chiffresAZero(), $resultat['total']);
        self::assertSame([0, 0], array_column($resultat['lignes'], 'total'), 'les groupes sont affichés, à zéro');
    }

    public function testDeuxRattachementsQuiSeSuiventNeFontQuUnePeriode(): void
    {
        $fusion = periodesFusionnees([
            ['debut' => '2025-09-01', 'fin' => null],
            ['debut' => '2023-09-01', 'fin' => '2025-08-31'],
            ['debut' => '2020-01-01', 'fin' => '2020-06-30'],
        ]);
        self::assertSame([
            ['debut' => '2020-01-01', 'fin' => '2020-06-30'],
            ['debut' => '2023-09-01', 'fin' => null],
        ], $fusion);
    }

    public function testUnChangementDeGroupeDansLePerimetreNEstNiEntreeNiSortie(): void
    {
        $rattachements = [self::rattachement(20, 5, '2023-09-01', '2025-08-31'), self::rattachement(20, 6, '2025-09-01'),
                          self::rattachement(21, 4, '2025-10-01'), self::rattachement(22, 4, '2024-01-01', '2025-03-31')];

        $mouvements = mouvementsDuPerimetre($rattachements, '2025-01-01', '2025-12-31', '2026-12-07');

        self::assertSame([21 => '2025-10-01'], $mouvements['entrees']);
        self::assertSame([22 => '2025-03-31'], $mouvements['sorties']);
        self::assertSame([22 => '2025-03-31'], $mouvements['partis'], 'un personnel parti est signalé « sorti »');

        // Vu du groupe Réseaux seul, 20 est bien sorti le 31/08/2025.
        $reseaux = mouvementsDuPerimetre([$rattachements[0]], '2025-01-01', '2025-12-31', '2026-12-07');
        self::assertSame([20 => '2025-08-31'], $reseaux['sorties']);
    }

    public function testLesLignesSontTrieesSurUneColonneOuSurLeNom(): void
    {
        $lignes = [['nom' => 'Réseaux', 'total' => 3], ['nom' => 'Automatique', 'total' => 3], ['nom' => 'Énergie', 'total' => 5]];

        self::assertSame(['Automatique', 'Énergie', 'Réseaux'], array_column(trierLignes($lignes, 'nom', 'ASC'), 'nom'),
            'É se range avec les E');
        self::assertSame(['Énergie', 'Automatique', 'Réseaux'], array_column(trierLignes($lignes, 'total', 'DESC'), 'nom'),
            'à égalité, ordre alphabétique');
        self::assertSame(['Automatique', 'Réseaux', 'Énergie'], array_column(trierLignes($lignes, 'total', 'ASC'), 'nom'));
    }

    public function testLesColonnesChoisiesSontRangeesDansLOrdreDemande(): void
    {
        $anciens = reglagesParDefaut([['id' => 2]]);
        $resultat = validerReglages([
            'debut' => '2026-01-01', 'fin' => '2026-06-30', 'entite' => 2,
            'colonnes' => ['total', 'effectif', 'publications', 'inconnue'],
            'ordre' => ['total' => '1', 'effectif' => '3', 'publications' => '2'],
            'tri' => 'publications', 'sens' => 'DESC',
        ], $anciens);

        self::assertSame([], $resultat['erreurs']);
        self::assertSame(['total', 'publications', 'effectif'], $resultat['reglages']['colonnes']);
        self::assertSame(['2026-01-01', '2026-06-30', 'publications', 'DESC'], [
            $resultat['reglages']['debut'], $resultat['reglages']['fin'], $resultat['reglages']['tri'], $resultat['reglages']['sens'],
        ]);
    }

    public function testDesReglagesIncorrectsSontRefuses(): void
    {
        $anciens = reglagesParDefaut([['id' => 2]]);
        $resultat = validerReglages(['debut' => '2026-07-01', 'fin' => '2026-06-30', 'entite' => 2, 'colonnes' => [],
                                     'ordre' => [], 'tri' => 'DROP TABLE', 'sens' => 'n\'importe quoi'], $anciens);

        self::assertArrayHasKey('periode', $resultat['erreurs']);
        self::assertArrayHasKey('colonnes', $resultat['erreurs']);
        self::assertSame('nom', $resultat['reglages']['tri'], 'un tri inconnu est ignoré');
        self::assertSame('ASC', $resultat['reglages']['sens']);
    }

    public function testLesPersonnelsDecochesSontExclusEtLesAutresExclusionsGardees(): void
    {
        // 30 était exclu dans un autre périmètre ; 10 et 11 sont affichés, seul 10 reste coché.
        self::assertSame([11, 30], exclusApresChoix([30, 10], [10, 11], [10]));
    }
}
