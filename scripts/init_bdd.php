<?php
// scripts/init_bdd.php
// Crée le schéma local à partir des changelogs Liquibase de bddliquibase/.
// Usage : php scripts/init_bdd.php
// Nécessite une base PostgreSQL joignable avec les paramètres de config/param.php.

declare(strict_types=1);

require_once __DIR__ . '/../config/param.php';

$dsn = 'pgsql:host=' . DB_HOST . ';dbname=' . DB_NAME;
try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    fwrite(STDERR, "Connexion impossible ($dsn) : " . $e->getMessage() . PHP_EOL);
    exit(1);
}

// Ordre d'application : les tables, puis les données, puis les évolutions.
$changelogs = [
    '01-creationde-tables.sql',
    '02-insert-donnees.sql',
    '03-historique-statut.sql',
    '03-relances.sql',
    '04-securite-acces.sql',
    '05-activite-collective.sql',
    '06-journal.sql',
    '07-historique-nom-usage.sql',
    '08-annexes-rapport.sql',
    '09-catalogue-activites.sql',
    '10-quotite-recherche.sql',
    '11-gel-campagne.sql',
    '12-organisation-laboratoire.sql',
    '13-responsabilites.sql',
    '14-fusion-doublons.sql',
    '15-imports.sql',
    '16-tableau-de-bord.sql',
    '17-relance-parametrables.sql',
];

$dejaLa = $pdo->query("SELECT to_regclass('public.personnel')")->fetchColumn();
if ($dejaLa !== null) {
    echo "Le schéma existe déjà (table personnel présente) : rien à faire." . PHP_EOL;
    exit(0);
}

foreach ($changelogs as $fichier) {
    $chemin = __DIR__ . '/../bddliquibase/changelogs/' . $fichier;
    $sql = file_get_contents($chemin);
    if ($sql === false) {
        fwrite(STDERR, "Fichier illisible : $chemin" . PHP_EOL);
        exit(1);
    }
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        fwrite(STDERR, "Échec sur $fichier : " . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    echo "Appliqué : $fichier" . PHP_EOL;
}

echo "Base prête." . PHP_EOL;
