<?php
// tests/Personnel/QuotiteTest.php
// US-04 : quotité de recherche d'un profil — plage 0-100 %, date d'effet obligatoire quand elle change,
// ancienne valeur conservée dans l'historique, affichage sur le profil.
// Base SQLite en mémoire, avec les seules tables utiles à ces tests.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/personnel.php';
require_once __DIR__ . '/../../controller/personnel.php';

final class QuotiteTest extends TestCase
{
    /** Base de test : un rôle PERSONNEL et un profil existant (Jean Dupont), sans quotité. */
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
            CREATE TABLE personnel_quotite_historique (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL,
                quotite INTEGER NOT NULL CHECK (quotite BETWEEN 0 AND 100),
                date_debut TEXT NOT NULL, date_fin TEXT
            );
            CREATE TABLE journal (
                id INTEGER PRIMARY KEY, date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, auteur_id INTEGER,
                action TEXT NOT NULL, objet TEXT NOT NULL, objet_id INTEGER,
                valeur_precedente TEXT, valeur_nouvelle TEXT
            );
            CREATE TABLE role (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, libelle TEXT NOT NULL);
            CREATE TABLE personnel_role (personnel_id INTEGER NOT NULL, role_id INTEGER NOT NULL);
            CREATE TABLE permission (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, libelle TEXT NOT NULL);
            CREATE TABLE role_permission (role_id INTEGER NOT NULL, permission_id INTEGER NOT NULL);
            INSERT INTO role (id, code, libelle) VALUES (3, 'PERSONNEL', 'Personnel standard');
            INSERT INTO personnel (id, nom, prenom, statut, identifiant_scientifique)
                VALUES (1, 'Dupont', 'Jean', 'Maître de conférences', 'JDUPONT2026');"
        );
        return $pdo;
    }

    /** Valeurs du formulaire de profil (comme reçues en POST), à compléter test par test. */
    private function valeurs(array $changements = []): array
    {
        return $changements + [
            'nom' => 'Lambert',
            'nom_usage' => '',
            'prenom' => 'Claire',
            'statut' => 'Chargé de recherche',
            'identifiant_scientifique' => '',
            'structure_id' => 0,
            'quotite' => '',
            'date_effet_quotite' => '',
        ];
    }

    private function erreurs(PDO $pdo, array $valeurs, int $id = 0): array
    {
        return validerProfil($pdo, $valeurs, statutsProposes(null), [], $id);
    }

    // ---------- Contrôles du formulaire ----------

    public function testLaQuotiteEstFacultative(): void
    {
        self::assertSame([], $this->erreurs($this->base(), $this->valeurs()));
    }

    public function testUneQuotiteSansDateDEffetEstRefusee(): void
    {
        $erreurs = $this->erreurs($this->base(), $this->valeurs(['quotite' => '50']));

        self::assertSame("La date d'effet est obligatoire quand la quotité change.", $erreurs['date_effet_quotite'] ?? null);
    }

    public function testUneDateDEffetInvalideEstRefusee(): void
    {
        $erreurs = $this->erreurs($this->base(), $this->valeurs(['quotite' => '50', 'date_effet_quotite' => '2026-02-30']));

        self::assertArrayHasKey('date_effet_quotite', $erreurs);
    }

    public function testUneQuotiteHorsDeLaPlageOuNonEntiereEstRefusee(): void
    {
        $pdo = $this->base();
        foreach (['-1', '101', '50.5', 'abc', '1e2'] as $quotite) {
            $erreurs = $this->erreurs($pdo, $this->valeurs(['quotite' => $quotite, 'date_effet_quotite' => '2026-09-01']));
            self::assertSame('La quotité doit être un nombre entier entre 0 et 100.', $erreurs['quotite'] ?? null, "« $quotite » accepté à tort");
        }
    }

    public function testLesBornesZeroEtCentSontAcceptees(): void
    {
        $pdo = $this->base();
        foreach (['0', '100'] as $quotite) {
            self::assertSame([], $this->erreurs($pdo, $this->valeurs(['quotite' => $quotite, 'date_effet_quotite' => '2026-09-01'])));
        }
    }

    public function testLaMemeQuotiteNeDemandePasDeDateDEffet(): void
    {
        $pdo = $this->base();
        enregistrerQuotite($pdo, 1, 80, '2026-01-01');

        // Le formulaire réaffiche la quotité en cours : la renvoyer telle quelle n'est pas un changement.
        self::assertSame([], $this->erreurs($pdo, $this->valeurs(['nom' => 'Dupont', 'prenom' => 'Jean', 'identifiant_scientifique' => 'JDUPONT2026', 'quotite' => '80']), 1));
    }

    public function testUneDateDEffetAvantLaQuotiteEnCoursEstRefusee(): void
    {
        $pdo = $this->base();
        enregistrerQuotite($pdo, 1, 80, '2026-09-01');
        $valeurs = $this->valeurs(['nom' => 'Dupont', 'prenom' => 'Jean', 'identifiant_scientifique' => 'JDUPONT2026', 'quotite' => '50']);

        $erreurs = $this->erreurs($pdo, ['date_effet_quotite' => '2026-08-31'] + $valeurs, 1);
        self::assertSame("La date d'effet ne peut pas être avant le 01/09/2026, début de la quotité en cours.", $erreurs['date_effet_quotite'] ?? null);

        // Le jour même est accepté.
        self::assertSame([], $this->erreurs($pdo, ['date_effet_quotite' => '2026-09-01'] + $valeurs, 1));
    }

    // ---------- Enregistrement et historique ----------

    public function testLaCreationAvecUneQuotiteOuvreSaPremierePeriode(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, donneesProfil($this->valeurs(['quotite' => '80', 'date_effet_quotite' => '2026-09-01'])), []);

        self::assertSame([['quotite' => 80, 'date_debut' => '2026-09-01', 'date_fin' => null]], $this->historique($pdo, $id));
        self::assertSame(80, (int) quotiteEnCours($pdo, $id)['quotite']);
    }

    public function testSansQuotiteSaisieRienNEstEnregistre(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, donneesProfil($this->valeurs()), []);

        self::assertSame([], historiqueQuotites($pdo, $id));
        self::assertNull(quotiteEnCours($pdo, $id));
    }

    public function testUnChangementFermeLAnciennePeriodeQuiResteDansLHistorique(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, donneesProfil($this->valeurs(['quotite' => '80', 'date_effet_quotite' => '2026-09-01'])), []);

        modifierPersonnel($pdo, $id, donneesProfil($this->valeurs(['quotite' => '50', 'date_effet_quotite' => '2027-01-15'])), null);

        self::assertSame([
            ['quotite' => 50, 'date_debut' => '2027-01-15', 'date_fin' => null],
            ['quotite' => 80, 'date_debut' => '2026-09-01', 'date_fin' => '2027-01-15'],
        ], $this->historique($pdo, $id), "l'ancienne quotité doit rester, fermée à la date d'effet");
    }

    public function testEnregistrerLaMemeQuotiteNAjouteAucuneLigne(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, donneesProfil($this->valeurs(['quotite' => '80', 'date_effet_quotite' => '2026-09-01'])), []);

        // On corrige seulement le prénom : la quotité affichée (80) est renvoyée sans date d'effet.
        modifierPersonnel($pdo, $id, donneesProfil($this->valeurs(['prenom' => 'Clara', 'quotite' => '80'])), null);

        self::assertCount(1, historiqueQuotites($pdo, $id));
    }

    public function testUnChampQuotiteVideNeTouchePasALaQuotiteEnCours(): void
    {
        $pdo = $this->base();
        $id = creerPersonnel($pdo, donneesProfil($this->valeurs(['quotite' => '80', 'date_effet_quotite' => '2026-09-01'])), []);

        modifierPersonnel($pdo, $id, donneesProfil($this->valeurs()), null);

        self::assertSame(80, (int) quotiteEnCours($pdo, $id)['quotite']);
        self::assertCount(1, historiqueQuotites($pdo, $id));
    }

    public function testChaqueChangementDeQuotiteEstJournalise(): void
    {
        $pdo = $this->base();
        definirAuteurJournal(1);
        enregistrerQuotite($pdo, 1, 80, '2026-09-01');
        enregistrerQuotite($pdo, 1, 50, '2027-01-15');
        enregistrerQuotite($pdo, 1, 50, '2027-03-01');  // même valeur : rien n'est écrit

        $lignes = $pdo->query("SELECT action, auteur_id, valeur_precedente, valeur_nouvelle FROM journal
                               WHERE objet = 'personnel_quotite_historique' ORDER BY id")->fetchAll();
        self::assertSame(['CREATION', 'MODIFICATION', 'CREATION'], array_column($lignes, 'action'));
        self::assertSame(1, (int) $lignes[0]['auteur_id']);
        // La fermeture garde la valeur précédente (période ouverte) et la nouvelle (avec sa date de fin).
        self::assertNull(decoderValeurJournal($lignes[1]['valeur_precedente'])['date_fin']);
        self::assertSame('2027-01-15', decoderValeurJournal($lignes[1]['valeur_nouvelle'])['date_fin']);
        unset($GLOBALS['auteur_journal']);
    }

    // ---------- Affichage sur le profil ----------

    public function testLeProfilAfficheLaQuotiteEnCoursEtTouteLHistorique(): void
    {
        $pdo = $this->base();
        enregistrerQuotite($pdo, 1, 80, '2026-09-01');
        enregistrerQuotite($pdo, 1, 50, '2027-01-15');

        $html = $this->rendreFormulaire($pdo, 1);

        self::assertStringContainsString('name="quotite"', $html);
        self::assertStringContainsString('name="date_effet_quotite"', $html);
        self::assertStringContainsString('Quotité en cours : 50 % depuis le 15/01/2027.', $html);
        self::assertStringContainsString('<td>80 %</td>', $html, "l'ancienne quotité doit être dans l'historique");
        self::assertStringContainsString('<td>50 %</td>', $html);
    }

    public function testUnProfilSansQuotiteLeSignale(): void
    {
        $html = $this->rendreFormulaire($this->base(), 1);

        self::assertStringContainsString('Quotité non renseignée.', $html);
    }

    /** Lignes de l'historique avec des types simples, pour comparer facilement. */
    private function historique(PDO $pdo, int $id): array
    {
        return array_map(fn ($p) => [
            'quotite' => (int) $p['quotite'],
            'date_debut' => $p['date_debut'],
            'date_fin' => $p['date_fin'],
        ], historiqueQuotites($pdo, $id));
    }

    /** Rend la vue du formulaire de profil comme le fait pageFormulairePersonnel(). */
    private function rendreFormulaire(PDO $pdo, int $id): string
    {
        $_SESSION = [];
        $profil = trouverPersonnel($pdo, $id);
        $quotiteEnCours = quotiteEnCours($pdo, $id);
        $valeurs = [
            'nom' => $profil['nom'], 'nom_usage' => '', 'prenom' => $profil['prenom'], 'statut' => $profil['statut'],
            'identifiant_scientifique' => '', 'structure_id' => 0,
            'quotite' => $quotiteEnCours !== null ? (string) $quotiteEnCours['quotite'] : '', 'date_effet_quotite' => '',
        ];
        $erreurs = [];
        $statuts = statutsProposes($profil);
        $structures = [];
        $roles = [];
        $gereRoles = false;
        $rolesCoches = [];
        $historiqueStatuts = [];
        $historiqueNomsUsage = [];
        $historiqueQuotites = historiqueQuotites($pdo, $id);
        $rattachements = [];
        $groupes = [];
        $responsabilites = [];
        $entitesResponsabilite = [];

        ob_start();
        require __DIR__ . '/../../views/personnel/formulaire.php';
        return (string) ob_get_clean();
    }
}
