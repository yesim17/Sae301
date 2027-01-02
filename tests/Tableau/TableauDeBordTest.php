<?php
// tests/Tableau/TableauDeBordTest.php
// calculs du tableau de bord sans base
// on donne directement des tableaux qui ressemblent aux lignes de la base

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/tableau.php';

final class TableauDeBordTest extends TestCase
{
    // labo 1 départements 2 et 3 et groupes 4 5 et 6
    private const ENTITES = [
        ['id' => 1, 'nom' => 'Laboratoire', 'type_entite' => 'LABORATOIRE', 'parent_id' => null],
        ['id' => 2, 'nom' => 'Informatique', 'type_entite' => 'DEPARTEMENT', 'parent_id' => 1],
        ['id' => 3, 'nom' => 'Automatique', 'type_entite' => 'DEPARTEMENT', 'parent_id' => 1],
        ['id' => 4, 'nom' => 'Systèmes', 'type_entite' => 'GROUPE', 'parent_id' => 2],
        ['id' => 5, 'nom' => 'Réseaux', 'type_entite' => 'GROUPE', 'parent_id' => 2],
        ['id' => 6, 'nom' => 'Commande', 'type_entite' => 'GROUPE', 'parent_id' => 3],
    ];

    // fabrique une ligne de rattachement comme celle de la base
    private static function rattachement(int $personnel, int $entite, string $debut, ?string $fin = null): array
    {
        return ['personnel_id' => $personnel, 'entite_id' => $entite, 'date_debut' => $debut, 'date_fin' => $fin,
                'prenom' => 'P' . $personnel, 'nom' => 'Nom' . $personnel, 'nom_usage' => null];
    }

    // fabrique une ligne de participation comme celle de la base
    private static function participation(int $activite, int $personnel, string $date, string $categorie = 'Publications'): array
    {
        return ['activite_id' => $activite, 'titre' => 'Activité ' . $activite, 'date_activite' => $date,
                'categorie' => $categorie, 'personnel_id' => $personnel];
    }

    // lignes du département Informatique sur 2026
    private static function lignesDuDepartement(): array
    {
        return lignesDuPerimetre(self::ENTITES[1], self::ENTITES, [], '2026-01-01', '2026-12-31', []);
    }

    // les lignes sont les entités en dessous ou les membres du groupe
    // vu du labo on a les départements et vu d'un groupe on a ses membres
    public function testLesLignesSontLesEntitesEnDessousOuLesMembresDuGroupe(): void
    {
        // vu du labo on a les deux départements
        $laboratoire = lignesDuPerimetre(self::ENTITES[0], self::ENTITES, [], '2026-01-01', '2026-12-31', []);
        self::assertSame(['Informatique', 'Automatique'], array_column($laboratoire, 'nom'));
        // Informatique compte avec ses deux groupes
        self::assertSame([2, 4, 5], $laboratoire[0]['entites'], 'un département compte avec ses groupes');

        // trois personnes dans Réseaux dont une partie avant 2026
        $rattachements = [self::rattachement(10, 5, '2025-09-01'), self::rattachement(11, 5, '2020-01-01', '2024-12-31'),
                          self::rattachement(12, 5, '2025-09-01')];
        // on regarde le groupe Réseaux en excluant 12
        $groupe = lignesDuPerimetre(self::ENTITES[4], self::ENTITES, $rattachements, '2026-01-01', '2026-12-31', [12]);
        // il reste seulement 10
        self::assertSame(['P10 Nom10'], array_column($groupe, 'nom'), 'ni le personnel parti avant la période, ni l\'exclu');
    }

