<?php
// tests/Personnel/OrganisationTest.php
// US-04 : organisation du laboratoire (laboratoire > départements > groupes)
// et rattachement des personnels à un ou plusieurs groupes, avec leurs dates.
// Base SQLite en mémoire, avec seulement les tables utiles à ces tests.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/organisation.php';
require_once __DIR__ . '/../../model/personnel.php';

final class OrganisationTest extends TestCase
{
    // Identifiants du jeu de test (voir base()).
    private const LABO = 1;
    private const DEP_INFO = 2;
    private const DEP_AUTO = 3;
    private const GRP_IA = 4;
    private const GRP_RESEAUX = 5;
    private const GRP_INACTIF = 6;
    private const JEAN = 1;
    private const MARIE = 2;

    protected function setUp(): void
    {
        unset($GLOBALS['auteur_journal']);
    }

    private function base(bool $avecOrganisation = true): PDO
    {
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            "CREATE TABLE personnel (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, prenom TEXT NOT NULL, nom_usage TEXT);
            CREATE TABLE entite (
                id INTEGER PRIMARY KEY, nom TEXT NOT NULL,
                type_entite TEXT NOT NULL CHECK (type_entite IN ('LABORATOIRE', 'DEPARTEMENT', 'GROUPE')),
                parent_id INTEGER, est_actif INTEGER NOT NULL DEFAULT 1,
                CHECK (type_entite = 'LABORATOIRE' OR parent_id IS NOT NULL)
            );
            CREATE TABLE personnel_rattachement (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL, entite_id INTEGER NOT NULL,
                date_debut TEXT NOT NULL, date_fin TEXT
            );
            CREATE TABLE responsabilite (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL, entite_id INTEGER NOT NULL,
                fonction TEXT NOT NULL, date_debut TEXT NOT NULL, date_fin TEXT
            );
            CREATE TABLE journal (
                id INTEGER PRIMARY KEY, date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, auteur_id INTEGER,
                action TEXT NOT NULL, objet TEXT NOT NULL, objet_id INTEGER,
                valeur_precedente TEXT, valeur_nouvelle TEXT
            );
            INSERT INTO personnel (id, nom, prenom) VALUES (1, 'Dupont', 'Jean'), (2, 'Leroy', 'Marie');"
        );
        if ($avecOrganisation) {
            $pdo->exec(
                "INSERT INTO entite (id, nom, type_entite, parent_id, est_actif) VALUES
                    (1, 'Laboratoire de recherche', 'LABORATOIRE', NULL, 1),
                    (2, 'Département Informatique', 'DEPARTEMENT', 1, 1),
                    (3, 'Département Automatique', 'DEPARTEMENT', 1, 1),
                    (4, 'Groupe Systèmes intelligents', 'GROUPE', 2, 1),
                    (5, 'Groupe Réseaux et sécurité', 'GROUPE', 2, 1),
                    (6, 'Ancien groupe', 'GROUPE', 3, 0);"
            );
        }
        return $pdo;
    }

    private function entite(string $nom, string $type, int $parentId): array
    {
        return ['nom' => $nom, 'type_entite' => $type, 'parent_id' => $parentId];
    }

    // ---------- La hiérarchie du laboratoire ----------

    public function testLArbreRangeLesGroupesSousLeurDepartementEtLesDepartementsSousLeLaboratoire(): void
    {
        $arbre = arbreOrganisation($this->base());

        self::assertCount(1, $arbre, 'un seul laboratoire en haut de l\'arbre');
        self::assertSame('Laboratoire de recherche', $arbre[0]['nom']);
        $departements = array_column($arbre[0]['enfants'], 'nom');
        self::assertSame(['Département Automatique', 'Département Informatique'], $departements);
        $informatique = $arbre[0]['enfants'][1];
        self::assertSame(['Groupe Réseaux et sécurité', 'Groupe Systèmes intelligents'], array_column($informatique['enfants'], 'nom'));
    }

    public function testLeLaboratoireSeCreeSansParentEtUneSeuleFois(): void
    {
        $vide = $this->base(false);
        self::assertSame([], validerEntite($vide, $this->entite('Laboratoire', 'LABORATOIRE', 0)));

        $erreurs = validerEntite($this->base(), $this->entite('Deuxième labo', 'LABORATOIRE', 0));
        self::assertSame('Le laboratoire existe déjà : ajoutez un département ou un groupe.', $erreurs['type_entite'] ?? null);
    }

    public function testUnDepartementSePlaceSousLeLaboratoire(): void
    {
        $pdo = $this->base();

        self::assertSame([], validerEntite($pdo, $this->entite('Département Mécanique', 'DEPARTEMENT', self::LABO)));
        self::assertSame(
            'Un département se place directement sous le laboratoire.',
            validerEntite($pdo, $this->entite('Département Mécanique', 'DEPARTEMENT', self::GRP_IA))['parent_id'] ?? null
        );
        self::assertSame("Choisissez l'entité parente.", validerEntite($pdo, $this->entite('Sans parent', 'DEPARTEMENT', 0))['parent_id'] ?? null);
    }

    public function testUnGroupeSePlaceSousUnDepartementActif(): void
    {
        $pdo = $this->base();

        self::assertSame([], validerEntite($pdo, $this->entite('Groupe Vision', 'GROUPE', self::DEP_INFO)));
        self::assertSame(
            'Un groupe se place sous un département.',
            validerEntite($pdo, $this->entite('Groupe Vision', 'GROUPE', self::LABO))['parent_id'] ?? null
        );
    }

    public function testLeNomEtUnTypeConnuSontObligatoires(): void
    {
        $pdo = $this->base();

        self::assertSame('Le nom est obligatoire.', validerEntite($pdo, $this->entite('   ', 'GROUPE', self::DEP_INFO))['nom'] ?? null);
        self::assertArrayHasKey('type_entite', validerEntite($pdo, $this->entite('Équipe', 'EQUIPE', self::DEP_INFO)));
    }

    public function testUneEntiteCreeeApparaitDansLArbreEtDansLeJournal(): void
    {
        $pdo = $this->base();
        definirAuteurJournal(self::MARIE);

        $id = creerEntite($pdo, '  Groupe Vision  ', 'GROUPE', self::DEP_INFO);

        self::assertSame('Groupe Vision', trouverEntite($pdo, $id)['nom'], 'le nom est enregistré sans espaces autour');
        $journal = $pdo->query("SELECT action, auteur_id FROM journal WHERE objet = 'entite'")->fetchAll();
        self::assertSame([['action' => 'CREATION', 'auteur_id' => self::MARIE]], array_map(
            fn ($l) => ['action' => $l['action'], 'auteur_id' => (int) $l['auteur_id']], $journal
        ));
    }

    // ---------- Les rattachements ----------

    public function testUnRattachementSansGroupeOuSansDateDeDebutEstRefuse(): void
    {
        $pdo = $this->base();

        $erreurs = validerRattachement($pdo, self::JEAN, 0, '');
        self::assertSame('Choisissez le groupe de rattachement.', $erreurs['entite_id'] ?? null);
        self::assertSame('La date de début est obligatoire.', $erreurs['date_debut'] ?? null);
        self::assertArrayHasKey('date_debut', validerRattachement($pdo, self::JEAN, self::GRP_IA, '2026-02-30'));
    }

    public function testOnNeSeRattacheQuAUnGroupeActif(): void
    {
        $pdo = $this->base();

        foreach ([self::DEP_INFO, self::LABO, self::GRP_INACTIF] as $cible) {
            self::assertSame(
                'Un personnel se rattache à un groupe actif.',
                validerRattachement($pdo, self::JEAN, $cible, '2026-09-01')['entite_id'] ?? null,
                "l'entité $cible a été acceptée à tort"
            );
        }
    }

    public function testUnPersonnelPeutEtreRattacheAPlusieursGroupesEnMemeTemps(): void
    {
        $pdo = $this->base();
        ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        self::assertSame([], validerRattachement($pdo, self::JEAN, self::GRP_RESEAUX, '2025-09-01'));
        ajouterRattachement($pdo, self::JEAN, self::GRP_RESEAUX, '2025-09-01');

        $enCours = rattachementsEnCours(rattachementsDuPersonnel($pdo, self::JEAN));
        self::assertCount(2, $enCours);
        self::assertSame('Département Informatique', $enCours[0]['departement']);
    }

    public function testOnNeSeRattachePasDeuxFoisAuMemeGroupeEnMemeTemps(): void
    {
        $pdo = $this->base();
        ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        self::assertSame(
            'Ce personnel est déjà rattaché à ce groupe.',
            validerRattachement($pdo, self::JEAN, self::GRP_IA, '2026-01-01')['entite_id'] ?? null
        );
        // Un autre personnel peut rejoindre ce groupe.
        self::assertSame([], validerRattachement($pdo, self::MARIE, self::GRP_IA, '2026-01-01'));
    }

    public function testTerminerUnRattachementLeGardeDansLHistorique(): void
    {
        $pdo = $this->base();
        $id = ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        self::assertNull(terminerRattachement($pdo, $id, self::JEAN, '2026-06-30'));

        $tous = rattachementsDuPersonnel($pdo, self::JEAN);
        self::assertCount(1, $tous, 'la ligne n\'est jamais supprimée');
        self::assertSame('2026-06-30', $tous[0]['date_fin']);
        self::assertSame([], rattachementsEnCours($tous));
        // Une fois terminé, on peut de nouveau rejoindre ce groupe.
        self::assertSame([], validerRattachement($pdo, self::JEAN, self::GRP_IA, '2026-09-01'));
    }

    public function testTerminerEstRefuseSansDateOuAvecUneDateAvantLeDebut(): void
    {
        $pdo = $this->base();
        $id = ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        self::assertSame('La date de fin est obligatoire et doit être une date valide.', terminerRattachement($pdo, $id, self::JEAN, ''));
        self::assertSame(
            'La date de fin ne peut pas être avant le 01/09/2025, début du rattachement.',
            terminerRattachement($pdo, $id, self::JEAN, '2025-08-31')
        );
        self::assertSame("Ce rattachement n'existe pas pour ce profil.", terminerRattachement($pdo, $id, self::MARIE, '2026-06-30'));

        terminerRattachement($pdo, $id, self::JEAN, '2026-06-30');
        self::assertSame('Ce rattachement est déjà terminé.', terminerRattachement($pdo, $id, self::JEAN, '2026-07-31'));
    }

    public function testChaqueRattachementEstJournaliseAvecLAncienneValeur(): void
    {
        $pdo = $this->base();
        definirAuteurJournal(self::MARIE);
        $id = ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');
        terminerRattachement($pdo, $id, self::JEAN, '2026-06-30');

        $lignes = $pdo->query("SELECT * FROM journal WHERE objet = 'personnel_rattachement' ORDER BY id")->fetchAll();
        self::assertSame(['CREATION', 'MODIFICATION'], array_column($lignes, 'action'));
        self::assertSame(self::MARIE, (int) $lignes[1]['auteur_id']);
        self::assertNull(decoderValeurJournal($lignes[1]['valeur_precedente'])['date_fin'], 'valeur avant : en cours');
        self::assertSame('2026-06-30', decoderValeurJournal($lignes[1]['valeur_nouvelle'])['date_fin']);
    }

    // ---------- Affichage ----------

    public function testLaPageOrganisationAfficheLArbre(): void
    {
        $pdo = $this->base();
        $_SESSION = [];
        $arbre = arbreOrganisation($pdo);
        $responsables = responsablesParEntite($pdo);
        $parents = parentsPossibles($pdo);
        $valeurs = ['nom' => '', 'type_entite' => 'GROUPE', 'parent_id' => 0];
        $erreurs = [];

        ob_start();
        require __DIR__ . '/../../views/organisation/index.php';
        $html = (string) ob_get_clean();

        self::assertStringContainsString('<strong>Laboratoire</strong> : Laboratoire de recherche', $html);
        self::assertStringContainsString('<strong>Groupe</strong> : Groupe Systèmes intelligents', $html);
        self::assertStringContainsString('Ancien groupe <em>(inactif)</em>', $html);
        // Parents proposés : le laboratoire et les deux départements, jamais un groupe.
        self::assertSame(['Laboratoire de recherche', 'Département Automatique', 'Département Informatique'], array_column($parents, 'nom'));
        self::assertStringNotContainsString('Groupe : Groupe Systèmes intelligents', $html);
    }

    public function testLaFicheDuProfilAfficheLesRattachementsEnCoursEtLHistorique(): void
    {
        $pdo = $this->base();
        $termine = ajouterRattachement($pdo, self::JEAN, self::GRP_RESEAUX, '2023-09-01');
        terminerRattachement($pdo, $termine, self::JEAN, '2025-08-31');
        ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        $_SESSION = [];
        $profil = ['id' => self::JEAN, 'est_actif' => true];
        $valeurs = ['nom' => 'Dupont', 'nom_usage' => '', 'prenom' => 'Jean', 'statut' => 'Maître de conférences',
                    'identifiant_scientifique' => '', 'structure_id' => 0, 'quotite' => '', 'date_effet_quotite' => ''];
        $erreurs = [];
        $statuts = ['Maître de conférences'];
        $structures = $roles = $rolesCoches = $historiqueStatuts = $historiqueNomsUsage = $historiqueQuotites = [];
        $gereRoles = false;
        $quotiteEnCours = null;
        $rattachements = rattachementsDuPersonnel($pdo, self::JEAN);
        $groupes = groupesActifs($pdo);
        $responsabilites = responsabilitesDuPersonnel($pdo, self::JEAN);
        $entitesResponsabilite = entitesPourResponsabilite(arbreOrganisation($pdo));

        ob_start();
        require __DIR__ . '/../../views/personnel/formulaire.php';
        $html = (string) ob_get_clean();

        // Un seul rattachement en cours a un bouton « Terminer ».
        self::assertSame(1, substr_count($html, '>Terminer</button>'));
        // L'historique garde aussi le rattachement terminé.
        self::assertStringContainsString('<td>31/08/2025</td>', $html);
        self::assertStringContainsString('<em>en cours</em>', $html);
        // Le choix du groupe montre aussi son département ; un groupe inactif n'est pas proposé.
        self::assertStringContainsString('Département Informatique › Groupe Systèmes intelligents', $html);
        self::assertStringNotContainsString('Ancien groupe', $html);
    }
}
