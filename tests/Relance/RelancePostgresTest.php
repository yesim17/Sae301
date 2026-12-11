<?php
// tests/Relance/RelancePostgresTest.php
// US-22 sur la vraie base PostgreSQL (changelog 18-relances-parametrables.sql) :
// - les durées réglées dans l'application changent bien les personnes relancées ;
// - un appel à projets rappelle ses destinataires quand la date de retour approche, une seule fois,
//   jamais après la date de retour, jamais s'il est retiré, jamais à un compte désactivé ;
// - l'envoi automatique n'a pas d'expéditeur et ne repart pas avant la fin de la périodicité.
//
// Utilise la base de config/param.php. Si elle n'est pas joignable ou pas à jour, le test est ignoré.
// Le test crée ses propres personnes et remet la base dans son état à la fin (réglages, relances, alertes, journal).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/journal.php';
require_once __DIR__ . '/../../model/relance.php';

final class RelancePostgresTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $ana = 0;
    private int $ben = 0;
    private int $desactive = 0;
    private array $avantReglages = [];
    private int $maxRelance = 0;
    private int $maxNotification = 0;
    private int $maxJournal = 0;
    private int $maxAppel = 0;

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
        if ($this->pdo->query("SELECT to_regclass('reglage_relance')")->fetchColumn() === null) {
            self::markTestSkipped("Table reglage_relance absente : lancez d'abord « liquibase update ».");
        }
        $this->avantReglages = $this->pdo->query('SELECT * FROM reglage_relance WHERE id = 1')->fetch() ?: [];
        $this->maxRelance = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM relance')->fetchColumn();
        $this->maxNotification = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM notification')->fetchColumn();
        $this->maxJournal = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM journal')->fetchColumn();
        $this->maxAppel = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM appel_projets')->fetchColumn();

        $this->ana = $this->personnel('Ana', true);
        $this->ben = $this->personnel('Ben', true);
        $this->desactive = $this->personnel('Dora', false);
    }

    protected function tearDown(): void
    {
        if ($this->pdo === null) {
            return;
        }
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        $this->pdo->exec("DELETE FROM relance WHERE id > {$this->maxRelance}");
        $this->pdo->exec("DELETE FROM notification WHERE id > {$this->maxNotification}");
        $this->pdo->exec("DELETE FROM appel_projets WHERE id > {$this->maxAppel}");
        $this->pdo->exec("DELETE FROM journal WHERE id > {$this->maxJournal}");
        $this->pdo->exec("DELETE FROM activite WHERE personnel_id IN ({$this->ana}, {$this->ben}, {$this->desactive})");
        $this->pdo->exec("DELETE FROM personnel WHERE id IN ({$this->ana}, {$this->ben}, {$this->desactive})");
        if ($this->avantReglages) {
            $requete = $this->pdo->prepare(
                'UPDATE reglage_relance SET seuil_inactivite_jours = :s, fenetre_rappel_jours = :f, delai_entre_relances_jours = :d,
                        envoi_automatique = :e, periodicite_envoi_jours = :p, dernier_envoi_auto = :l WHERE id = 1'
            );
            $requete->bindValue('s', $this->avantReglages['seuil_inactivite_jours'], PDO::PARAM_INT);
            $requete->bindValue('f', $this->avantReglages['fenetre_rappel_jours'], PDO::PARAM_INT);
            $requete->bindValue('d', $this->avantReglages['delai_entre_relances_jours'], PDO::PARAM_INT);
            $requete->bindValue('e', (bool) $this->avantReglages['envoi_automatique'], PDO::PARAM_BOOL);
            $requete->bindValue('p', $this->avantReglages['periodicite_envoi_jours'], PDO::PARAM_INT);
            $requete->bindValue('l', $this->avantReglages['dernier_envoi_auto']);
            $requete->execute();
        }
    }

    private function personnel(string $prenom, bool $actif): int
    {
        $requete = $this->pdo->prepare(
            "INSERT INTO personnel (nom, prenom, statut, est_actif) VALUES ('Test US-22', :prenom, 'Doctorant', :actif) RETURNING id"
        );
        $requete->bindValue('prenom', $prenom);
        $requete->bindValue('actif', $actif, PDO::PARAM_BOOL);
        $requete->execute();
        return (int) $requete->fetchColumn();
    }

    /** Ajoute une activité créée il y a $jours jours. */
    private function activiteIlYa(int $personnel, int $jours): void
    {
        $requete = $this->pdo->prepare(
            "INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, cree_le)
             SELECT :personnel, 'Activité test US-22', CURRENT_DATE, FALSE, 'soumise', id, :cree_le
             FROM type_activite ORDER BY id LIMIT 1"
        );
        $requete->execute(['personnel' => $personnel, 'cree_le' => ilYa($jours)]);
    }

    private function reglages(array $changements = []): array
    {
        [$valeurs] = validerReglagesRelance(array_merge([
            'seuil_inactivite_jours' => '30', 'fenetre_rappel_jours' => '7',
            'delai_entre_relances_jours' => '7', 'periodicite_envoi_jours' => '7',
        ], $changements));
        return $valeurs;
    }

    private function identifiants(array $lignes): array
    {
        return array_map('intval', array_column($lignes, 'id'));
    }

    private function dansDixJours(): string
    {
        return date('Y-m-d', strtotime('+10 days'));
    }

    public function testLesReglagesParDefautSontLus(): void
    {
        $reglages = reglagesRelance($this->pdo);

        self::assertGreaterThanOrEqual(1, $reglages['seuil_inactivite_jours']);
        self::assertTrue(is_bool($reglages['envoi_automatique']));
    }

    public function testLaDureeDInactiviteReglee_ChangeLesPersonnesRelancees(): void
    {
        $this->activiteIlYa($this->ana, 10);   // activité il y a 10 jours
        $this->activiteIlYa($this->ben, 60);   // activité il y a 60 jours

        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '30']));
        $inactifs = $this->identifiantsInactifs();
        self::assertNotContains($this->ana, $inactifs, 'activité récente : pas de relance à 30 jours');
        self::assertContains($this->ben, $inactifs);

        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '5']));
        $inactifs = $this->identifiantsInactifs();
        self::assertContains($this->ana, $inactifs, 'avec un seuil de 5 jours, Ana est relancée');
        self::assertNotContains($this->desactive, $inactifs, 'un compte désactivé ne reçoit jamais de relance');

        self::assertSame(5, reglagesRelance($this->pdo)['seuil_inactivite_jours']);
    }

    private function identifiantsInactifs(): array
    {
        return $this->identifiants(personnelsInactifsARelancer($this->pdo));
    }

    public function testLaModificationDesReglagesEstDansLeJournal(): void
    {
        definirAuteurJournal($this->ana);
        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '12']));

        $requete = $this->pdo->prepare(
            "SELECT COUNT(*) FROM journal WHERE id > :max AND objet = 'reglage_relance' AND action = 'MODIFICATION' AND auteur_id = :auteur"
        );
        $requete->execute(['max' => $this->maxJournal, 'auteur' => $this->ana]);
        self::assertSame(1, (int) $requete->fetchColumn());
    }

    public function testUnAppelRappelSesDestinatairesActifsQuandLaDateApproche(): void
    {
        enregistrerReglagesRelance($this->pdo, $this->reglages(['fenetre_rappel_jours' => '15']));
        $appel = creerAppelProjets($this->pdo, 'Appel test US-22', $this->dansDixJours(), [$this->ana, $this->desactive], null);

        $rappels = rappelsAppelsProjetsARelancer($this->pdo);
        $destinataires = array_map('intval', array_column(array_filter($rappels, fn ($r) => (int) $r['appel_id'] === $appel), 'id'));
        self::assertSame([$this->ana], $destinataires, 'Ben n\'est pas concerné, le compte désactivé est ignoré');

        envoyerRappelsAppelsProjets($this->pdo, null);
        $requete = $this->pdo->prepare(
            "SELECT COUNT(*) FROM notification WHERE personnel_id = :p AND type_notification = 'RAPPEL_APPEL_PROJETS'"
        );
        $requete->execute(['p' => $this->ana]);
        self::assertSame(1, (int) $requete->fetchColumn());
        $requete->execute(['p' => $this->ben]);
        self::assertSame(0, (int) $requete->fetchColumn());
    }

    public function testLeRappelDUnAppelNeSeRepetePasEtNeVientPasAvantLaFenetre(): void
    {
        enregistrerReglagesRelance($this->pdo, $this->reglages(['fenetre_rappel_jours' => '5']));
        $appel = creerAppelProjets($this->pdo, 'Appel lointain', $this->dansDixJours(), [$this->ana], null);
        self::assertSame([], array_filter(rappelsAppelsProjetsARelancer($this->pdo), fn ($r) => (int) $r['appel_id'] === $appel),
            'la date de retour est dans 10 jours, la fenêtre est de 5');

        enregistrerReglagesRelance($this->pdo, $this->reglages(['fenetre_rappel_jours' => '15']));
        self::assertGreaterThanOrEqual(1, envoyerRappelsAppelsProjets($this->pdo, null));
        $apres = array_filter(rappelsAppelsProjetsARelancer($this->pdo), fn ($r) => (int) $r['appel_id'] === $appel);
        self::assertSame([], $apres, 'déjà rappelée : pas de deuxième rappel pour le même appel');
        self::assertFalse(
            envoyerRelance($this->pdo, $this->ana, 'RAPPEL_APPEL_PROJETS', null, 't', 'm', null, null, $appel),
            'même un envoi forcé est refusé'
        );
    }

    public function testPasDeRappelSiLaDateDeRetourEstPasseeOuSiLAppelEstRetire(): void
    {
        enregistrerReglagesRelance($this->pdo, $this->reglages(['fenetre_rappel_jours' => '15']));
        $passe = creerAppelProjets($this->pdo, 'Appel passé', date('Y-m-d'), [$this->ana], null);
        // La date de retour est repoussée dans le passé directement en base (la saisie refuse une date passée).
        $this->pdo->exec("UPDATE appel_projets SET date_retour = CURRENT_DATE - 1 WHERE id = $passe");
        $retire = creerAppelProjets($this->pdo, 'Appel retiré', $this->dansDixJours(), [$this->ben], null);

        self::assertTrue(retirerAppelProjets($this->pdo, $retire));
        self::assertFalse(retirerAppelProjets($this->pdo, $retire), 'déjà retiré');

        $appels = array_map('intval', array_column(rappelsAppelsProjetsARelancer($this->pdo), 'appel_id'));
        self::assertNotContains($passe, $appels);
        self::assertNotContains($retire, $appels);
        self::assertFalse(envoyerRelance($this->pdo, $this->ana, 'RAPPEL_APPEL_PROJETS', null, 't', 'm', null, null, $passe));
        self::assertFalse(envoyerRelance($this->pdo, $this->ben, 'RAPPEL_APPEL_PROJETS', null, 't', 'm', null, null, $retire));
    }

    public function testUnAppelEstCreeEtRetireAvecTraceDansLeJournal(): void
    {
        definirAuteurJournal($this->ana);
        $appel = creerAppelProjets($this->pdo, 'Appel journal', $this->dansDixJours(), [$this->ana, $this->ben], $this->ana);
        retirerAppelProjets($this->pdo, $appel);

        $requete = $this->pdo->prepare(
            "SELECT action FROM journal WHERE id > :max AND objet = 'appel_projets' AND objet_id = :appel ORDER BY id"
        );
        $requete->execute(['max' => $this->maxJournal, 'appel' => $appel]);
        self::assertSame(['CREATION', 'MODIFICATION'], $requete->fetchAll(PDO::FETCH_COLUMN));
        self::assertNotContains($appel, array_map('intval', array_column(appelsProjetsEnCours($this->pdo), 'id')));
    }

    public function testLEnvoiAutomatiqueNAPasDExpediteurEtNeRepartPasAvantLaPeriodicite(): void
    {
        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '5', 'periodicite_envoi_jours' => '7']));
        $this->activiteIlYa($this->ana, 20);

        // Désactivé : rien ne part.
        self::assertNull(lancerEnvoiAutomatique($this->pdo, '2026-12-10 08:00:00'));

        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '5', 'periodicite_envoi_jours' => '7', 'envoi_automatique' => '1']));
        $resultat = lancerEnvoiAutomatique($this->pdo, '2026-12-10 08:00:00');
        self::assertTrue(is_array($resultat));
        self::assertGreaterThanOrEqual(1, $resultat['inactivite']);

        $requete = $this->pdo->prepare("SELECT envoyee_par, type_relance FROM relance WHERE personnel_id = :p");
        $requete->execute(['p' => $this->ana]);
        $relance = $requete->fetch();
        self::assertNull($relance['envoyee_par'], 'envoi automatique : pas d\'expéditeur');
        self::assertSame('INACTIVITE', $relance['type_relance']);

        self::assertSame('2026-12-10 08:00:00', reglagesRelance($this->pdo)['dernier_envoi_auto']);
        self::assertNull(lancerEnvoiAutomatique($this->pdo, '2026-12-16 08:00:00'), 'la périodicité de 7 jours n\'est pas écoulée');
        self::assertNotNull(lancerEnvoiAutomatique($this->pdo, '2026-12-17 08:00:00'));
    }
}
