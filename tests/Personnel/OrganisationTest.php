<?php
// tests/Personnel/OrganisationTest.php
// tests de l'organisation du labo et des rattachements
// base SQLite en mémoire
// le labo a deux départements et trois groupes dont un groupe inactif

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/organisation.php';
require_once __DIR__ . '/../../model/personnel.php';

final class OrganisationTest extends TestCase
{
    // id des entités et des personnes de la base de test
    private const LABO = 1;
    private const DEP_INFO = 2;
    private const DEP_AUTO = 3;
    private const GRP_IA = 4;
    private const GRP_RESEAUX = 5;
    private const GRP_INACTIF = 6;
    // Jean et Marie sont les deux personnes de test
    private const JEAN = 1;
    private const MARIE = 2;

    // avant chaque test on enlève l'auteur du journal
    protected function setUp(): void
    {
        // sinon un auteur laissé par un autre test fausserait le journal
        unset($GLOBALS['auteur_journal']);
    }

    // base SQLite avec ou sans l'organisation du labo
    // sans organisation sert à tester la création du tout premier labo
    private function base(bool $avecOrganisation = true): PDO
    {
        // base en mémoire qui disparaît à la fin du test
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        // les tables avec les mêmes contraintes CHECK que dans PostgreSQL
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
        // on ajoute le labo ses deux départements et ses trois groupes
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

    // valeurs d'une entité comme le formulaire les envoie
    private function entite(string $nom, string $type, int $parentId): array
    {
        return ['nom' => $nom, 'type_entite' => $type, 'parent_id' => $parentId];
    }

    // partie sur la hiérarchie

    // l'arbre range les groupes sous leur département et les départements sous le labo
    // chaque niveau est trié par nom
    public function testLArbreRangeLesGroupesSousLeurDepartementEtLesDepartementsSousLeLaboratoire(): void
    {
        // on construit l'arbre depuis la base de test
        $arbre = arbreOrganisation($this->base());

        // un seul labo tout en haut
        self::assertCount(1, $arbre, 'un seul laboratoire en haut de l\'arbre');
        self::assertSame('Laboratoire de recherche', $arbre[0]['nom']);
        // ses deux départements triés par nom
        $departements = array_column($arbre[0]['enfants'], 'nom');
        self::assertSame(['Département Automatique', 'Département Informatique'], $departements);
        // le département Informatique a ses deux groupes triés par nom
        $informatique = $arbre[0]['enfants'][1];
        self::assertSame(['Groupe Réseaux et sécurité', 'Groupe Systèmes intelligents'], array_column($informatique['enfants'], 'nom'));
    }

    // le labo se crée sans parent et une seule fois
    // il ne peut y avoir qu'un labo et il est tout en haut
    public function testLeLaboratoireSeCreeSansParentEtUneSeuleFois(): void
    {
        // dans une base vide on peut créer le labo
        $vide = $this->base(false);
        self::assertSame([], validerEntite($vide, $this->entite('Laboratoire', 'LABORATOIRE', 0)));

        // mais pas un deuxième quand il existe déjà
        $erreurs = validerEntite($this->base(), $this->entite('Deuxième labo', 'LABORATOIRE', 0));
        self::assertSame('Le laboratoire existe déjà : ajoutez un département ou un groupe.', $erreurs['type_entite'] ?? null);
    }

    // un département se place sous le labo
    // pas sous un groupe et pas sans parent
    public function testUnDepartementSePlaceSousLeLaboratoire(): void
    {
        // on part de la base de test
        $pdo = $this->base();

        // sous le labo c'est bon
        self::assertSame([], validerEntite($pdo, $this->entite('Département Mécanique', 'DEPARTEMENT', self::LABO)));
        // sous un groupe c'est refusé
        self::assertSame(
            'Un département se place directement sous le laboratoire.',
            validerEntite($pdo, $this->entite('Département Mécanique', 'DEPARTEMENT', self::GRP_IA))['parent_id'] ?? null
        );
        // sans parent aussi
        self::assertSame("Choisissez l'entité parente.", validerEntite($pdo, $this->entite('Sans parent', 'DEPARTEMENT', 0))['parent_id'] ?? null);
    }

    // un groupe se place sous un département actif
    // pas directement sous le labo
    public function testUnGroupeSePlaceSousUnDepartementActif(): void
    {
        // on part de la base de test
        $pdo = $this->base();

        // sous un département c'est bon
        self::assertSame([], validerEntite($pdo, $this->entite('Groupe Vision', 'GROUPE', self::DEP_INFO)));
        // sous le labo c'est refusé
        self::assertSame(
            'Un groupe se place sous un département.',
            validerEntite($pdo, $this->entite('Groupe Vision', 'GROUPE', self::LABO))['parent_id'] ?? null
        );
    }

    // le nom et le type sont obligatoires
    // un nom avec seulement des espaces ou un type inventé sont refusés
    public function testLeNomEtUnTypeConnuSontObligatoires(): void
    {
        // on part de la base de test
        $pdo = $this->base();

        // nom vide
        self::assertSame('Le nom est obligatoire.', validerEntite($pdo, $this->entite('   ', 'GROUPE', self::DEP_INFO))['nom'] ?? null);
        // type EQUIPE qui n'existe pas
        self::assertArrayHasKey('type_entite', validerEntite($pdo, $this->entite('Équipe', 'EQUIPE', self::DEP_INFO)));
    }

    // une entité créée apparaît dans l'arbre et dans le journal
    // avec Marie comme auteur de l'action
    public function testUneEntiteCreeeApparaitDansLArbreEtDansLeJournal(): void
    {
        // Marie fait l'action
        $pdo = $this->base();
        definirAuteurJournal(self::MARIE);

        // on crée un groupe avec des espaces autour du nom
        $id = creerEntite($pdo, '  Groupe Vision  ', 'GROUPE', self::DEP_INFO);

        // les espaces sont enlevés
        self::assertSame('Groupe Vision', trouverEntite($pdo, $id)['nom'], 'le nom est enregistré sans espaces autour');
        // le journal a une création faite par Marie
        $journal = $pdo->query("SELECT action, auteur_id FROM journal WHERE objet = 'entite'")->fetchAll();
        self::assertSame([['action' => 'CREATION', 'auteur_id' => self::MARIE]], array_map(
            fn ($l) => ['action' => $l['action'], 'auteur_id' => (int) $l['auteur_id']], $journal
        ));
    }

    // partie sur les rattachements

    // refusé sans groupe ou sans date de début
    // chaque champ manquant a son message
    public function testUnRattachementSansGroupeOuSansDateDeDebutEstRefuse(): void
    {
        // on part de la base de test
        $pdo = $this->base();

        // sans groupe et sans date on a deux erreurs
        $erreurs = validerRattachement($pdo, self::JEAN, 0, '');
        self::assertSame('Choisissez le groupe de rattachement.', $erreurs['entite_id'] ?? null);
        self::assertSame('La date de début est obligatoire.', $erreurs['date_debut'] ?? null);
        // une date qui n'existe pas est refusée aussi
        self::assertArrayHasKey('date_debut', validerRattachement($pdo, self::JEAN, self::GRP_IA, '2026-02-30'));
    }

    // on se rattache seulement à un groupe actif
    // pas un département pas le labo et pas un groupe inactif
    public function testOnNeSeRattacheQuAUnGroupeActif(): void
    {
        // on part de la base de test
        $pdo = $this->base();

        // on essaie chaque mauvaise cible et le message doit être le même
        foreach ([self::DEP_INFO, self::LABO, self::GRP_INACTIF] as $cible) {
            self::assertSame(
                'Un personnel se rattache à un groupe actif.',
                validerRattachement($pdo, self::JEAN, $cible, '2026-09-01')['entite_id'] ?? null,
                "l'entité $cible a été acceptée à tort"
            );
        }
    }

    // une personne peut être dans plusieurs groupes en même temps
    // par exemple le groupe IA et le groupe réseaux
    public function testUnPersonnelPeutEtreRattacheAPlusieursGroupesEnMemeTemps(): void
    {
        // Jean est déjà dans le groupe IA
        $pdo = $this->base();
        ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        // il peut aussi rejoindre le groupe réseaux
        self::assertSame([], validerRattachement($pdo, self::JEAN, self::GRP_RESEAUX, '2025-09-01'));
        ajouterRattachement($pdo, self::JEAN, self::GRP_RESEAUX, '2025-09-01');

        // il a deux rattachements en cours
        $enCours = rattachementsEnCours(rattachementsDuPersonnel($pdo, self::JEAN));
        self::assertCount(2, $enCours);
        // et on voit le département du groupe
        self::assertSame('Département Informatique', $enCours[0]['departement']);
    }

    // pas deux fois dans le même groupe en même temps
    // mais une autre personne peut le rejoindre
    public function testOnNeSeRattachePasDeuxFoisAuMemeGroupeEnMemeTemps(): void
    {
        // Jean est déjà dans le groupe IA
        $pdo = $this->base();
        ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        // il ne peut pas y être rajouté
        self::assertSame(
            'Ce personnel est déjà rattaché à ce groupe.',
            validerRattachement($pdo, self::JEAN, self::GRP_IA, '2026-01-01')['entite_id'] ?? null
        );
        // un autre personnel peut rejoindre ce groupe
        self::assertSame([], validerRattachement($pdo, self::MARIE, self::GRP_IA, '2026-01-01'));
    }

    // terminer un rattachement le garde dans l'historique
    // on met une date de fin au lieu de supprimer la ligne
    public function testTerminerUnRattachementLeGardeDansLHistorique(): void
    {
        // Jean est dans le groupe IA
        $pdo = $this->base();
        $id = ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        // on termine le rattachement fin juin 2026
        self::assertNull(terminerRattachement($pdo, $id, self::JEAN, '2026-06-30'));

        // la ligne est toujours là avec sa date de fin
        $tous = rattachementsDuPersonnel($pdo, self::JEAN);
        self::assertCount(1, $tous, 'la ligne n\'est jamais supprimée');
        self::assertSame('2026-06-30', $tous[0]['date_fin']);
        // et elle n'est plus en cours
        self::assertSame([], rattachementsEnCours($tous));
        // une fois terminé on peut revenir dans le groupe
        self::assertSame([], validerRattachement($pdo, self::JEAN, self::GRP_IA, '2026-09-01'));
    }

    // terminer est refusé sans date ou avec une date avant le début
    // chaque cas refusé a son message
    public function testTerminerEstRefuseSansDateOuAvecUneDateAvantLeDebut(): void
    {
        // Jean est dans le groupe IA depuis septembre 2025
        $pdo = $this->base();
        $id = ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        // sans date de fin
        self::assertSame('La date de fin est obligatoire et doit être une date valide.', terminerRattachement($pdo, $id, self::JEAN, ''));
        // date de fin avant le début
        self::assertSame(
            'La date de fin ne peut pas être avant le 01/09/2025, début du rattachement.',
            terminerRattachement($pdo, $id, self::JEAN, '2025-08-31')
        );
        // le rattachement de Jean n'est pas à Marie
        self::assertSame("Ce rattachement n'existe pas pour ce profil.", terminerRattachement($pdo, $id, self::MARIE, '2026-06-30'));

        // on le termine puis on essaie de le terminer encore
        terminerRattachement($pdo, $id, self::JEAN, '2026-06-30');
        self::assertSame('Ce rattachement est déjà terminé.', terminerRattachement($pdo, $id, self::JEAN, '2026-07-31'));
    }

    // chaque rattachement est dans le journal avec l'ancienne valeur
    // on garde l'ancienne valeur pour savoir ce qui a changé
    public function testChaqueRattachementEstJournaliseAvecLAncienneValeur(): void
    {
        // Marie rattache Jean puis termine le rattachement
        $pdo = $this->base();
        definirAuteurJournal(self::MARIE);
        $id = ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');
        terminerRattachement($pdo, $id, self::JEAN, '2026-06-30');

        // on lit les lignes du journal sur les rattachements
        $lignes = $pdo->query("SELECT * FROM journal WHERE objet = 'personnel_rattachement' ORDER BY id")->fetchAll();
        // une création puis une modification faite par Marie
        self::assertSame(['CREATION', 'MODIFICATION'], array_column($lignes, 'action'));
        self::assertSame(self::MARIE, (int) $lignes[1]['auteur_id']);
        // avant la fin n'existait pas et après c'est fin juin 2026
        self::assertNull(decoderValeurJournal($lignes[1]['valeur_precedente'])['date_fin'], 'valeur avant : en cours');
        self::assertSame('2026-06-30', decoderValeurJournal($lignes[1]['valeur_nouvelle'])['date_fin']);
    }

    // partie sur l'affichage des pages

    // la page organisation affiche l'organigramme
    // on affiche la vraie vue avec les données de la base de test
    public function testLaPageOrganisationAfficheLArbre(): void
    {
        // on prépare les variables que la vue attend comme le contrôleur
        $pdo = $this->base();
        $_SESSION = [];
        $arbre = arbreOrganisation($pdo);
        $responsables = responsablesParEntite($pdo);
        $parents = parentsPossibles($pdo);
        $valeurs = ['nom' => '', 'type_entite' => 'GROUPE', 'parent_id' => 0];
        $erreurs = [];

        // on capture le HTML que la vue affiche
        ob_start();
        require __DIR__ . '/../../views/organisation/index.php';
        $html = (string) ob_get_clean();

        // une case par entité avec son type et son nom
        self::assertStringContainsString('<div class="organigramme-case organigramme-laboratoire">', $html);
        self::assertStringContainsString('<span class="organigramme-type">Laboratoire</span>', $html);
        self::assertStringContainsString('<strong class="organigramme-nom">Laboratoire de recherche</strong>', $html);
        self::assertStringContainsString('<span class="organigramme-type">Groupe</span>', $html);
        self::assertStringContainsString('<strong class="organigramme-nom">Groupe Systèmes intelligents</strong>', $html);
        // un groupe inactif a une case en pointillés
        self::assertStringContainsString('<div class="organigramme-case organigramme-groupe organigramme-inactif">', $html);
        self::assertStringContainsString('<strong class="organigramme-nom">Ancien groupe</strong>', $html);
        self::assertStringContainsString('<em>(inactif)</em>', $html);
        // on propose le labo et les départements mais jamais un groupe
        self::assertSame(['Laboratoire de recherche', 'Département Automatique', 'Département Informatique'], array_column($parents, 'nom'));
        // et aucun groupe n'est proposé comme parent dans la page
        self::assertStringNotContainsString('Groupe : Groupe Systèmes intelligents', $html);
    }

    // la fiche du profil affiche les rattachements en cours et l'historique
    // Jean a quitté le groupe réseaux et il est maintenant dans le groupe IA
    public function testLaFicheDuProfilAfficheLesRattachementsEnCoursEtLHistorique(): void
    {
        // un rattachement terminé et un en cours pour Jean
        $pdo = $this->base();
        $termine = ajouterRattachement($pdo, self::JEAN, self::GRP_RESEAUX, '2023-09-01');
        terminerRattachement($pdo, $termine, self::JEAN, '2025-08-31');
        ajouterRattachement($pdo, self::JEAN, self::GRP_IA, '2025-09-01');

        // on prépare toutes les variables que la vue du profil attend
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

        // on capture le HTML que la vue affiche
        ob_start();
        require __DIR__ . '/../../views/personnel/formulaire.php';
        $html = (string) ob_get_clean();

        // un seul bouton terminer pour le rattachement en cours
        self::assertSame(1, substr_count($html, '>Terminer</button>'));
        // l'historique garde aussi le rattachement terminé
        self::assertStringContainsString('<td>31/08/2025</td>', $html);
        self::assertStringContainsString('<em>en cours</em>', $html);
        // le groupe montre son département et un groupe inactif n'est pas proposé
        self::assertStringContainsString('Département Informatique › Groupe Systèmes intelligents', $html);
        self::assertStringNotContainsString('Ancien groupe', $html);
    }
}
