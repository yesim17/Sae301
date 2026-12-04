<?php
// tests/Activite/GelCampagneTest.php
// US-14 : gel automatique des données d'une campagne clôturée et réouverture exceptionnelle tracée.
// Base SQLite en mémoire avec les tables utiles ; le blocage est fait en PHP (model/gel.php).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/activite.php';
require_once __DIR__ . '/../../model/gel.php';

final class GelCampagneTest extends TestCase
{
    // Campagne 1 : arrivée à échéance (2025) → gelée.
    // Campagne 2 : clôturée avant terme (est_actif = 0) sur une période future → gelée.
    // Campagne 3 : en cours → modifiable.
    private const DATE_ECHUE = '2025-06-15';
    private const DATE_CLOTUREE = '2030-03-10';
    private const DATE_EN_COURS = '2029-05-20';
    private const DATE_LIBRE = '2024-02-01';

    private function base(): PDO
    {
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $maintenant = fn () => date('Y-m-d H:i:s');
        if ($pdo instanceof \Pdo\Sqlite) {
            $pdo->createFunction('NOW', $maintenant);
        } else {
            $pdo->sqliteCreateFunction('NOW', $maintenant);
        }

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
                statut TEXT NOT NULL DEFAULT 'EN_ATTENTE', est_confirme INTEGER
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
            INSERT INTO personnel (id, nom, prenom) VALUES (1, 'Dupont', 'Jean'), (2, 'Martin', 'Sophie'), (3, 'Admin', 'Alice');
            INSERT INTO campagne (id, titre, date_debut, date_fin, est_actif) VALUES
                (1, 'Campagne 2025', '2025-01-01', '2025-12-31', 1),
                (2, 'Campagne 2030', '2030-01-01', '2030-12-31', 0),
                (3, 'Campagne 2029', '2029-01-01', '2029-12-31', 1);"
        );
        return $pdo;
    }

    private function activite(int $personnelId, string $date, array $participants = []): array
    {
        return [
            'personnel_id' => $personnelId, 'titre' => 'Projet ANR', 'description' => '', 'date_activite' => $date,
            'est_collective' => $participants !== [], 'type_activite_id' => null, 'structure_id' => null,
        ];
    }

    /** Insère directement une activité (et ses participants), sans passer par le contrôle du gel. */
    private function activiteExistante(PDO $pdo, int $personnelId, string $date, array $participants = []): int
    {
        $pdo->prepare('INSERT INTO activite (personnel_id, titre, date_activite) VALUES (?, ?, ?)')
            ->execute([$personnelId, 'Activité existante', $date]);
        $id = (int) $pdo->lastInsertId();
        foreach ($participants as $participantId) {
            $pdo->prepare('INSERT INTO activite_participant (activite_id, personnel_id, role) VALUES (?, ?, ?)')
                ->execute([$id, $participantId, 'Contributeur']);
        }
        return $id;
    }

    // ---------- Quand une période est-elle gelée ? ----------

    public function testUneCampagneArriveeAEcheanceOuClotureeGeleSaPeriode(): void
    {
        $pdo = $this->base();

        self::assertSame('Campagne 2025', campagneGelantLaPeriode($pdo, self::DATE_ECHUE, 1)['titre'] ?? null);
        self::assertSame('Campagne 2030', campagneGelantLaPeriode($pdo, self::DATE_CLOTUREE, 1)['titre'] ?? null);
    }

    public function testUneCampagneEnCoursOuUneDateHorsCampagneResteModifiable(): void
    {
        $pdo = $this->base();

        self::assertNull(campagneGelantLaPeriode($pdo, self::DATE_EN_COURS, 1));
        self::assertNull(campagneGelantLaPeriode($pdo, self::DATE_LIBRE, 1));
    }

    public function testLesBornesDeLaCampagneSontGeleesAussi(): void
    {
        $pdo = $this->base();

        self::assertNotNull(campagneGelantLaPeriode($pdo, '2025-01-01', 1));
        self::assertNotNull(campagneGelantLaPeriode($pdo, '2025-12-31', 1));
    }

    // ---------- Blocage des écritures ----------

    public function testDeclarerUneActiviteDansUnePeriodeGeleeEstRefuse(): void
    {
        $pdo = $this->base();

        try {
            creerActivite($pdo, $this->activite(1, self::DATE_ECHUE), [], 'Jean Dupont');
            self::fail('la déclaration aurait dû être refusée');
        } catch (PeriodeGeleeException $e) {
            self::assertStringContainsString('« Campagne 2025 »', $e->getMessage());
            self::assertStringContainsString('est gelée', $e->getMessage());
        }
        self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM activite')->fetchColumn());

        // Dans une campagne en cours, la déclaration passe.
        creerActivite($pdo, $this->activite(1, self::DATE_EN_COURS), [], 'Jean Dupont');
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM activite')->fetchColumn());
    }

    public function testSoumettreLaisseLesBrouillonsGelesEnBrouillon(): void
    {
        $pdo = $this->base();
        $gele = $this->activiteExistante($pdo, 1, self::DATE_ECHUE);
        $libre = $this->activiteExistante($pdo, 1, self::DATE_EN_COURS);

        self::assertSame(1, compterBrouillonsGeles($pdo, [$gele, $libre], 1));
        self::assertSame(1, soumettreActivites($pdo, [$gele, $libre], 1));

        $statuts = $pdo->query('SELECT id, statut FROM activite ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        self::assertSame(['brouillon', 'soumise'], [$statuts[$gele], $statuts[$libre]]);
    }

    public function testRepondreOuRetirerUneParticipationGeleeEstRefuse(): void
    {
        $pdo = $this->base();
        $activite = $this->activiteExistante($pdo, 1, self::DATE_ECHUE, [2]);
        $participation = (int) $pdo->query('SELECT id FROM activite_participant')->fetchColumn();

        foreach (['réponse' => fn () => repondreParticipation($pdo, $participation, 2, 'CONFIRME'),
                  'retrait' => fn () => retirerParticipant($pdo, $participation, 1)] as $action => $appel) {
            try {
                $appel();
                self::fail("$action accepté dans une période gelée");
            } catch (PeriodeGeleeException $e) {
                self::assertStringContainsString('est gelée', $e->getMessage());
            }
        }
        self::assertFalse($pdo->inTransaction(), 'aucune transaction ne doit rester ouverte');
        self::assertSame('EN_ATTENTE', $pdo->query('SELECT statut FROM activite_participant')->fetchColumn());
        self::assertSame($activite, (int) $pdo->query('SELECT activite_id FROM activite_participant')->fetchColumn());
    }

    // ---------- Réouverture exceptionnelle ----------

    public function testUneReouverturePourToutLeMondeDegeleLaPeriode(): void
    {
        $pdo = $this->base();

        self::assertNull(rouvrirCampagneGelee($pdo, 1, null, 'Erreur de saisie à corriger', 3));

        self::assertNull(campagneGelantLaPeriode($pdo, self::DATE_ECHUE, 1));
        self::assertNull(campagneGelantLaPeriode($pdo, self::DATE_ECHUE, 2));
        creerActivite($pdo, $this->activite(1, self::DATE_ECHUE), [], 'Jean Dupont');
    }

    public function testUneReouvertureCibleeNeDegeleQueLaPersonneVisee(): void
    {
        $pdo = $this->base();

        self::assertNull(rouvrirCampagneGelee($pdo, 1, 2, 'Publication oubliée', 3));

        self::assertNull(campagneGelantLaPeriode($pdo, self::DATE_ECHUE, 2), 'la personne visée peut modifier');
        self::assertNotNull(campagneGelantLaPeriode($pdo, self::DATE_ECHUE, 1), 'les autres restent gelés');
    }

    public function testUneReouvertureCibleeSurLeParticipantSuffitPourSaReponse(): void
    {
        $pdo = $this->base();
        $this->activiteExistante($pdo, 1, self::DATE_ECHUE, [2]);
        $participation = (int) $pdo->query('SELECT id FROM activite_participant')->fetchColumn();

        rouvrirCampagneGelee($pdo, 1, 2, 'Réponse en retard', 3);

        self::assertTrue(repondreParticipation($pdo, $participation, 2, 'CONFIRME'));
    }

    public function testGelerANouveauRefermeLaReouverture(): void
    {
        $pdo = $this->base();
        rouvrirCampagneGelee($pdo, 1, null, 'Correction', 3);
        $reouverture = (int) $pdo->query('SELECT id FROM campagne_reouverture')->fetchColumn();

        self::assertTrue(regelerReouverture($pdo, $reouverture, 3));

        self::assertNotNull(campagneGelantLaPeriode($pdo, self::DATE_ECHUE, 1), 'la période est de nouveau gelée');
        self::assertFalse(regelerReouverture($pdo, $reouverture, 3), 'déjà refermée');
        self::assertSame([], reouverturesActives($pdo));
        self::assertCount(1, historiqueReouvertures($pdo), "la réouverture reste dans l'historique");
    }

    public function testLaReouvertureEstRefuseeSansMotifOuSurUneCampagneNonGelee(): void
    {
        $pdo = $this->base();

        self::assertSame('Le motif est obligatoire : il est conservé dans le journal.', rouvrirCampagneGelee($pdo, 1, null, '   ', 3));
        self::assertSame("Cette campagne n'est pas gelée : il n'y a rien à rouvrir.", rouvrirCampagneGelee($pdo, 3, null, 'Motif', 3));
        self::assertSame("Cette campagne n'existe pas.", rouvrirCampagneGelee($pdo, 99, null, 'Motif', 3));
        self::assertSame("Cette personne n'existe pas ou son profil est désactivé.", rouvrirCampagneGelee($pdo, 1, 99, 'Motif', 3));
        self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM campagne_reouverture')->fetchColumn());
    }

    public function testUneCampagneDejaRouverteNeLEstPasDeuxFois(): void
    {
        $pdo = $this->base();
        rouvrirCampagneGelee($pdo, 1, 2, 'Pour Sophie', 3);

        self::assertSame('Cette campagne est déjà rouverte pour cette personne.', rouvrirCampagneGelee($pdo, 1, 2, 'Encore', 3));
        self::assertNull(rouvrirCampagneGelee($pdo, 1, null, 'Pour tous', 3));
        self::assertSame('Cette campagne est déjà rouverte pour tout le monde.', rouvrirCampagneGelee($pdo, 1, 1, 'Pour Jean', 3));
    }

    public function testChaqueReouvertureEstJournaliseeAvecAuteurDateEtMotif(): void
    {
        $pdo = $this->base();
        definirAuteurJournal(3);
        rouvrirCampagneGelee($pdo, 1, null, 'Erreur de saisie à corriger', 3);
        $reouverture = (int) $pdo->query('SELECT id FROM campagne_reouverture')->fetchColumn();
        regelerReouverture($pdo, $reouverture, 3);
        unset($GLOBALS['auteur_journal']);

        $lignes = $pdo->query("SELECT * FROM journal WHERE objet = 'campagne_reouverture' ORDER BY id")->fetchAll();
        self::assertSame(['CREATION', 'MODIFICATION'], array_column($lignes, 'action'));
        self::assertSame(3, (int) $lignes[0]['auteur_id']);
        self::assertNotEmpty($lignes[0]['date_action']);
        self::assertSame('Erreur de saisie à corriger', decoderValeurJournal($lignes[0]['valeur_nouvelle'])['motif']);
        self::assertNotNull(decoderValeurJournal($lignes[1]['valeur_nouvelle'])['ferme_le'], 'le nouveau gel est tracé');
    }
}
