<?php
// tests/Catalogue/CatalogueTestCase.php
// Socle des tests de la US-23 : base SQLite en mémoire avec le catalogue et les gabarits.
// Ce fichier ne contient pas de test (nom sans suffixe Test.php).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/catalogue.php';
require_once __DIR__ . '/../../model/gabarit.php';
require_once __DIR__ . '/../../controller/activite.php';
require_once __DIR__ . '/SchemaCatalogue.php';

abstract class CatalogueTestCase extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $GLOBALS['auteur_journal'] = 1;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['auteur_journal']);
    }

    protected function baseDeTest(): PDO
    {
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $pdo->exec(
            "CREATE TABLE personnel (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, prenom TEXT NOT NULL);
            CREATE TABLE type_activite (
                id INTEGER PRIMARY KEY,
                code TEXT NOT NULL UNIQUE,
                libelle TEXT NOT NULL,
                description TEXT,
                est_actif INTEGER NOT NULL DEFAULT 1,
                est_collectif INTEGER NOT NULL DEFAULT 0,
                categorie TEXT,
                version INTEGER NOT NULL DEFAULT 1
            );
            CREATE TABLE activite (id INTEGER PRIMARY KEY, titre TEXT, type_activite_id INTEGER);
            CREATE TABLE fusion_activite (id INTEGER PRIMARY KEY, type_activite_id INTEGER);
            CREATE TABLE import_ligne (id INTEGER PRIMARY KEY, type_activite_id INTEGER, ancien_type_activite_id INTEGER);
            CREATE TABLE gabarit (
                id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, libelle TEXT NOT NULL,
                statut_requis TEXT NOT NULL, description TEXT, annexe TEXT
            );
            CREATE TABLE journal (
                id INTEGER PRIMARY KEY, date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, auteur_id INTEGER,
                action TEXT NOT NULL, objet TEXT NOT NULL, objet_id INTEGER,
                valeur_precedente TEXT, valeur_nouvelle TEXT
            );"
        );
        creerTablesUs23($pdo);

        $pdo->exec(
            "INSERT INTO personnel (id, nom, prenom) VALUES (1, 'Admin', 'Alice');
            INSERT INTO categorie_activite (libelle, ordre) VALUES
                ('Activités individuelles', 1), ('Publications', 2), ('Responsabilités', 3);
            INSERT INTO type_activite (id, code, libelle, categorie) VALUES
                (1, 'ENS', 'Enseignement', 'Activités individuelles'),
                (2, 'RECH', 'Recherche', 'Activités individuelles'),
                (3, 'PUBLI_ARTICLE', 'Article', 'Publications'),
                (4, 'ADM', 'Administration', 'Responsabilités'),
                (5, 'GEST_PLAT', 'Gestion de plateforme', 'Responsabilités'),
                (6, 'ORG_EVENT', 'Organisation d''événement', 'Responsabilités');
            INSERT INTO catalogue_version (type_activite_id, numero, contenu, motif)
                SELECT id, 1, '{}', 'Version initiale du catalogue' FROM type_activite;
            INSERT INTO gabarit (id, code, libelle, statut_requis, annexe) VALUES
                (1, 'ANNEXE_AVANC_TECH', 'Dossier d''avancement', 'Technicien', 'AVANCEMENT'),
                (2, 'ENS_COURS_MCF', 'Cours magistraux et TD', 'Maître de conférences', NULL);"
        );
        return $pdo;
    }

    /** Valeurs d'un formulaire de type valide, à adapter dans chaque test. */
    protected function valeursType(array $remplace = []): array
    {
        return $remplace + [
            'code' => 'NOUVEAU_TYPE', 'libelle' => 'Nouveau type', 'description' => '',
            'categorie' => 'Publications', 'est_collectif' => false, 'motif' => '',
        ];
    }

    /** Gabarit JSON valide (types : ENS, RECH, PUBLI_ARTICLE, ADM, GEST_PLAT, ORG_EVENT). */
    protected function jsonGabarit(array $remplace = []): string
    {
        return json_encode($remplace + [
            'titre' => 'Bilan du laboratoire',
            'objet' => 'Ce document récapitule les activités.',
            'rubriques' => [
                ['libelle' => 'Recherche', 'types' => ['RECH', 'PUBLI_ARTICLE']],
                ['libelle' => 'Enseignement', 'types' => ['ENS']],
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    protected function compter(PDO $pdo, string $table, string $condition = '1=1'): int
    {
        return (int) $pdo->query("SELECT COUNT(*) FROM $table WHERE $condition")->fetchColumn();
    }
}
