<?php
// tests/Securite/JournalTest.php
// US-01 : journal des actions et des consultations, et gestionnaire RH privé du contenu scientifique
// sur la page détail d'une activité. Base SQLite en mémoire (voir SecuriteTestCase).
// Les déclencheurs PostgreSQL du journal sont testés à part, dans JournalPostgresTest.

declare(strict_types=1);

require_once __DIR__ . '/SecuriteTestCase.php';
require_once __DIR__ . '/../../model/journal.php';
require_once __DIR__ . '/../../model/activite.php';

final class JournalTest extends SecuriteTestCase
{
    /**
     * Base de SecuriteTestCase, complétée par les tables utiles ici.
     * Personnes : 1 = administrateur, 2 = gestionnaire RH, 3 = personnel, toutes dans la structure 1.
     * Activité 1 : activité collective déclarée par la personne 3 dans la structure 1.
     */
    private function base(): PDO
    {
        $pdo = $this->baseDeTest();
        $pdo->exec(
            "CREATE TABLE structure (id INTEGER PRIMARY KEY, code TEXT, nom TEXT);
            CREATE TABLE type_activite (id INTEGER PRIMARY KEY, code TEXT, libelle TEXT);
            CREATE TABLE activite (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL, titre TEXT NOT NULL, description TEXT,
                date_activite TEXT NOT NULL, est_collective INTEGER NOT NULL DEFAULT 0, statut TEXT,
                type_activite_id INTEGER, structure_id INTEGER
            );
            CREATE TABLE activite_participant (id INTEGER PRIMARY KEY, activite_id INTEGER, personnel_id INTEGER, role TEXT);
            CREATE TABLE journal (
                id INTEGER PRIMARY KEY, date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, auteur_id INTEGER,
                action TEXT NOT NULL, objet TEXT NOT NULL, objet_id INTEGER,
                valeur_precedente TEXT, valeur_nouvelle TEXT
            );
            INSERT INTO structure (id, code, nom) VALUES (1, 'LAB', 'Laboratoire');
            UPDATE personnel SET structure_id = 1;
            INSERT INTO activite (id, personnel_id, titre, description, date_activite, est_collective, statut, structure_id)
                VALUES (1, 3, 'Projet collaboratif', 'Résultats non publiés', '2026-10-01', 1, 'soumise', 1);
            INSERT INTO permission (id, code, libelle) VALUES (5, 'JOURNAL_VIEW', 'Consulter le journal des actions');
            INSERT INTO role_permission (role_id, permission_id) VALUES (1, 5), (2, 5);"
        );
        // (2, 5) simule une case « gestionnaire RH × journal » insérée directement en base : elle doit être ignorée.
        return $pdo;
    }

    // ---------- Gestionnaire RH et contenu scientifique ----------

    public function testLeGestionnaireRhNeVoitPasLActiviteDUnCollegue(): void
    {
        $pdo = $this->base();
        $rh = chargerUtilisateur($pdo, 2);

        self::assertNull(structureConsultable($rh));
        self::assertNull(trouverActiviteVisible($pdo, 1, 2, structureConsultable($rh)));
    }

    public function testUnPersonnelDeLaStructureVoitLActiviteCollective(): void
    {
        $pdo = $this->base();
        $admin = chargerUtilisateur($pdo, 1);

        self::assertSame(1, structureConsultable($admin));
        self::assertSame('Projet collaboratif', trouverActiviteVisible($pdo, 1, 1, structureConsultable($admin))['titre']);
    }

    public function testLeGestionnaireRhNObtientJamaisLeJournal(): void
    {
        $pdo = $this->base();

        self::assertTrue(caseInterdite('RESPONSABLE_RH', 'JOURNAL_VIEW'));
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 2);
        self::assertFalse(droitAccorde('JOURNAL_VIEW'), 'case RH × journal présente en base mais ignorée');
        self::assertStringContainsString("le gestionnaire RH n'a jamais accès", messageRefus($pdo, 'JOURNAL_VIEW'));

