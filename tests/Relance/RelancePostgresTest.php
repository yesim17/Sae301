<?php
// tests/Relance/RelancePostgresTest.php
// relances sur la vraie base PostgreSQL
// le test est ignoré si la base n'est pas joignable et il remet tout comme avant à la fin
// on garde les réglages du labo au début et on les remet dans le tearDown

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/journal.php';
require_once __DIR__ . '/../../model/relance.php';

final class RelancePostgresTest extends TestCase
{
    private ?PDO $pdo = null;
    // les profils de test
    private int $ana = 0;
    private int $ben = 0;
    private int $desactive = 0;
    // les réglages d'avant le test pour les remettre à la fin
    private array $avantReglages = [];
    // plus grands id avant le test pour savoir ce qu'il a créé
    private int $maxRelance = 0;
    private int $maxNotification = 0;
    private int $maxJournal = 0;
    private int $maxAppel = 0;

    // avant chaque test on garde les réglages et les plus grands id puis on crée Ana Ben et Dora désactivée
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
        // sans la table des réglages c'est que liquibase n'a pas été lancé
        if ($this->pdo->query("SELECT to_regclass('reglage_relance')")->fetchColumn() === null) {
            self::markTestSkipped("Table reglage_relance absente : lancez d'abord « liquibase update ».");
        }
        // on garde les réglages actuels
        $this->avantReglages = $this->pdo->query('SELECT * FROM reglage_relance WHERE id = 1')->fetch() ?: [];
        // on note le plus grand id de chaque table que le test va remplir
        $this->maxRelance = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM relance')->fetchColumn();
        $this->maxNotification = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM notification')->fetchColumn();
        $this->maxJournal = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM journal')->fetchColumn();
        $this->maxAppel = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM appel_projets')->fetchColumn();

