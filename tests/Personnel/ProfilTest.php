<?php
// tests/Personnel/ProfilTest.php
// US-02 : cycle de vie d'un profil — statuts du laboratoire, champs obligatoires, homonymes,
// historique des noms d'usage, désactivation sans perte d'historique.
// Base SQLite en mémoire, avec les seules tables utiles à ces tests.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/personnel.php';
require_once __DIR__ . '/../../controller/personnel.php';

final class ProfilTest extends TestCase
{
    /** Base de test : un rôle PERSONNEL et un profil existant (Jean Dupont, maître de conférences). */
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
                statut TEXT NOT NULL, identifiant_scientifique TEXT UNIQUE, est_actif INTEGER NOT NULL DEFAULT 1,
                structure_id INTEGER, password_hash TEXT, cree_le TEXT DEFAULT CURRENT_TIMESTAMP, mis_a_jour_le TEXT
            );
            CREATE TABLE personnel_statut_historique (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL, statut TEXT NOT NULL,
                date_debut TEXT NOT NULL, date_fin TEXT
            );
            CREATE TABLE personnel_nom_usage_historique (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL, nom_usage TEXT,
                date_debut TEXT NOT NULL, date_fin TEXT
            );
            CREATE TABLE role (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, libelle TEXT NOT NULL);
            CREATE TABLE personnel_role (personnel_id INTEGER NOT NULL, role_id INTEGER NOT NULL);
            CREATE TABLE permission (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, libelle TEXT NOT NULL);
            CREATE TABLE role_permission (role_id INTEGER NOT NULL, permission_id INTEGER NOT NULL);
            CREATE TABLE journal (
                id INTEGER PRIMARY KEY, date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, auteur_id INTEGER,
                action TEXT NOT NULL, objet TEXT NOT NULL, objet_id INTEGER,
                valeur_precedente TEXT, valeur_nouvelle TEXT
            );
            INSERT INTO role (id, code, libelle) VALUES (3, 'PERSONNEL', 'Personnel standard');
            INSERT INTO personnel (id, nom, prenom, statut, identifiant_scientifique)
                VALUES (1, 'Dupont', 'Jean', 'Maître de conférences', 'JDUPONT2026');"
        );
        return $pdo;
    }

    /** Valeurs du formulaire de profil, à compléter ou modifier test par test. */
    private function valeurs(array $changements = []): array
    {
        return $changements + [
            'nom' => 'Lambert',
            'nom_usage' => '',
            'prenom' => 'Claire',
            'statut' => 'Chargé de recherche',
            'identifiant_scientifique' => '',
            'structure_id' => 0,
        ];
    }

    // ---------- Statuts ----------

    public function testLaListeProposeLesDixStatutsDuLaboratoire(): void
    {
        self::assertSame([
            'Doctorant',
            'Post-doctorant',
            'Chargé de recherche',
            'Directeur de recherche',
            'Professeur des universités',
            'Maître de conférences',
            'Titulaire de chaire',
            'Ingénieur de recherche',
            "Ingénieur d'études",
            'Technicien',
        ], statutsProposes(null));
    }

    public function testUnProfilExistantGardeSonStatutMemeHorsListe(): void
    {
        $statuts = statutsProposes(['statut' => 'Gestionnaire RH']);

        self::assertCount(11, $statuts);
        self::assertContains('Gestionnaire RH', $statuts);
    }

    // ---------- Champs obligatoires et homonymes ----------

    public function testLeNomEtLeStatutSontObligatoires(): void
    {
        $erreurs = validerProfil($this->base(), $this->valeurs(['nom' => '', 'statut' => '']), statutsProposes(null), [], 0);

        self::assertArrayHasKey('nom', $erreurs);
        self::assertArrayHasKey('statut', $erreurs);
    }

    public function testUnStatutHorsDeLaListeEstRefuse(): void
    {
        $erreurs = validerProfil($this->base(), $this->valeurs(['statut' => 'Vacataire']), statutsProposes(null), [], 0);

        self::assertArrayHasKey('statut', $erreurs);
    }

    public function testUnProfilCompletEstAccepte(): void
    {
        self::assertSame([], validerProfil($this->base(), $this->valeurs(), statutsProposes(null), [], 0));
    }

    public function testUnHomonymeExactExigeUnIdentifiantScientifique(): void
    {
        $pdo = $this->base();
        $homonyme = $this->valeurs(['nom' => 'Dupont', 'prenom' => 'Jean']);

        $erreurs = validerProfil($pdo, $homonyme, statutsProposes(null), [], 0);
        self::assertStringContainsString('Homonyme exact', $erreurs['identifiant_scientifique'] ?? '');

        $avecIdentifiant = $homonyme;
        $avecIdentifiant['identifiant_scientifique'] = 'JDUPONT-LYON';
        self::assertSame([], validerProfil($pdo, $avecIdentifiant, statutsProposes(null), [], 0));
    }

    // ---------- Historique des noms d'usage ----------

    public function testLaCreationOuvreUneDateDeDebutPourLeNomDUsageEtLeStatut(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, $this->valeurs(['nom_usage' => 'Martin']), []);

        $noms = historiqueNomsUsage($pdo, $id);
        self::assertCount(1, $noms);
        self::assertSame('Martin', $noms[0]['nom_usage']);
        self::assertNull($noms[0]['date_fin'], 'la période doit être en cours');
        self::assertCount(1, historiqueStatuts($pdo, $id));
    }

    public function testUnChangementDeNomDUsageConserveLAncien(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, $this->valeurs(['nom_usage' => 'Martin']), []);

        modifierPersonnel($pdo, $id, $this->valeurs(['nom_usage' => 'Durand']), null);

        $noms = historiqueNomsUsage($pdo, $id);
        self::assertCount(2, $noms);
        self::assertSame('Durand', $noms[0]['nom_usage']);
        self::assertNull($noms[0]['date_fin'], 'le nouveau nom est en cours');
        self::assertSame('Martin', $noms[1]['nom_usage'], "l'ancien nom est conservé");
        self::assertNotNull($noms[1]['date_fin'], "l'ancienne période est clôturée");
        self::assertSame('Durand', trouverPersonnel($pdo, $id)['nom_usage']);
    }

    public function testRetirerLeNomDUsageEstAussiConserveDansLHistorique(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, $this->valeurs(['nom_usage' => 'Martin']), []);

        modifierPersonnel($pdo, $id, $this->valeurs(['nom_usage' => '']), null);

        $noms = historiqueNomsUsage($pdo, $id);
        self::assertCount(2, $noms);
        self::assertNull($noms[0]['nom_usage'], 'plus de nom d\'usage : nom de naissance');
        self::assertSame('Martin', $noms[1]['nom_usage']);
    }

    public function testSansChangementDeNomDUsageAucunePeriodeNEstAjoutee(): void
    {
        $pdo = $this->base();
        $sansNomUsage = creerPersonnel($pdo, $this->valeurs(), []);
        $avecNomUsage = creerPersonnel($pdo, $this->valeurs(['nom' => 'Petit', 'nom_usage' => 'Martin']), []);

        // On corrige le prénom seulement : le nom d'usage ne change pas (vide reste vide).
        modifierPersonnel($pdo, $sansNomUsage, $this->valeurs(['prenom' => 'Clara']), null);
        modifierPersonnel($pdo, $avecNomUsage, $this->valeurs(['nom' => 'Petit', 'nom_usage' => ' Martin ', 'prenom' => 'Clara']), null);

        self::assertCount(1, historiqueNomsUsage($pdo, $sansNomUsage));
        self::assertCount(1, historiqueNomsUsage($pdo, $avecNomUsage));
    }

    // ---------- Désactivation ----------

    public function testLaDesactivationNeSupprimeNiLeProfilNiSonHistorique(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, $this->valeurs(['nom_usage' => 'Martin']), []);
        modifierPersonnel($pdo, $id, $this->valeurs(['nom_usage' => 'Durand', 'statut' => 'Directeur de recherche']), null);

        definirActivation($pdo, $id, false);

        self::assertNotNull(trouverPersonnel($pdo, $id), 'le profil a disparu');
        self::assertCount(2, historiqueNomsUsage($pdo, $id));
        self::assertCount(2, historiqueStatuts($pdo, $id));

        definirActivation($pdo, $id, true);
        self::assertCount(2, historiqueNomsUsage($pdo, $id), 'la réactivation ne touche pas à l\'historique');
    }
}
