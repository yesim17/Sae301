<?php
// tests/Securite/SecuriteTestCase.php
// base commune des tests de sécurité avec SQLite en mémoire
// pas de test dedans
// chaque test du dossier hérite de cette classe pour avoir la même base de départ

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/droits.php';
require_once __DIR__ . '/../../controller/auth.php';

abstract class SecuriteTestCase extends TestCase
{
    // avant chaque test session vide et personne de connecté
    protected function setUp(): void
    {
        // on vide la session et personne n'est connecté
        $_SESSION = [];
        $GLOBALS['moi'] = null;
        // et pas d'auteur dans le journal
        unset($GLOBALS['auteur_journal']);
    }

    // après chaque test plus personne n'est connecté
    protected function tearDown(): void
    {
        // pour ne pas laisser un utilisateur connecté au test suivant
        $GLOBALS['moi'] = null;
    }

    // Yesim admin Sophie RH Jean personnel et Lucas désactivé
    // mot de passe 1234 pour tous sauf Jean
    protected function baseDeTest(): PDO
    {
        // base en mémoire qui disparaît à la fin du test
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        // SQLite ne connaît pas NOW donc on la crée en PHP
        $maintenant = fn () => date('Y-m-d H:i:s');
        if ($pdo instanceof \Pdo\Sqlite) {
            $pdo->createFunction('NOW', $maintenant);
        } else {
            $pdo->sqliteCreateFunction('NOW', $maintenant);
        }

        // les tables des profils des rôles des permissions des délégations et du journal
        $pdo->exec(
            "CREATE TABLE personnel (
                id INTEGER PRIMARY KEY, nom TEXT NOT NULL, nom_usage TEXT, prenom TEXT NOT NULL,
                statut TEXT NOT NULL, identifiant_scientifique TEXT UNIQUE, est_actif INTEGER NOT NULL DEFAULT 1,
                structure_id INTEGER, password_hash TEXT
            );
            CREATE TABLE role (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, libelle TEXT NOT NULL);
            CREATE TABLE permission (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, libelle TEXT NOT NULL);
            CREATE TABLE role_permission (role_id INTEGER NOT NULL, permission_id INTEGER NOT NULL);
            CREATE TABLE personnel_role (personnel_id INTEGER NOT NULL, role_id INTEGER NOT NULL);
            CREATE TABLE delegation_droit (
                id INTEGER PRIMARY KEY, donneur_ordre_id INTEGER NOT NULL, delegataire_id INTEGER NOT NULL,
                role_id INTEGER NOT NULL, date_debut TEXT NOT NULL, date_fin TEXT NOT NULL,
                est_actif INTEGER NOT NULL DEFAULT 1
            );
            CREATE TABLE journal (
                id INTEGER PRIMARY KEY, date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, auteur_id INTEGER,
                action TEXT NOT NULL, objet TEXT NOT NULL, objet_id INTEGER,
                valeur_precedente TEXT, valeur_nouvelle TEXT
            );
            -- US-04 : une responsabilité en cours donne le rôle Responsable (lu par chargerUtilisateur).
            CREATE TABLE responsabilite (
                id INTEGER PRIMARY KEY, personnel_id INTEGER NOT NULL, entite_id INTEGER NOT NULL,
                fonction TEXT NOT NULL, date_debut TEXT NOT NULL, date_fin TEXT
            );"
        );

        // le même mot de passe haché pour tous
        $hash = $pdo->quote(password_hash('1234', PASSWORD_DEFAULT));
        // quatre personnes trois rôles quatre permissions et le lien entre eux
        $pdo->exec(
            "INSERT INTO personnel (id, nom, prenom, statut, identifiant_scientifique, est_actif, password_hash) VALUES
                (1, 'Sehil', 'Yesim', 'Etudiant/Dev', 'YSEHIL2026', 1, $hash),
                (2, 'Martin', 'Sophie', 'Gestionnaire RH', 'SMARTIN2026', 1, $hash),
                (3, 'Dupont', 'Jean', 'Maître de conférences', 'JDUPONT2026', 1, NULL),
                (4, 'Moreau', 'Lucas', 'Technicien', 'LMOREAU2026', 0, $hash);
            INSERT INTO role (id, code, libelle) VALUES
                (1, 'ADMIN_FONCTIONNEL', 'Administrateur Fonctionnel'),
                (2, 'RESPONSABLE_RH', 'Responsable des Ressources Humaines'),
                (3, 'PERSONNEL', 'Personnel standard');
            INSERT INTO permission (id, code, libelle) VALUES
                (1, 'CAMPAGNE_CREATE', 'Créer une campagne de déclaration'),
                (2, 'ACTIVITE_COMPARE', 'Consulter le contenu scientifique (comparaison de périodes)'),
                (3, 'ACTIVITE_CREATE', 'Créer une déclaration d''activité'),
                (4, 'PROFIL_DISABLE', 'Gérer les profils (créer, modifier, désactiver)');
            INSERT INTO role_permission (role_id, permission_id) VALUES
                (1, 1), (1, 2), (1, 3), (1, 4),
                (2, 4), (2, 2),
                (3, 3);
            INSERT INTO personnel_role (personnel_id, role_id) VALUES (1, 1), (2, 2), (3, 3), (4, 3);"
        );
        // la case RH contenu scientifique ajoutée en base hors grille
        return $pdo;
    }

    // ajoute une délégation de rôle entre deux dates
    protected function deleguer(PDO $pdo, int $donneur, int $delegataire, int $role, string $debut, string $fin): void
    {
        $requete = $pdo->prepare(
            'INSERT INTO delegation_droit (donneur_ordre_id, delegataire_id, role_id, date_debut, date_fin)
             VALUES (:donneur, :delegataire, :role, :debut, :fin)'
        );
        // les dates comme -1 hour sont transformées en vraies dates
        $requete->execute([
            'donneur' => $donneur,
            'delegataire' => $delegataire,
            'role' => $role,
            'debut' => date('Y-m-d H:i:s', strtotime($debut)),
            'fin' => date('Y-m-d H:i:s', strtotime($fin)),
        ]);
    }
}
