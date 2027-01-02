<?php
// tests/Securite/JournalTest.php
// journal des actions et RH privé du contenu scientifique
// on ajoute à la base de sécurité une activité et la permission du journal

declare(strict_types=1);

require_once __DIR__ . '/SecuriteTestCase.php';
require_once __DIR__ . '/../../model/journal.php';
require_once __DIR__ . '/../../model/activite.php';

final class JournalTest extends SecuriteTestCase
{
    // base de SecuriteTestCase avec les tables en plus
    // 1 admin 2 gestionnaire RH 3 personnel
    // l'activité 1 est collective et déclarée par 3
    private function base(): PDO
    {
        // on part de la base de sécurité
        $pdo = $this->baseDeTest();
        // on ajoute une structure une activité collective de Jean et la permission JOURNAL_VIEW
        $pdo->exec(
            "CREATE TABLE structure (id INTEGER PRIMARY KEY, code TEXT, nom TEXT);
            CREATE TABLE type_activite (id INTEGER PRIMARY KEY, code TEXT, libelle TEXT);
            CREATE TABLE activite (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL, titre TEXT NOT NULL, description TEXT,
                date_activite TEXT NOT NULL, est_collective INTEGER NOT NULL DEFAULT 0, statut TEXT,
                type_activite_id INTEGER, structure_id INTEGER
            );
            CREATE TABLE activite_participant (id INTEGER PRIMARY KEY, activite_id INTEGER, personnel_id INTEGER, role TEXT);
            INSERT INTO structure (id, code, nom) VALUES (1, 'LAB', 'Laboratoire');
            UPDATE personnel SET structure_id = 1;
            INSERT INTO activite (id, personnel_id, titre, description, date_activite, est_collective, statut, structure_id)
                VALUES (1, 3, 'Projet collaboratif', 'Résultats non publiés', '2026-10-01', 1, 'soumise', 1);
            INSERT INTO permission (id, code, libelle) VALUES (5, 'JOURNAL_VIEW', 'Consulter le journal des actions');
            INSERT INTO role_permission (role_id, permission_id) VALUES (1, 5), (2, 5);"
        );
        // la case RH et journal ajoutée en base doit être ignorée
        return $pdo;
    }

    // partie sur le RH et le contenu scientifique

    // le RH ne voit pas l'activité d'un collègue
    // le RH n'a pas de structure à consulter
    public function testLeGestionnaireRhNeVoitPasLActiviteDUnCollegue(): void
    {
        // on charge Sophie la RH
        $pdo = $this->base();
        $rh = chargerUtilisateur($pdo, 2);

        // elle n'a aucune structure et l'activité 1 est cachée
        self::assertNull(structureConsultable($rh));
        self::assertNull(trouverActiviteVisible($pdo, 1, 2, structureConsultable($rh)));
    }

    // un personnel de la structure voit l'activité collective
    // Yesim est dans la même structure que l'activité
    public function testUnPersonnelDeLaStructureVoitLActiviteCollective(): void
    {
        // on charge Yesim
        $pdo = $this->base();
        $admin = chargerUtilisateur($pdo, 1);

        // elle a la structure 1 et voit l'activité
        self::assertSame(1, structureConsultable($admin));
        self::assertSame('Projet collaboratif', trouverActiviteVisible($pdo, 1, 1, structureConsultable($admin))['titre']);
    }

    // le RH n'a jamais le journal
    // même si la base donne le journal au rôle RH
    public function testLeGestionnaireRhNObtientJamaisLeJournal(): void
    {
        // on part de la base avec le journal
        $pdo = $this->base();

        // la case RH journal est interdite
        self::assertTrue(caseInterdite('RESPONSABLE_RH', 'JOURNAL_VIEW'));
        // Sophie n'a pas le droit et le message explique pourquoi
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 2);
        self::assertFalse(droitAccorde('JOURNAL_VIEW'), 'case RH × journal présente en base mais ignorée');
        self::assertStringContainsString("le gestionnaire RH n'a jamais accès", messageRefus($pdo, 'JOURNAL_VIEW'));

