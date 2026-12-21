<?php
// tests/Catalogue/SchemaCatalogue.php
// Tables de la US-23 pour les bases SQLite de test (même colonnes que le changelog 18-catalogue-gabarits.sql).
// Ce fichier ne contient pas de test (nom sans suffixe Test.php).

declare(strict_types=1);

/** Crée les tables ajoutées par la US-23. Les clés étrangères ne sont pas contrôlées par SQLite en mémoire. */
function creerTablesUs23(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS categorie_activite (
            id INTEGER PRIMARY KEY,
            libelle TEXT NOT NULL UNIQUE,
            ordre INTEGER NOT NULL DEFAULT 0,
            est_active INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE IF NOT EXISTS type_activite_champ (
            id INTEGER PRIMARY KEY,
            type_activite_id INTEGER NOT NULL,
            nom TEXT NOT NULL,
            libelle TEXT NOT NULL,
            format TEXT NOT NULL DEFAULT 'texte' CHECK (format IN ('texte', 'nombre', 'date')),
            obligatoire INTEGER NOT NULL DEFAULT 0,
            ordre INTEGER NOT NULL DEFAULT 0,
            date_effet TEXT NOT NULL DEFAULT CURRENT_DATE,
            est_actif INTEGER NOT NULL DEFAULT 1,
            UNIQUE (type_activite_id, nom)
        );
        CREATE TABLE IF NOT EXISTS catalogue_version (
            id INTEGER PRIMARY KEY,
            type_activite_id INTEGER NOT NULL,
            numero INTEGER NOT NULL,
            contenu TEXT NOT NULL,
            motif TEXT,
            auteur_id INTEGER,
            cree_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (type_activite_id, numero)
        );
        CREATE TABLE IF NOT EXISTS gabarit_version (
            id INTEGER PRIMARY KEY,
            gabarit_id INTEGER NOT NULL,
            numero INTEGER NOT NULL,
            nom_fichier TEXT,
            contenu TEXT NOT NULL,
            titre TEXT,
            objet TEXT,
            statut TEXT NOT NULL DEFAULT 'BROUILLON' CHECK (statut IN ('BROUILLON', 'ACTIF', 'ARCHIVE')),
            cree_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            cree_par INTEGER,
            actif_depuis TEXT,
            archive_le TEXT,
            UNIQUE (gabarit_id, numero)
        );
        CREATE UNIQUE INDEX IF NOT EXISTS uk_gabarit_version_actif ON gabarit_version (gabarit_id) WHERE statut = 'ACTIF';
        CREATE TABLE IF NOT EXISTS gabarit_rubrique (
            id INTEGER PRIMARY KEY,
            gabarit_version_id INTEGER NOT NULL,
            ordre INTEGER NOT NULL,
            libelle TEXT NOT NULL,
            UNIQUE (gabarit_version_id, libelle)
        );
        CREATE TABLE IF NOT EXISTS gabarit_rubrique_type (
            rubrique_id INTEGER NOT NULL,
            gabarit_version_id INTEGER NOT NULL,
            type_activite_id INTEGER NOT NULL,
            PRIMARY KEY (rubrique_id, type_activite_id),
            UNIQUE (gabarit_version_id, type_activite_id)
        );"
    );
}