    // une activité partagée entre deux groupes compte une fois au total
    // la somme des lignes peut être plus grande que le vrai total
    public function testUneActivitePartageeEntreDeuxGroupesNeCompteQuUneFoisAuTotal(): void
    {
        // 10 est dans les deux groupes et 11 dans Réseaux
        $rattachements = [self::rattachement(10, 4, '2025-09-01'), self::rattachement(10, 5, '2025-09-01'),
                          self::rattachement(11, 5, '2025-09-01')];
        // 10 a fait les activités 1 et 2 et 11 a fait les activités 2 et 3
        $participations = [self::participation(1, 10, '2026-02-10'), self::participation(2, 10, '2026-03-12', 'Rayonnement'),
                           self::participation(2, 11, '2026-03-12', 'Rayonnement'), self::participation(3, 11, '2026-05-01')];

        // on consolide le département Informatique
        $resultat = consoliderPerimetre(self::lignesDuDepartement(), $rattachements, $participations, '2026-01-01', '2026-12-31', []);

        // Systèmes a 2 activités et Réseaux en a 3
        self::assertSame([2, 3], array_column($resultat['lignes'], 'total'), 'Systèmes : 1 et 2 ; Réseaux : 1, 2 et 3');
        // la somme fait 5 mais le vrai total fait 3
        self::assertSame(5, $resultat['somme']['total']);
        self::assertSame(3, $resultat['total']['total'], 'chaque activité une seule fois');
        // deux publications et un rayonnement
        self::assertSame(2, $resultat['total']['publications']);
        self::assertSame(1, $resultat['total']['rayonnement']);
        // les activités 1 et 2 sont partagées entre les deux groupes
        self::assertSame([1, 2], array_column($resultat['activites_partagees'], 'id'));
        self::assertSame(['Systèmes', 'Réseaux'], $resultat['activites_partagees'][0]['lignes']);
        // la somme des effectifs fait 3 mais il y a 2 personnes
        self::assertSame(3, $resultat['somme']['effectif']);
        self::assertSame(2, $resultat['total']['effectif'], 'le membre des deux groupes est compté une fois');
        // et 10 est la personne partagée
        self::assertSame([10], $resultat['personnes_partagees']);
    }

    // une activité compte dans le groupe où était la personne ce jour là
    // on suit la personne dans le temps
    public function testUneActiviteCompteDansLeGroupeOuEtaitLaPersonneCeJourLa(): void
    {
        // 20 change de groupe et de département fin août 2025
        $rattachements = [self::rattachement(20, 5, '2023-09-01', '2025-08-31'), self::rattachement(20, 6, '2025-09-01')];
        // une publication en juin 2025 et un encadrement en 2026
        $participations = [self::participation(1, 20, '2025-06-12'), self::participation(2, 20, '2026-03-01', 'Encadrement doctoral')];
        // on regarde tout le labo sur 2025 et 2026
        $laboratoire = lignesDuPerimetre(self::ENTITES[0], self::ENTITES, [], '2025-01-01', '2026-12-31', []);

        // on consolide
        $resultat = consoliderPerimetre($laboratoire, $rattachements, $participations, '2025-01-01', '2026-12-31', []);

        // la publication reste à Informatique et l'encadrement va à Automatique
        self::assertSame(1, $resultat['lignes'][0]['publications'], 'la publication de juin 2025 reste à Informatique');
        self::assertSame(0, $resultat['lignes'][0]['encadrement']);
        self::assertSame(1, $resultat['lignes'][1]['encadrement'], 'l\'encadrement de 2026 est à Automatique');
        // deux activités au total et rien de partagé
        self::assertSame(2, $resultat['total']['total']);
        self::assertSame([], $resultat['activites_partagees']);
    }

    // une activité d'avant l'arrivée ne compte pas
    // 10 arrive dans le groupe le 1er mars 2026
    public function testUneActiviteDAvantLArriveeNEstPasComptee(): void
    {
        // rattachement au 1er mars avec une activité en février et une en avril
        $rattachements = [self::rattachement(10, 4, '2026-03-01')];
        $participations = [self::participation(1, 10, '2026-02-01'), self::participation(2, 10, '2026-04-01')];

        // on consolide et seule celle d'avril compte
        $resultat = consoliderPerimetre(self::lignesDuDepartement(), $rattachements, $participations, '2026-01-01', '2026-12-31', []);
        self::assertSame(1, $resultat['total']['total']);
    }

