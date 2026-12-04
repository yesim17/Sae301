<?php
// tests/Activite/DoublonTest.php
// US-08 : détection des activités collectives en double et fusion réversible.
// Critères d'acceptation vérifiés :
// - une activité collective de titre, type et date similaires déclarée par un collègue est signalée,
//   et l'on peut quand même créer sa déclaration ;
// - en fusionnant, on devient participant de l'activité existante, sans enregistrement en double ;
// - l'annulation rétablit les deux activités, sauf si la période est gelée.
// Base SQLite en mémoire avec les tables utiles (même schéma que GelCampagneTest, plus les tables de fusion).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/doublon.php';

final class DoublonTest extends TestCase
{
    private const JEAN = 1;
    private const SOPHIE = 2;
    private const ALICE = 3;

    private const TYPE_PROJET = 10;
    private const TYPE_COLLOQUE = 11;

    // Campagne 1 (2025) arrivée à échéance : sa période est gelée. Campagne 3 (2029) en cours.
    private const DATE_GELEE = '2025-06-15';
    private const DATE_EN_COURS = '2029-05-20';
    private const DATE_LIBRE = '2024-02-01';

    protected function setUp(): void
    {
        unset($GLOBALS['auteur_journal']);
    }

    private function base(): PDO
    {
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            "CREATE TABLE personnel (
                id INTEGER PRIMARY KEY, nom TEXT NOT NULL, nom_usage TEXT, prenom TEXT NOT NULL,
                identifiant_scientifique TEXT, est_actif INTEGER NOT NULL DEFAULT 1
            );
            CREATE TABLE campagne (
                id INTEGER PRIMARY KEY, titre TEXT NOT NULL, date_debut TEXT NOT NULL, date_fin TEXT NOT NULL,
                est_actif INTEGER NOT NULL DEFAULT 1
            );
            CREATE TABLE campagne_reouverture (
                id INTEGER PRIMARY KEY, campagne_id INTEGER NOT NULL, personnel_cible_id INTEGER, motif TEXT NOT NULL,
                ouvert_par INTEGER, ouvert_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, ferme_par INTEGER, ferme_le TEXT
            );
            CREATE TABLE activite (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL, titre TEXT NOT NULL, description TEXT,
                date_activite TEXT NOT NULL, est_collective INTEGER, type_activite_id INTEGER, structure_id INTEGER,
                statut TEXT NOT NULL DEFAULT 'brouillon', mis_a_jour_le TEXT
            );
            CREATE TABLE activite_participant (
                id INTEGER PRIMARY KEY, activite_id INTEGER NOT NULL, personnel_id INTEGER NOT NULL, role TEXT,
                statut TEXT NOT NULL DEFAULT 'EN_ATTENTE', est_confirme INTEGER,
                UNIQUE (activite_id, personnel_id)
            );
            CREATE TABLE notification (
                id INTEGER PRIMARY KEY, personnel_id INTEGER, titre TEXT, message TEXT, type_notification TEXT,
                activite_participant_id INTEGER, est_lue INTEGER NOT NULL DEFAULT 0
            );
            CREATE TABLE journal (
                id INTEGER PRIMARY KEY, date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, auteur_id INTEGER,
                action TEXT NOT NULL, objet TEXT NOT NULL, objet_id INTEGER,
                valeur_precedente TEXT, valeur_nouvelle TEXT
            );
            CREATE TABLE fusion_activite (
                id INTEGER PRIMARY KEY, activite_id INTEGER NOT NULL, personnel_id INTEGER NOT NULL,
                titre TEXT NOT NULL, description TEXT, date_activite TEXT NOT NULL,
                type_activite_id INTEGER, structure_id INTEGER, role TEXT NOT NULL,
                fusionne_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, annule_le TEXT, activite_retablie_id INTEGER
            );
            CREATE TABLE fusion_participant (
                id INTEGER PRIMARY KEY, fusion_id INTEGER NOT NULL, personnel_id INTEGER NOT NULL, role TEXT NOT NULL
            );
            INSERT INTO personnel (id, nom, prenom) VALUES (1, 'Dupont', 'Jean'), (2, 'Martin', 'Sophie'), (3, 'Admin', 'Alice');
            INSERT INTO campagne (id, titre, date_debut, date_fin, est_actif) VALUES
                (1, 'Campagne 2025', '2025-01-01', '2025-12-31', 1),
                (3, 'Campagne 2029', '2029-01-01', '2029-12-31', 1);"
        );
        return $pdo;
    }

    /** Insère une activité collective existante, déclarée par $declarant, avec un co-participant confirmé. */
    private function activiteCollective(PDO $pdo, int $declarant, string $titre, string $date, int $type = self::TYPE_PROJET): int
    {
        $pdo->prepare(
            'INSERT INTO activite (personnel_id, titre, date_activite, est_collective, type_activite_id) VALUES (?, ?, ?, 1, ?)'
        )->execute([$declarant, $titre, $date, $type]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO activite_participant (activite_id, personnel_id, role, statut) VALUES (?, ?, 'Contributeur', 'CONFIRME')")
            ->execute([$id, self::ALICE]);
        return $id;
    }

    /** La déclaration de Jean, telle que le formulaire la transmet à fusionnerDeclaration(). */
    private function declaration(string $date = self::DATE_LIBRE): array
    {
        return [
            'titre' => 'projet ANR smartlab 2026', 'description' => 'Ma version', 'date_activite' => $date,
            'type_activite_id' => self::TYPE_PROJET, 'structure_id' => null,
        ];
    }

    private function compter(PDO $pdo, string $sql): int
    {
        return (int) $pdo->query($sql)->fetchColumn();
    }

    // ---------- La règle de détection ----------

    public function testLesMotsDuTitreSontEnMinusculesSansAccentsNiPonctuationNiPetitsMots(): void
    {
        self::assertSame(['seminaire', 'ecole', 'ete', '2026'], motsDuTitre("Séminaire de l'École d'été (2026)"));
        self::assertSame(['projet', 'anr'], motsDuTitre('Projet ANR pour le projet ANR'), 'chaque mot une seule fois');
    }

    public function testDeuxTitresSeRessemblentSiLaMoitieDesMotsSontCommuns(): void
    {
        self::assertTrue(titresSimilaires('Projet ANR SmartLab', 'projet ANR smartlab 2026'));
        self::assertTrue(titresSimilaires('Colloque Réseaux 2026', 'colloque reseaux'));
        self::assertFalse(titresSimilaires('Projet ANR SmartLab', 'Colloque des doctorants'));
        self::assertFalse(titresSimilaires('Projet ANR SmartLab Industrie Énergie', 'Projet européen'), '1 mot commun sur 5');
    }

    public function testDesTitresSansMotImportantDoiventEtreIdentiques(): void
    {
        self::assertTrue(titresSimilaires('IA', 'ia'));
        self::assertFalse(titresSimilaires('IA', 'ML'));
    }

    public function testOnTrouveUneActiviteDUnCollegueDeMemeTypeDeDateProcheEtDeTitreProche(): void
    {
        $pdo = $this->base();
        $attendue = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', '2024-02-20');
        $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', '2024-02-20', self::TYPE_COLLOQUE); // autre type
        $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', '2024-04-01');                     // 60 jours plus tard
        $this->activiteCollective($pdo, self::SOPHIE, 'Colloque des doctorants', '2024-02-01');                 // autre titre
        $this->activiteCollective($pdo, self::JEAN, 'Projet ANR SmartLab', '2024-02-01');                       // déclarée par Jean lui-même
        $pdo->exec("INSERT INTO activite (personnel_id, titre, date_activite, est_collective, type_activite_id)
                    VALUES (2, 'Projet ANR SmartLab', '2024-02-01', 0, 10)");                                  // individuelle

        $doublons = activitesCollectivesSimilaires($pdo, 'projet ANR smartlab 2026', self::TYPE_PROJET, self::DATE_LIBRE, self::JEAN);

        self::assertSame([$attendue], array_map('intval', array_column($doublons, 'id')));
        self::assertSame('Sophie Martin', nomComplet($doublons[0]));
        self::assertNull($doublons[0]['participation_id']);
    }

    public function testOnSignaleQueJeParticipeDejaAuDoublon(): void
    {
        $pdo = $this->base();
        $id = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', self::DATE_LIBRE);
        $pdo->exec("INSERT INTO activite_participant (activite_id, personnel_id, role) VALUES ($id, 1, 'Contributeur')");

        $doublons = activitesCollectivesSimilaires($pdo, 'Projet ANR SmartLab', self::TYPE_PROJET, self::DATE_LIBRE, self::JEAN);

        self::assertNotNull($doublons[0]['participation_id']);
        self::assertSame($doublons[0], doublonChoisi($doublons, $id));
        self::assertNull(doublonChoisi($doublons, $id + 100), 'une activité hors de la liste ne peut pas être choisie');
    }

    // ---------- La fusion ----------

    public function testFusionnerAjouteLeDeclarantCommeParticipantSansCreerDeDoublon(): void
    {
        $pdo = $this->base();
        $existante = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', '2024-02-20');
        definirAuteurJournal(self::JEAN);

        $fusion = fusionnerDeclaration($pdo, $existante, self::JEAN, $this->declaration(),
            [['personnel_id' => self::ALICE, 'role' => 'Co-responsable']], 'Co-responsable', 'Jean Dupont');

        // Toujours une seule activité en base : celle de Sophie. La déclaration de Jean n'est pas enregistrée en double.
        self::assertSame(1, $this->compter($pdo, 'SELECT COUNT(*) FROM activite'));
        $participation = $pdo->query("SELECT * FROM activite_participant WHERE activite_id = $existante AND personnel_id = 1")->fetch();
        self::assertSame('CONFIRME', $participation['statut'], 'il a déclaré l\'activité lui-même : pas besoin de confirmer');
        self::assertSame('Co-responsable', $participation['role']);
        // La déclaration et ses co-participants sont gardés pour pouvoir annuler.
        $ligne = $pdo->query("SELECT * FROM fusion_activite WHERE id = $fusion")->fetch();
        self::assertSame('Ma version', $ligne['description']);
        self::assertSame(1, $this->compter($pdo, "SELECT COUNT(*) FROM fusion_participant WHERE fusion_id = $fusion"));
        // Sophie, qui avait déclaré l'activité, est prévenue ; tout est au journal.
        self::assertSame(1, $this->compter($pdo, "SELECT COUNT(*) FROM notification WHERE personnel_id = 2 AND type_notification = 'FUSION'"));
        self::assertSame(1, $this->compter($pdo, "SELECT COUNT(*) FROM journal WHERE objet = 'fusion_activite' AND action = 'CREATION' AND auteur_id = 1"));
        self::assertSame($fusion, (int) fusionEnCours($pdo, $existante, self::JEAN)['id']);
    }

    public function testOnNePeutPasFusionnerDansUnePeriodeGelee(): void
    {
        $pdo = $this->base();
        $existante = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', self::DATE_GELEE);

        $this->expectException(PeriodeGeleeException::class);
        fusionnerDeclaration($pdo, $existante, self::JEAN, $this->declaration(self::DATE_GELEE), [], 'Contributeur', 'Jean Dupont');
    }

    // ---------- L'annulation ----------

    public function testAnnulerRetablitLesDeuxActivitesEtGardeLaTrace(): void
    {
        $pdo = $this->base();
        $existante = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', '2024-02-20');
        $fusion = fusionnerDeclaration($pdo, $existante, self::JEAN, $this->declaration(),
            [['personnel_id' => self::ALICE, 'role' => 'Co-responsable']], 'Contributeur', 'Jean Dupont');

        $retablie = annulerFusion($pdo, $fusion, self::JEAN, 'Jean Dupont');

        // Jean n'est plus participant de l'activité de Sophie, qui reste intacte.
        self::assertSame(0, $this->compter($pdo, "SELECT COUNT(*) FROM activite_participant WHERE activite_id = $existante AND personnel_id = 1"));
        self::assertSame('Projet ANR SmartLab', $pdo->query("SELECT titre FROM activite WHERE id = $existante")->fetchColumn());
        // Sa déclaration redevient une activité séparée, en brouillon, avec son co-participant (à confirmer).
        $activite = $pdo->query("SELECT * FROM activite WHERE id = $retablie")->fetch();
        self::assertSame(self::JEAN, (int) $activite['personnel_id']);
        self::assertSame('projet ANR smartlab 2026', $activite['titre']);
        self::assertSame('brouillon', $activite['statut']);
        self::assertSame('EN_ATTENTE', $pdo->query("SELECT statut FROM activite_participant WHERE activite_id = $retablie AND personnel_id = 3")->fetchColumn());
        // La fusion reste en base, marquée comme annulée.
        $ligne = $pdo->query("SELECT * FROM fusion_activite WHERE id = $fusion")->fetch();
        self::assertNotNull($ligne['annule_le']);
        self::assertSame($retablie, (int) $ligne['activite_retablie_id']);
        self::assertNull(fusionEnCours($pdo, $existante, self::JEAN));
        self::assertSame(1, $this->compter($pdo, "SELECT COUNT(*) FROM notification WHERE personnel_id = 2 AND titre = 'Fusion annulée'"));
    }

    public function testOnNAnnulePasDeuxFoisNiLaFusionDUnAutre(): void
    {
        $pdo = $this->base();
        $existante = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', '2024-02-20');
        $fusion = fusionnerDeclaration($pdo, $existante, self::JEAN, $this->declaration(), [], 'Contributeur', 'Jean Dupont');

        self::assertSame(0, annulerFusion($pdo, $fusion, self::SOPHIE, 'Sophie Martin'));
        self::assertGreaterThan(0, annulerFusion($pdo, $fusion, self::JEAN, 'Jean Dupont'));
        self::assertSame(0, annulerFusion($pdo, $fusion, self::JEAN, 'Jean Dupont'));
    }

    public function testLAnnulationEstBloqueeQuandLaPeriodeEstGeleeEtPossibleApresUneReouverture(): void
    {
        $pdo = $this->base();
        $existante = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', self::DATE_EN_COURS);
        $fusion = fusionnerDeclaration($pdo, $existante, self::JEAN, $this->declaration(self::DATE_EN_COURS), [], 'Contributeur', 'Jean Dupont');

        // La campagne 2029 est clôturée : la période est gelée, l'annulation est refusée.
        $pdo->exec('UPDATE campagne SET est_actif = 0 WHERE id = 3');
        self::assertSame('Campagne 2029', gelEmpechantAnnulation($pdo, fusionEnCours($pdo, $existante, self::JEAN))['titre']);
        try {
            annulerFusion($pdo, $fusion, self::JEAN, 'Jean Dupont');
            self::fail('L\'annulation aurait dû être refusée.');
        } catch (PeriodeGeleeException $e) {
            self::assertStringContainsString('Campagne 2029', $e->getMessage());
        }
        self::assertNotNull(fusionEnCours($pdo, $existante, self::JEAN), 'rien n\'a changé');

        // Après une réouverture exceptionnelle pour tout le monde, l'annulation redevient possible.
        $pdo->exec("INSERT INTO campagne_reouverture (campagne_id, motif) VALUES (3, 'Correction des doublons')");
        self::assertGreaterThan(0, annulerFusion($pdo, $fusion, self::JEAN, 'Jean Dupont'));
    }

    // ---------- Affichage ----------

    public function testLeFormulaireAfficheLAlerteAvecUnChoixParDoublon(): void
    {
        $pdo = $this->base();
        $libre = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', '2024-02-20');
        $dejaLa = $this->activiteCollective($pdo, self::ALICE, 'Projet ANR SmartLab', '2024-02-10');
        $pdo->exec("INSERT INTO activite_participant (activite_id, personnel_id, role) VALUES ($dejaLa, 1, 'Contributeur')");

        $html = $this->formulaire(activitesCollectivesSimilaires($pdo, 'Projet ANR SmartLab', self::TYPE_PROJET, self::DATE_LIBRE, self::JEAN));

        self::assertStringContainsString('id="alerte-doublon"', $html);
        self::assertStringContainsString('name="choix_doublon" value="' . $libre . '"', $html);
        self::assertStringNotContainsString('name="choix_doublon" value="' . $dejaLa . '"', $html);
        self::assertStringContainsString('vous y participez déjà', $html);
        self::assertStringContainsString('name="choix_doublon" value="creer"', $html, 'on peut toujours créer sa déclaration');
        self::assertStringNotContainsString('name="fusionner_avec"', $html, 'aucun bouton d\'envoi qui fusionnerait sur un appui sur Entrée');
    }

    public function testSansDoublonLeFormulaireNAffichePasDAlerte(): void
    {
        self::assertStringNotContainsString('alerte-doublon', $this->formulaire([]));
    }

    public function testLaPageDeLActiviteProposeDAnnulerLaFusionSaufSiLaPeriodeEstGelee(): void
    {
        $pdo = $this->base();
        $existante = $this->activiteCollective($pdo, self::SOPHIE, 'Projet ANR SmartLab', self::DATE_EN_COURS);
        fusionnerDeclaration($pdo, $existante, self::JEAN, $this->declaration(self::DATE_EN_COURS), [], 'Contributeur', 'Jean Dupont');
        $fusion = fusionEnCours($pdo, $existante, self::JEAN);

        $html = $this->detail($fusion, null);
        self::assertStringContainsString('>Annuler la fusion</button>', $html);

        $html = $this->detail($fusion, 'La période de la campagne « Campagne 2029 » est gelée.');
        self::assertStringNotContainsString('>Annuler la fusion</button>', $html);
        self::assertStringContainsString('Annulation impossible', $html);
    }

    private function formulaire(array $doublons): string
    {
        $_SESSION = [];
        $valeurs = [
            'mode' => 'collective', 'type_activite_id' => self::TYPE_PROJET, 'titre' => 'Projet ANR SmartLab',
            'date_activite' => self::DATE_LIBRE, 'description' => '', 'structure_id' => 0, 'specifiques' => [], 'participants' => [],
        ];
        $erreurs = [];
        $types = $structures = $collegues = [];
        $roleFusion = 'Contributeur';
        ob_start();
        require __DIR__ . '/../../views/activite/formulaire.php';
        return (string) ob_get_clean();
    }

    private function detail(?array $fusion, ?string $messageGelFusion): string
    {
        $_SESSION = [];
        $activite = [
            'id' => (int) $fusion['activite_id'], 'titre' => 'Projet ANR SmartLab', 'date_activite' => self::DATE_EN_COURS,
            'type_libelle' => 'Projet de recherche', 'est_collective' => true, 'statut' => 'soumise',
            'prenom' => 'Sophie', 'nom' => 'Martin', 'nom_usage' => null, 'structure_nom' => null, 'description' => null,
        ];
        $participants = $collegues = [];
        $peutModifierParticipants = false;
        $messageGel = null;
        ob_start();
        require __DIR__ . '/../../views/activite/detail.php';
        return (string) ob_get_clean();
    }
}
