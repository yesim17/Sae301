<?php
// tests/Rapport/RapportTestCase.php
// Socle commun aux tests PHPUnit du module « rapport d'activités » : base SQLite en mémoire,
// jeu de données et helpers partagés. Ce fichier ne contient pas de test (nom sans suffixe Test.php).
//
// La base est recréée à chaque scénario, ce qui évite toute dépendance à une base PostgreSQL
// locale. Le SQL testé reste celui du modèle (aucune requête n'est réécrite pour les tests).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/rapport.php';
require_once __DIR__ . '/../../model/personnel.php';
require_once __DIR__ . '/../../controller/Gestionrapport.php';
require_once __DIR__ . '/../Catalogue/SchemaCatalogue.php';

abstract class RapportTestCase extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    /**
     * Base de test prête à l'emploi : schéma réduit aux tables du rapport, et jeu de données couvrant
     * les cas à vérifier (brouillon, autres personnels, bornes de période, statuts de genre).
     */
    protected function baseDeTest(): PDO
    {
        // Pdo\Sqlite (PHP 8.4+) évite PDO::sqliteCreateFunction(), déprécié en PHP 8.5.
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        // SQLite ne connaît pas NOW() : on l'aliaste pour que le SQL du modèle reste inchangé.
        $maintenant = fn () => date('Y-m-d H:i:s');
        if ($pdo instanceof \Pdo\Sqlite) {
            $pdo->createFunction('NOW', $maintenant);
        } else {
            $pdo->sqliteCreateFunction('NOW', $maintenant);
        }

        $pdo->exec(
            "CREATE TABLE personnel (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                nom_usage TEXT,
                prenom TEXT NOT NULL,
                statut TEXT NOT NULL,
                identifiant_scientifique TEXT UNIQUE,
                est_actif INTEGER NOT NULL DEFAULT 1,
                structure_id INTEGER,
                cree_le TEXT,
                mis_a_jour_le TEXT
            );
            CREATE TABLE type_activite (
                id INTEGER PRIMARY KEY,
                code TEXT NOT NULL UNIQUE,
                libelle TEXT NOT NULL,
                description TEXT,
                est_actif INTEGER NOT NULL DEFAULT 1
            );
            CREATE TABLE activite (
                id INTEGER PRIMARY KEY,
                personnel_id INTEGER NOT NULL,
                titre TEXT NOT NULL,
                description TEXT,
                date_activite TEXT NOT NULL,
                est_collective INTEGER NOT NULL DEFAULT 0,
                statut TEXT NOT NULL DEFAULT 'brouillon',
                type_activite_id INTEGER,
                structure_id INTEGER,
                cree_le TEXT,
                mis_a_jour_le TEXT
            );
            CREATE TABLE gabarit (
                id INTEGER PRIMARY KEY,
                code TEXT NOT NULL UNIQUE,
                libelle TEXT NOT NULL,
                statut_requis TEXT NOT NULL,
                description TEXT,
                annexe TEXT
            );
            CREATE TABLE activite_participant (
                id INTEGER PRIMARY KEY,
                activite_id INTEGER NOT NULL,
                personnel_id INTEGER NOT NULL,
                role TEXT NOT NULL,
                est_confirme INTEGER NOT NULL DEFAULT 0,
                statut TEXT NOT NULL DEFAULT 'EN_ATTENTE',
                cree_le TEXT,
                UNIQUE (activite_id, personnel_id)
            );
            CREATE TABLE personnel_statut_historique (
                id INTEGER PRIMARY KEY,
                personnel_id INTEGER NOT NULL,
                statut TEXT NOT NULL,
                date_debut TEXT NOT NULL,
                date_fin TEXT,
                cree_le TEXT
            );
            CREATE TABLE journal (
                id INTEGER PRIMARY KEY, date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, auteur_id INTEGER,
                action TEXT NOT NULL, objet TEXT NOT NULL, objet_id INTEGER,
                valeur_precedente TEXT, valeur_nouvelle TEXT
            );"
        );
        // US-23 : tables des versions de gabarit, lues quand on prépare un rapport.
        creerTablesUs23($pdo);

        $pdo->exec(
            "INSERT INTO personnel (id, nom, prenom, statut, identifiant_scientifique, cree_le, mis_a_jour_le) VALUES
                (1, 'Dupont', 'Jean', 'Maître de conférences', 'JDUPONT2026', '2025-01-01', '2025-01-01'),
                (2, 'Haddad', 'Nadia', 'Maîtresse de conférences', 'NHADDAD2026', '2025-01-01', '2025-01-01'),
                (3, 'Petit', 'Thomas', 'Enseignant-chercheur', 'TPETIT2026', '2025-01-01', '2025-01-01');
            INSERT INTO type_activite (id, code, libelle) VALUES
                (1, 'ENS', 'Enseignement'),
                (2, 'RECH', 'Recherche');
            INSERT INTO activite (id, personnel_id, titre, description, date_activite, est_collective, statut, type_activite_id) VALUES
                (1, 1, 'Cours magistraux', 'TD de 20h', '2026-02-10', 0, 'soumise', 1),
                (2, 1, 'Article publié', NULL, '2026-03-05', 0, 'soumise', 2),
                (3, 1, 'Brouillon en cours', NULL, '2026-02-15', 0, 'brouillon', 1),
                (4, 2, 'Cours de Nadia', NULL, '2026-02-20', 0, 'soumise', 1),
                (5, 1, 'Hors période', NULL, '2025-12-31', 0, 'soumise', 2),
                (6, 1, 'Borne de fin', NULL, '2026-06-30', 0, 'soumise', 1);
            INSERT INTO gabarit (id, code, libelle, statut_requis, description) VALUES
                (1, 'ENS_COURS_MCF', 'Cours magistraux et TD', 'Maître de conférences', 'Déclaration des heures de cours'),
                (2, 'ENS_COURS_MCF_F', 'Cours magistraux et TD', 'Maîtresse de conférences', 'Déclaration des heures de cours'),
                (3, 'ENS_RECH_PUBLI', 'Enseignement et publications', 'Enseignant-chercheur', 'Enseignement et recherche'),
                (4, 'RECH_DOCTORAT', 'Travaux de thèse', 'Doctorante', 'Travaux de doctorat'),
                (5, 'ADM_SYSTEME', 'Administration système', 'Ingénieure système', 'Infrastructure'),
                (6, 'DEV_PROJET', 'Développement de projet', 'Etudiant/Dev', 'Projet pédagogique');
            INSERT INTO personnel_statut_historique (personnel_id, statut, date_debut, date_fin) VALUES
                (1, 'Maître de conférences', '2025-01-01', NULL),
                (2, 'Maîtresse de conférences', '2025-01-01', NULL),
                (3, 'Enseignant-chercheur', '2025-01-01', NULL);"
        );

        return $pdo;
    }

    /**
     * Ajoute les gabarits d'annexes de carrière en exécutant l'INSERT du vrai changelog Liquibase :
     * les tests vérifient ainsi les codes et statuts réellement livrés en base.
     */
    protected function ajouterAnnexesDeCarriere(PDO $pdo): void
    {
        $changelog = (string) file_get_contents(__DIR__ . '/../../bddliquibase/changelogs/08-annexes-rapport.sql');
        self::assertSame(1, preg_match('/INSERT INTO gabarit .*?\);/s', $changelog, $insert), 'INSERT des annexes introuvable');
        $pdo->exec($insert[0]);
    }

    /** Ajoute un personnel et ouvre sa période de statut dans l'historique. */
    protected function ajouterPersonnel(PDO $pdo, int $id, string $prenom, string $statut): void
    {
        $requete = $pdo->prepare(
            "INSERT INTO personnel (id, nom, prenom, statut, identifiant_scientifique) VALUES (:id, 'Test', :prenom, :statut, :ident)"
        );
        $requete->execute(['id' => $id, 'prenom' => $prenom, 'statut' => $statut, 'ident' => 'TEST' . $id]);
        $requete = $pdo->prepare(
            "INSERT INTO personnel_statut_historique (personnel_id, statut, date_debut) VALUES (:id, :statut, '2025-01-01')"
        );
        $requete->execute(['id' => $id, 'statut' => $statut]);
    }

    /** Personnel connecté du jeu de test (Jean, maître de conférences). */
    protected function utilisateurDeTest(): array
    {
        return ['id' => 1, 'nom' => 'Dupont', 'nom_usage' => null, 'prenom' => 'Jean', 'statut' => 'Maître de conférences'];
    }

    protected function formulaireValide(): array
    {
        return ['date_debut' => '2026-01-01', 'date_fin' => '2026-06-30', 'gabarit' => 'ENS_COURS_MCF', 'format' => 'csv'];
    }

    /** Contexte d'export correspondant au jeu de données de test. */
    protected function contexteDeTest(): array
    {
        return [
            'personnel' => ['nom' => 'Dupont', 'nom_usage' => null, 'prenom' => 'Jean', 'statut' => 'Maître de conférences'],
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-06-30',
            'gabarit' => [
                'code' => 'ENS_COURS_MCF',
                'libelle' => 'Cours magistraux et TD',
                'statut_requis' => 'Maître de conférences',
                'description' => 'Déclaration des heures de cours',
            ],
        ];
    }
}