    // une personne exclue ne compte plus
    // mais une activité faite avec quelqu'un d'autre reste
    public function testUnPersonnelExcluNEstPlusCompte(): void
    {
        // 10 et 11 dans le même groupe avec une activité chacun et une ensemble
        $rattachements = [self::rattachement(10, 4, '2025-09-01'), self::rattachement(11, 4, '2025-09-01')];
        $participations = [self::participation(1, 10, '2026-02-10'), self::participation(2, 11, '2026-02-11'),
                           self::participation(3, 10, '2026-02-12'), self::participation(3, 11, '2026-02-12')];

        // on consolide en excluant 11
        $resultat = consoliderPerimetre(self::lignesDuDepartement(), $rattachements, $participations, '2026-01-01', '2026-12-31', [11]);

        // il reste une personne et deux activités
        self::assertSame(1, $resultat['total']['effectif']);
        self::assertSame(2, $resultat['total']['total'], 'l\'activité 3 reste comptée grâce à 10');
    }

    // un périmètre vide donne des zéros
    // aucune personne et aucune activité
    public function testUnPerimetreVideDonneDesIndicateursAZero(): void
    {
        // on consolide sans rien
        $resultat = consoliderPerimetre(self::lignesDuDepartement(), [], [], '2026-01-01', '2026-12-31', []);

        // tous les chiffres sont à zéro mais les groupes sont quand même affichés
        self::assertSame(chiffresAZero(), $resultat['total']);
        self::assertSame([0, 0], array_column($resultat['lignes'], 'total'), 'les groupes sont affichés, à zéro');
    }

    // deux rattachements qui se suivent font une seule période
    // la fin d'août et le début de septembre se touchent
    public function testDeuxRattachementsQuiSeSuiventNeFontQuUnePeriode(): void
    {
        // trois périodes dans le désordre dont deux qui se suivent
        $fusion = periodesFusionnees([
            ['debut' => '2025-09-01', 'fin' => null],
            ['debut' => '2023-09-01', 'fin' => '2025-08-31'],
            ['debut' => '2020-01-01', 'fin' => '2020-06-30'],
        ]);
        // elles sont triées et les deux qui se suivent sont collées
        self::assertSame([
            ['debut' => '2020-01-01', 'fin' => '2020-06-30'],
            ['debut' => '2023-09-01', 'fin' => null],
        ], $fusion);
    }

    // changer de groupe dans le périmètre n'est ni une entrée ni une sortie
    // on compte seulement les vraies arrivées et les vrais départs
    public function testUnChangementDeGroupeDansLePerimetreNEstNiEntreeNiSortie(): void
    {
        // 20 change de groupe puis 21 arrive en octobre et 22 part en mars
        $rattachements = [self::rattachement(20, 5, '2023-09-01', '2025-08-31'), self::rattachement(20, 6, '2025-09-01'),
                          self::rattachement(21, 4, '2025-10-01'), self::rattachement(22, 4, '2024-01-01', '2025-03-31')];

        // on calcule les mouvements de 2025
        $mouvements = mouvementsDuPerimetre($rattachements, '2025-01-01', '2025-12-31', '2026-12-07');

        // 21 est entré et 22 est sorti
        self::assertSame([21 => '2025-10-01'], $mouvements['entrees']);
        self::assertSame([22 => '2025-03-31'], $mouvements['sorties']);
        // 22 est aussi marqué parti du labo
        self::assertSame([22 => '2025-03-31'], $mouvements['partis'], 'un personnel parti est signalé « sorti »');

        // vu du groupe Réseaux seul 20 est bien sorti
        $reseaux = mouvementsDuPerimetre([$rattachements[0]], '2025-01-01', '2025-12-31', '2026-12-07');
        self::assertSame([20 => '2025-08-31'], $reseaux['sorties']);
    }