        // Yesim l'admin y a droit
        $GLOBALS['moi'] = chargerUtilisateur($pdo, 1);
        self::assertTrue(droitAccorde('JOURNAL_VIEW'));
    }

    // partie sur les consultations et la lecture du journal

    // une consultation est notée avec son auteur
    // quand on ouvre une fiche on garde une trace
    public function testUneConsultationEstJournaliseeAvecSonAuteur(): void
    {
        // Yesim consulte l'activité 1
        $pdo = $this->base();
        journaliserConsultation($pdo, 1, 'activite', 1);

        // on lit tout le journal
        $entrees = lireJournal($pdo, ['action' => '', 'objet' => '']);
        // une seule ligne de consultation avec l'objet et l'auteur
        self::assertCount(1, $entrees);
        self::assertSame('CONSULTATION', $entrees[0]['action']);
        self::assertSame('activite', $entrees[0]['objet']);
        self::assertSame(1, (int) $entrees[0]['objet_id']);
        self::assertSame(1, (int) $entrees[0]['auteur_id']);
        self::assertNotNull($entrees[0]['prenom'], "le nom de l'auteur est retrouvé grâce à la jointure");
    }

    // les filtres du journal marchent
    // par action et par objet
    public function testLesFiltresDuJournalSAppliquent(): void
    {
        // deux consultations et une modification
        $pdo = $this->base();
        journaliserConsultation($pdo, 1, 'activite', 1);
        journaliserConsultation($pdo, 1, 'personnel', 3);
        $pdo->exec(
            "INSERT INTO journal (auteur_id, action, objet, objet_id, valeur_precedente, valeur_nouvelle)
             VALUES (1, 'MODIFICATION', 'personnel', 3, '{\"nom_usage\": null}', '{\"nom_usage\": \"Durand\"}')"
        );

        // sans filtre on a tout
        self::assertCount(3, lireJournal($pdo, ['action' => '', 'objet' => '']));
        // par objet puis par action
        self::assertCount(2, lireJournal($pdo, ['action' => '', 'objet' => 'personnel']));
        self::assertCount(1, lireJournal($pdo, ['action' => 'MODIFICATION', 'objet' => '']));
        // un filtre inconnu est ignoré sans erreur SQL
        self::assertCount(3, lireJournal($pdo, ['action' => "x' OR 1=1 --", 'objet' => 'inconnu']));

        // le JSON de la modification est décodé en tableau
        $modification = lireJournal($pdo, ['action' => 'MODIFICATION', 'objet' => ''])[0];
        self::assertSame(['nom_usage' => 'Durand'], $modification['valeur_nouvelle'], 'JSON décodé');
    }

    // partie sur l'affichage des différences

    // une modification montre seulement les champs changés
    // on compare l'avant et l'après d'une ligne
    public function testUneModificationNeMontreQueLesChampsChanges(): void
    {
        // mis_a_jour_le est un champ technique donc pas affiché
        $differences = differencesJournal(
            ['id' => 3, 'nom' => 'Dupont', 'nom_usage' => null, 'statut' => 'Doctorant', 'mis_a_jour_le' => '2026-11-01'],
            ['id' => 3, 'nom' => 'Dupont', 'nom_usage' => 'Durand', 'statut' => 'Doctorant', 'mis_a_jour_le' => '2026-11-28']
        );

        // seul le nom d'usage a changé
        self::assertSame(['nom_usage' => ['avant' => null, 'apres' => 'Durand']], $differences);
    }

    // une création et une suppression montrent tous les champs
    // sans avant ou sans après tous les champs sortent
    public function testUneCreationEtUneSuppressionMontrentTousLesChamps(): void
    {
        // une création n'a pas d'avant
        $creation = differencesJournal(null, ['id' => 7, 'titre' => 'Colloque']);
        self::assertSame(['avant' => null, 'apres' => 'Colloque'], $creation['titre']);

        // une suppression n'a pas d'après
        $suppression = differencesJournal(['role_id' => 2, 'permission_id' => 4], null);
        self::assertSame(['avant' => 4, 'apres' => null], $suppression['permission_id']);
    }

    // les valeurs sont affichées sur une ligne courte
    // vide puis booléen puis retours à la ligne puis texte trop long
    public function testLesValeursSontAfficheesSurUneLigneCourte(): void
    {
        // null devient vide et true devient oui
        self::assertSame('(vide)', texteValeurJournal(null));
        self::assertSame('oui', texteValeurJournal(true));
        // les espaces et retours à la ligne deviennent une seule espace
        self::assertSame('a b', texteValeurJournal("a\n  b"));
        // un texte long est coupé à la taille demandée
        self::assertSame(10, mb_strlen(texteValeurJournal(str_repeat('é', 50), 10), 'UTF-8'));
    }

    // partie sur l'écriture du journal par le modèle

    // renvoie les lignes du journal pour une table avec le JSON décodé
    private function entrees(PDO $pdo, string $objet): array
    {
        $requete = $pdo->prepare('SELECT * FROM journal WHERE objet = :objet ORDER BY id');
        $requete->execute(['objet' => $objet]);
        $lignes = $requete->fetchAll();
        // on décode l'avant et l'après de chaque ligne
        foreach ($lignes as &$ligne) {
            $ligne['valeur_precedente'] = decoderValeurJournal($ligne['valeur_precedente']);
            $ligne['valeur_nouvelle'] = decoderValeurJournal($ligne['valeur_nouvelle']);
        }
        return $lignes;
    }

    // la grille est notée case par case
    // chaque case cochée ou décochée a sa ligne
    public function testLaGrilleEstJournaliseeCaseParCase(): void
    {
        // on compte les cases avant et Yesim est l'auteur
        $pdo = $this->base();
        $casesAvant = (int) $pdo->query('SELECT COUNT(*) FROM role_permission')->fetchColumn();
        definirAuteurJournal(1);

        // on garde 1 1 et 3 3 on enlève le reste et on ajoute 3 1
        enregistrerGrille($pdo, [[1, 1], [3, 3], [3, 1]]);

        // on compte les lignes par action
        $entrees = $this->entrees($pdo, 'role_permission');
        $actions = array_count_values(array_column($entrees, 'action'));
        // une suppression par case enlevée et une création pour la nouvelle
        self::assertSame($casesAvant - 2, $actions['SUPPRESSION'], 'une entrée par case décochée');
        self::assertSame(1, $actions['CREATION'], 'une entrée pour la case ajoutée');
        self::assertArrayNotHasKey('MODIFICATION', $actions);

        // la dernière ligne est la case ajoutée par Yesim
        $creation = $entrees[count($entrees) - 1];
        self::assertSame(['role_id' => 3, 'permission_id' => 1], $creation['valeur_nouvelle']);
        self::assertNull($creation['valeur_precedente']);
        self::assertSame(1, (int) $creation['auteur_id']);
    }

    // une délégation est notée de sa création à sa révocation
    // création puis révocation
    public function testUneDelegationEstJournaliseeDeSaCreationASaRevocation(): void
    {
        // Yesim délègue son rôle à Jean pour 2026
        $pdo = $this->base();
        definirAuteurJournal(1);
        creerDelegation($pdo, 1, 3, 1, '2026-01-01', '2026-12-31');
        $id = (int) $pdo->query('SELECT MAX(id) FROM delegation_droit')->fetchColumn();

        // elle révoque la délégation
        self::assertTrue(revoquerDelegation($pdo, $id, 1));

        // le journal a la création puis la modification avec est_actif qui passe de 1 à 0
        $entrees = $this->entrees($pdo, 'delegation_droit');
        self::assertSame(['CREATION', 'MODIFICATION'], array_column($entrees, 'action'));
        self::assertSame($id, (int) $entrees[1]['objet_id']);
        self::assertSame(1, (int) $entrees[1]['valeur_precedente']['est_actif'], 'valeur avant la révocation');
        self::assertSame(0, (int) $entrees[1]['valeur_nouvelle']['est_actif'], 'valeur après la révocation');
    }

    // une révocation automatique n'a pas d'auteur
    // c'est le système qui la fait donc personne n'est auteur
    public function testUneRevocationAutomatiqueNAPasDAuteur(): void
    {
        // pas d'auteur et une délégation finie en 2020
        $pdo = $this->base();
        definirAuteurJournal(null);
        creerDelegation($pdo, 1, 3, 1, '2020-01-01', '2020-12-31');

        // on lance le retrait des délégations finies
        revoquerDelegationsEchues($pdo);

        // la modification est notée sans auteur
        $entrees = $this->entrees($pdo, 'delegation_droit');
        self::assertSame('MODIFICATION', $entrees[1]['action']);
        self::assertNull($entrees[1]['auteur_id']);
    }

    // rien n'est écrit si la ligne n'a pas changé
    // on prend la ligne de Yesim et on la renvoie sans changement
    public function testRienNEstEcritSiLaLigneNaPasChange(): void
    {
        // on lit la ligne de Yesim
        $pdo = $this->base();
        $avant = ligneJournal($pdo, 'personnel', ['id' => 1]);

        // on la note comme changée alors qu'elle est pareille
        journaliserChangement($pdo, 'personnel', ['id' => 1], $avant);

        // aucune ligne n'est écrite
        self::assertSame([], $this->entrees($pdo, 'personnel'));
        // et le hachage du mot de passe n'est jamais lu
        self::assertArrayNotHasKey('password_hash', $avant, "le hachage du mot de passe n'est jamais recopié");
    }

    // seules les tables suivies sont acceptées
    // on ne peut pas noter le journal dans le journal
    public function testSeulesLesTablesSuiviesSontAcceptees(): void
    {
        // la table doit être dans OBJETS_JOURNAL
        $this->expectException(InvalidArgumentException::class);
        ligneJournal($this->base(), 'journal', ['id' => 1]);
    }

    // partie où on touche seulement à ce qui change

    // la grille ne réécrit pas les cases qui ne changent pas
    // les cases gardées ne sont ni supprimées ni recréées
    public function testLaGrilleNeReecritPasLesCasesInchangees(): void
    {
        $pdo = $this->base();
        // si le rowid ne change pas la ligne n'a pas été recréée
        $rowidAvant = $pdo->query('SELECT rowid FROM role_permission WHERE role_id = 1 AND permission_id = 1')->fetchColumn();

        // on garde 1 1 et 3 3 on enlève le reste et on ajoute 3 1
        enregistrerGrille($pdo, [[1, 1], [3, 3], [3, 1]]);

        // on lit les cases qui restent
        $cases = $pdo->query('SELECT role_id || \'-\' || permission_id FROM role_permission ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['1-1', '3-1', '3-3'], $cases);
        // la case gardée a le même rowid qu'avant
        $rowidApres = $pdo->query('SELECT rowid FROM role_permission WHERE role_id = 1 AND permission_id = 1')->fetchColumn();
        self::assertSame($rowidAvant, $rowidApres, 'case inchangée supprimée puis recréée');
    }

    // les rôles d'un profil ne sont pas réécrits s'ils ne changent pas
    // pareil pour les rôles d'une personne
    public function testLesRolesDUnProfilNeSontPasReecritsSIlsNeChangentPas(): void
    {
        // on note le rowid du rôle de Jean
        $pdo = $this->base();
        $rowidAvant = $pdo->query('SELECT rowid FROM personnel_role WHERE personnel_id = 3 AND role_id = 3')->fetchColumn();

        // Jean garde son rôle et gagne le rôle admin
        remplacerRoles($pdo, 3, [3, 1]);

        // il a les deux rôles
        self::assertSame([1, 3], (function () use ($pdo) {
            $roles = rolesDuPersonnel($pdo, 3);
            sort($roles);
            return $roles;
        })());
        // et son ancien rôle n'a pas été recréé
        $rowidApres = $pdo->query('SELECT rowid FROM personnel_role WHERE personnel_id = 3 AND role_id = 3')->fetchColumn();
        self::assertSame($rowidAvant, $rowidApres, 'rôle inchangé supprimé puis recréé');

        // on peut aussi lui enlever un rôle
        remplacerRoles($pdo, 3, [1]);
        self::assertSame([1], rolesDuPersonnel($pdo, 3));
    }
}