        // Ana et Ben sont actifs et Dora est désactivée
        $this->ana = $this->personnel('Ana', true);
        $this->ben = $this->personnel('Ben', true);
        $this->desactive = $this->personnel('Dora', false);
    }

    // après chaque test on supprime ce qu'il a créé et on remet les réglages
    protected function tearDown(): void
    {
        // si le test a été sauté il n'y a rien à nettoyer
        if ($this->pdo === null) {
            return;
        }
        // si un test a laissé une transaction ouverte on l'annule
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        // on supprime ce que le test a créé
        $this->pdo->exec("DELETE FROM relance WHERE id > {$this->maxRelance}");
        $this->pdo->exec("DELETE FROM notification WHERE id > {$this->maxNotification}");
        $this->pdo->exec("DELETE FROM appel_projets WHERE id > {$this->maxAppel}");
        $this->pdo->exec("DELETE FROM journal WHERE id > {$this->maxJournal}");
        // puis les activités et les profils de test
        $this->pdo->exec("DELETE FROM activite WHERE personnel_id IN ({$this->ana}, {$this->ben}, {$this->desactive})");
        $this->pdo->exec("DELETE FROM personnel WHERE id IN ({$this->ana}, {$this->ben}, {$this->desactive})");
        // on remet les réglages d'avant
        if ($this->avantReglages) {
            $requete = $this->pdo->prepare(
                'UPDATE reglage_relance SET seuil_inactivite_jours = :s, fenetre_rappel_jours = :f, delai_entre_relances_jours = :d,
                        envoi_automatique = :e, periodicite_envoi_jours = :p, dernier_envoi_auto = :l WHERE id = 1'
            );
            // chaque valeur avec son type pour PostgreSQL
            $requete->bindValue('s', $this->avantReglages['seuil_inactivite_jours'], PDO::PARAM_INT);
            $requete->bindValue('f', $this->avantReglages['fenetre_rappel_jours'], PDO::PARAM_INT);
            $requete->bindValue('d', $this->avantReglages['delai_entre_relances_jours'], PDO::PARAM_INT);
            $requete->bindValue('e', (bool) $this->avantReglages['envoi_automatique'], PDO::PARAM_BOOL);
            $requete->bindValue('p', $this->avantReglages['periodicite_envoi_jours'], PDO::PARAM_INT);
            $requete->bindValue('l', $this->avantReglages['dernier_envoi_auto']);
            $requete->execute();
        }
    }

    // crée un personnel de test actif ou pas et renvoie son id
    private function personnel(string $prenom, bool $actif): int
    {
        // le booléen est envoyé avec PARAM_BOOL pour PostgreSQL
        $requete = $this->pdo->prepare(
            "INSERT INTO personnel (nom, prenom, statut, est_actif) VALUES ('Test US-22', :prenom, 'Doctorant', :actif) RETURNING id"
        );
        $requete->bindValue('prenom', $prenom);
        $requete->bindValue('actif', $actif, PDO::PARAM_BOOL);
        $requete->execute();
        return (int) $requete->fetchColumn();
    }

    // ajoute une activité créée il y a ce nombre de jours
    private function activiteIlYa(int $personnel, int $jours): void
    {
        // on prend le premier type de la base
        $requete = $this->pdo->prepare(
            "INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, cree_le)
             SELECT :personnel, 'Activité test US-22', CURRENT_DATE, FALSE, 'soumise', id, :cree_le
             FROM type_activite ORDER BY id LIMIT 1"
        );
        $requete->execute(['personnel' => $personnel, 'cree_le' => ilYa($jours)]);
    }

    // réglages validés avec les changements du test
    private function reglages(array $changements = []): array
    {
        // on part de valeurs de base et on passe par la vraie validation
        [$valeurs] = validerReglagesRelance(array_merge([
            'seuil_inactivite_jours' => '30', 'fenetre_rappel_jours' => '7',
            'delai_entre_relances_jours' => '7', 'periodicite_envoi_jours' => '7',
        ], $changements));
        return $valeurs;
    }

    // renvoie les id des lignes
    private function identifiants(array $lignes): array
    {
        return array_map('intval', array_column($lignes, 'id'));
    }

    // renvoie la date dans 10 jours
    private function dansDixJours(): string
    {
        return date('Y-m-d', strtotime('+10 days'));
    }

    // les réglages par défaut sont lus
    // on lit les réglages de la base
    public function testLesReglagesParDefautSontLus(): void
    {
        $reglages = reglagesRelance($this->pdo);

        // la durée est au moins 1 jour et la case est un vrai booléen
        self::assertGreaterThanOrEqual(1, $reglages['seuil_inactivite_jours']);
        self::assertTrue(is_bool($reglages['envoi_automatique']));
    }

    // la durée d'inactivité réglée change les personnes relancées
    // on change le seuil et on regarde qui est relancé
    public function testLaDureeDInactiviteReglee_ChangeLesPersonnesRelancees(): void
    {
        // Ana a une activité récente et Ben une vieille
        $this->activiteIlYa($this->ana, 10);   // activité il y a 10 jours
        $this->activiteIlYa($this->ben, 60);   // activité il y a 60 jours

        // avec 30 jours seul Ben est relancé
        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '30']));
        $inactifs = $this->identifiantsInactifs();
        self::assertNotContains($this->ana, $inactifs, 'activité récente : pas de relance à 30 jours');
        self::assertContains($this->ben, $inactifs);

        // avec 5 jours Ana est relancée aussi mais jamais Dora qui est désactivée
        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '5']));
        $inactifs = $this->identifiantsInactifs();
        self::assertContains($this->ana, $inactifs, 'avec un seuil de 5 jours, Ana est relancée');
        self::assertNotContains($this->desactive, $inactifs, 'un compte désactivé ne reçoit jamais de relance');

        // le nouveau seuil est bien enregistré
        self::assertSame(5, reglagesRelance($this->pdo)['seuil_inactivite_jours']);
    }

    // renvoie les id des personnes qui seraient relancées
    private function identifiantsInactifs(): array
    {
        return $this->identifiants(personnelsInactifsARelancer($this->pdo));
    }

    // changer les réglages est noté dans le journal
    // avec Ana comme auteur
    public function testLaModificationDesReglagesEstDansLeJournal(): void
    {
        // Ana change le seuil
        definirAuteurJournal($this->ana);
        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '12']));

        // on compte les lignes du journal ajoutées par Ana sur les réglages
        $requete = $this->pdo->prepare(
            "SELECT COUNT(*) FROM journal WHERE id > :max AND objet = 'reglage_relance' AND action = 'MODIFICATION' AND auteur_id = :auteur"
        );
        $requete->execute(['max' => $this->maxJournal, 'auteur' => $this->ana]);
        // il y en a une
        self::assertSame(1, (int) $requete->fetchColumn());
    }

    // un appel rappelle ses destinataires actifs quand la date approche
    // Ben n'est pas destinataire et Dora est désactivée
    public function testUnAppelRappelSesDestinatairesActifsQuandLaDateApproche(): void
    {
        // l'appel est dans 10 jours et on rappelle 15 jours avant
        enregistrerReglagesRelance($this->pdo, $this->reglages(['fenetre_rappel_jours' => '15']));
        $appel = creerAppelProjets($this->pdo, 'Appel test US-22', $this->dansDixJours(), [$this->ana, $this->desactive], null);

        // on regarde qui doit être rappelé pour cet appel
        $rappels = rappelsAppelsProjetsARelancer($this->pdo);
        $destinataires = array_map('intval', array_column(array_filter($rappels, fn ($r) => (int) $r['appel_id'] === $appel), 'id'));
        // seulement Ana
        self::assertSame([$this->ana], $destinataires, 'Ben n\'est pas concerné, le compte désactivé est ignoré');

        // on envoie les rappels
        envoyerRappelsAppelsProjets($this->pdo, null);
        // Ana a une notification et Ben aucune
        $requete = $this->pdo->prepare(
            "SELECT COUNT(*) FROM notification WHERE personnel_id = :p AND type_notification = 'RAPPEL_APPEL_PROJETS'"
        );
        $requete->execute(['p' => $this->ana]);
        self::assertSame(1, (int) $requete->fetchColumn());
        $requete->execute(['p' => $this->ben]);
        self::assertSame(0, (int) $requete->fetchColumn());
    }

    // le rappel ne se répète pas et ne part pas trop tôt
    // on joue sur la fenêtre de rappel
    public function testLeRappelDUnAppelNeSeRepetePasEtNeVientPasAvantLaFenetre(): void
    {
        // avec 5 jours un appel dans 10 jours ne doit pas encore être rappelé
        enregistrerReglagesRelance($this->pdo, $this->reglages(['fenetre_rappel_jours' => '5']));
        $appel = creerAppelProjets($this->pdo, 'Appel lointain', $this->dansDixJours(), [$this->ana], null);
        self::assertSame([], array_filter(rappelsAppelsProjetsARelancer($this->pdo), fn ($r) => (int) $r['appel_id'] === $appel),
            'la date de retour est dans 10 jours, la fenêtre est de 5');

        // avec 15 jours le rappel part
        enregistrerReglagesRelance($this->pdo, $this->reglages(['fenetre_rappel_jours' => '15']));
        self::assertGreaterThanOrEqual(1, envoyerRappelsAppelsProjets($this->pdo, null));
        // puis il ne repart pas une deuxième fois
        $apres = array_filter(rappelsAppelsProjetsARelancer($this->pdo), fn ($r) => (int) $r['appel_id'] === $appel);
        self::assertSame([], $apres, 'déjà rappelée : pas de deuxième rappel pour le même appel');
        // même en forçant l'envoi
        self::assertFalse(
            envoyerRelance($this->pdo, $this->ana, 'RAPPEL_APPEL_PROJETS', null, 't', 'm', null, null, $appel),
            'même un envoi forcé est refusé'
        );
    }

    // pas de rappel si la date est passée ou si l'appel est retiré
    // deux appels qui ne doivent jamais donner de rappel
    public function testPasDeRappelSiLaDateDeRetourEstPasseeOuSiLAppelEstRetire(): void
    {
        // fenêtre de 15 jours
        enregistrerReglagesRelance($this->pdo, $this->reglages(['fenetre_rappel_jours' => '15']));
        $passe = creerAppelProjets($this->pdo, 'Appel passé', date('Y-m-d'), [$this->ana], null);
        // on met la date dans le passé direct en base
        $this->pdo->exec("UPDATE appel_projets SET date_retour = CURRENT_DATE - 1 WHERE id = $passe");
        // et un appel qui sera retiré
        $retire = creerAppelProjets($this->pdo, 'Appel retiré', $this->dansDixJours(), [$this->ben], null);

        // on le retire et on ne peut pas le retirer deux fois
        self::assertTrue(retirerAppelProjets($this->pdo, $retire));
        self::assertFalse(retirerAppelProjets($this->pdo, $retire), 'déjà retiré');

        // aucun des deux n'est dans les rappels à faire
        $appels = array_map('intval', array_column(rappelsAppelsProjetsARelancer($this->pdo), 'appel_id'));
        self::assertNotContains($passe, $appels);
        self::assertNotContains($retire, $appels);
        // et un envoi forcé est refusé pour les deux
        self::assertFalse(envoyerRelance($this->pdo, $this->ana, 'RAPPEL_APPEL_PROJETS', null, 't', 'm', null, null, $passe));
        self::assertFalse(envoyerRelance($this->pdo, $this->ben, 'RAPPEL_APPEL_PROJETS', null, 't', 'm', null, null, $retire));
    }

    // un appel est créé puis retiré avec une trace dans le journal
    // l'appel retiré ne fait plus partie des appels en cours
    public function testUnAppelEstCreeEtRetireAvecTraceDansLeJournal(): void
    {
        // avec Ana comme auteur
        definirAuteurJournal($this->ana);
        // on crée un appel pour Ana et Ben puis on le retire
        $appel = creerAppelProjets($this->pdo, 'Appel journal', $this->dansDixJours(), [$this->ana, $this->ben], $this->ana);
        retirerAppelProjets($this->pdo, $appel);

        // le journal a la création puis la modification de l'appel
        $requete = $this->pdo->prepare(
            "SELECT action FROM journal WHERE id > :max AND objet = 'appel_projets' AND objet_id = :appel ORDER BY id"
        );
        $requete->execute(['max' => $this->maxJournal, 'appel' => $appel]);
        self::assertSame(['CREATION', 'MODIFICATION'], $requete->fetchAll(PDO::FETCH_COLUMN));
        // et il n'est plus dans les appels en cours
        self::assertNotContains($appel, array_map('intval', array_column(appelsProjetsEnCours($this->pdo), 'id')));
    }

    // l'envoi automatique n'a pas d'expéditeur et ne repart pas trop tôt
    public function testLEnvoiAutomatiqueNAPasDExpediteurEtNeRepartPasAvantLaPeriodicite(): void
    // on teste l'envoi automatique à des dates précises
    {
        // seuil de 5 jours et Ana inactive depuis 20 jours
        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '5', 'periodicite_envoi_jours' => '7']));
        $this->activiteIlYa($this->ana, 20);

        // désactivé donc rien ne part
        self::assertNull(lancerEnvoiAutomatique($this->pdo, '2026-12-10 08:00:00'));

        // on coche l'envoi automatique et on lance
        enregistrerReglagesRelance($this->pdo, $this->reglages(['seuil_inactivite_jours' => '5', 'periodicite_envoi_jours' => '7', 'envoi_automatique' => '1']));
        $resultat = lancerEnvoiAutomatique($this->pdo, '2026-12-10 08:00:00');
        // au moins une relance d'inactivité est partie
        self::assertTrue(is_array($resultat));
        self::assertGreaterThanOrEqual(1, $resultat['inactivite']);

        // la relance d'Ana n'a pas d'expéditeur car c'est automatique
        $requete = $this->pdo->prepare("SELECT envoyee_par, type_relance FROM relance WHERE personnel_id = :p");
        $requete->execute(['p' => $this->ana]);
        $relance = $requete->fetch();
        self::assertNull($relance['envoyee_par'], 'envoi automatique : pas d\'expéditeur');
        self::assertSame('INACTIVITE', $relance['type_relance']);

        // la date du dernier envoi est gardée
        self::assertSame('2026-12-10 08:00:00', reglagesRelance($this->pdo)['dernier_envoi_auto']);
        // 6 jours après rien ne repart mais 7 jours après oui
        self::assertNull(lancerEnvoiAutomatique($this->pdo, '2026-12-16 08:00:00'), 'la périodicité de 7 jours n\'est pas écoulée');
        self::assertNotNull(lancerEnvoiAutomatique($this->pdo, '2026-12-17 08:00:00'));
    }
}