    // les lignes sont triées sur une colonne ou sur le nom
    // avec É rangé comme E et l'ordre alphabétique en cas d'égalité
    public function testLesLignesSontTrieesSurUneColonneOuSurLeNom(): void
    {
        // trois lignes dont deux à égalité
        $lignes = [['nom' => 'Réseaux', 'total' => 3], ['nom' => 'Automatique', 'total' => 3], ['nom' => 'Énergie', 'total' => 5]];

        // par nom
        self::assertSame(['Automatique', 'Énergie', 'Réseaux'], array_column(trierLignes($lignes, 'nom', 'ASC'), 'nom'),
            'É se range avec les E');
        // par total décroissant puis croissant
        self::assertSame(['Énergie', 'Automatique', 'Réseaux'], array_column(trierLignes($lignes, 'total', 'DESC'), 'nom'),
            'à égalité, ordre alphabétique');
        self::assertSame(['Automatique', 'Réseaux', 'Énergie'], array_column(trierLignes($lignes, 'total', 'ASC'), 'nom'));
    }

    // les colonnes choisies sont dans l'ordre demandé
    // une colonne inconnue est ignorée
    public function testLesColonnesChoisiesSontRangeesDansLOrdreDemande(): void
    {
        // on part des réglages par défaut
        $anciens = reglagesParDefaut([['id' => 2]]);
        // trois colonnes connues avec leur ordre et une inconnue
        $resultat = validerReglages([
            'debut' => '2026-01-01', 'fin' => '2026-06-30', 'entite' => 2,
            'colonnes' => ['total', 'effectif', 'publications', 'inconnue'],
            'ordre' => ['total' => '1', 'effectif' => '3', 'publications' => '2'],
            'tri' => 'publications', 'sens' => 'DESC',
        ], $anciens);

        // aucune erreur et les colonnes sont rangées selon l'ordre
        self::assertSame([], $resultat['erreurs']);
        self::assertSame(['total', 'publications', 'effectif'], $resultat['reglages']['colonnes']);
        // la période et le tri sont gardés
        self::assertSame(['2026-01-01', '2026-06-30', 'publications', 'DESC'], [
            $resultat['reglages']['debut'], $resultat['reglages']['fin'], $resultat['reglages']['tri'], $resultat['reglages']['sens'],
        ]);
    }

    // des réglages faux sont refusés
    // même si quelqu'un trafique le formulaire
    public function testDesReglagesIncorrectsSontRefuses(): void
    {
        // on part des réglages par défaut
        $anciens = reglagesParDefaut([['id' => 2]]);
        // période à l'envers puis aucune colonne puis un tri dangereux
        $resultat = validerReglages(['debut' => '2026-07-01', 'fin' => '2026-06-30', 'entite' => 2, 'colonnes' => [],
                                     'ordre' => [], 'tri' => 'DROP TABLE', 'sens' => 'n\'importe quoi'], $anciens);

        // erreurs sur la période et les colonnes
        self::assertArrayHasKey('periode', $resultat['erreurs']);
        self::assertArrayHasKey('colonnes', $resultat['erreurs']);
        // le tri et le sens reviennent aux valeurs par défaut
        self::assertSame('nom', $resultat['reglages']['tri'], 'un tri inconnu est ignoré');
        self::assertSame('ASC', $resultat['reglages']['sens']);
    }

    // les personnes décochées sont exclues et les autres exclusions restent
    // on mélange les anciennes exclusions et les cases décochées
    public function testLesPersonnelsDecochesSontExclusEtLesAutresExclusionsGardees(): void
    {
        // 30 était exclu ailleurs et seul 10 reste coché
        self::assertSame([11, 30], exclusApresChoix([30, 10], [10, 11], [10]));
    }
}