        $GLOBALS['moi'] = chargerUtilisateur($pdo, 1);
        self::assertTrue(droitAccorde('JOURNAL_VIEW'));
    }

    // ---------- Consultations et lecture du journal ----------

    public function testUneConsultationEstJournaliseeAvecSonAuteur(): void
    {
        $pdo = $this->base();
        journaliserConsultation($pdo, 1, 'activite', 1);

        $entrees = lireJournal($pdo, ['action' => '', 'objet' => '']);
        self::assertCount(1, $entrees);
        self::assertSame('CONSULTATION', $entrees[0]['action']);
        self::assertSame('activite', $entrees[0]['objet']);
        self::assertSame(1, (int) $entrees[0]['objet_id']);
        self::assertSame(1, (int) $entrees[0]['auteur_id']);
        self::assertNotNull($entrees[0]['prenom'], "le nom de l'auteur est retrouvé grâce à la jointure");
    }

    public function testLesFiltresDuJournalSAppliquent(): void
    {
        $pdo = $this->base();
        journaliserConsultation($pdo, 1, 'activite', 1);
        journaliserConsultation($pdo, 1, 'personnel', 3);
        $pdo->exec(
            "INSERT INTO journal (auteur_id, action, objet, objet_id, valeur_precedente, valeur_nouvelle)
             VALUES (1, 'MODIFICATION', 'personnel', 3, '{\"nom_usage\": null}', '{\"nom_usage\": \"Durand\"}')"
        );

        self::assertCount(3, lireJournal($pdo, ['action' => '', 'objet' => '']));
        self::assertCount(2, lireJournal($pdo, ['action' => '', 'objet' => 'personnel']));
        self::assertCount(1, lireJournal($pdo, ['action' => 'MODIFICATION', 'objet' => '']));
        // Un filtre inconnu est ignoré, sans erreur SQL.
        self::assertCount(3, lireJournal($pdo, ['action' => "x' OR 1=1 --", 'objet' => 'inconnu']));

        $modification = lireJournal($pdo, ['action' => 'MODIFICATION', 'objet' => ''])[0];
        self::assertSame(['nom_usage' => 'Durand'], $modification['valeur_nouvelle'], 'JSON décodé');
    }

    // ---------- Affichage des différences ----------

    public function testUneModificationNeMontreQueLesChampsChanges(): void
    {
        // mis_a_jour_le change aussi, mais c'est un champ technique : il n'est pas affiché.
        $differences = differencesJournal(
            ['id' => 3, 'nom' => 'Dupont', 'nom_usage' => null, 'statut' => 'Doctorant', 'mis_a_jour_le' => '2026-11-01'],
            ['id' => 3, 'nom' => 'Dupont', 'nom_usage' => 'Durand', 'statut' => 'Doctorant', 'mis_a_jour_le' => '2026-11-28']
        );

        self::assertSame(['nom_usage' => ['avant' => null, 'apres' => 'Durand']], $differences);
    }

    public function testUneCreationEtUneSuppressionMontrentTousLesChamps(): void
    {
        $creation = differencesJournal(null, ['id' => 7, 'titre' => 'Colloque']);
        self::assertSame(['avant' => null, 'apres' => 'Colloque'], $creation['titre']);

        $suppression = differencesJournal(['role_id' => 2, 'permission_id' => 4], null);
        self::assertSame(['avant' => 4, 'apres' => null], $suppression['permission_id']);
    }

    public function testLesValeursSontAfficheesSurUneLigneCourte(): void
    {
        self::assertSame('(vide)', texteValeurJournal(null));
        self::assertSame('oui', texteValeurJournal(true));
        self::assertSame('a b', texteValeurJournal("a\n  b"));
        self::assertSame(10, mb_strlen(texteValeurJournal(str_repeat('é', 50), 10), 'UTF-8'));
    }

    // ---------- Enregistrements qui ne touchent que ce qui change ----------

    public function testLaGrilleNeReecritPasLesCasesInchangees(): void
    {
        $pdo = $this->base();
        // rowid : numéro interne de la ligne. S'il ne change pas, la ligne n'a été ni supprimée ni recréée.
        $rowidAvant = $pdo->query('SELECT rowid FROM role_permission WHERE role_id = 1 AND permission_id = 1')->fetchColumn();

        // On garde (1,1) et (3,3), on retire tout le reste, on ajoute (3,1).
        enregistrerGrille($pdo, [[1, 1], [3, 3], [3, 1]]);

        $cases = $pdo->query('SELECT role_id || \'-\' || permission_id FROM role_permission ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['1-1', '3-1', '3-3'], $cases);
        $rowidApres = $pdo->query('SELECT rowid FROM role_permission WHERE role_id = 1 AND permission_id = 1')->fetchColumn();
        self::assertSame($rowidAvant, $rowidApres, 'case inchangée supprimée puis recréée');
    }

    public function testLesRolesDUnProfilNeSontPasReecritsSIlsNeChangentPas(): void
    {
        $pdo = $this->base();
        $rowidAvant = $pdo->query('SELECT rowid FROM personnel_role WHERE personnel_id = 3 AND role_id = 3')->fetchColumn();

        remplacerRoles($pdo, 3, [3, 1]);

        self::assertSame([1, 3], (function () use ($pdo) {
            $roles = rolesDuPersonnel($pdo, 3);
            sort($roles);
            return $roles;
        })());
        $rowidApres = $pdo->query('SELECT rowid FROM personnel_role WHERE personnel_id = 3 AND role_id = 3')->fetchColumn();
        self::assertSame($rowidAvant, $rowidApres, 'rôle inchangé supprimé puis recréé');

        remplacerRoles($pdo, 3, [1]);
        self::assertSame([1], rolesDuPersonnel($pdo, 3));
    }
}
