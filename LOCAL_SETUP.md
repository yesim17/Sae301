# Lancer le projet en local

Application PHP 8.4 (MVC sans framework) + PostgreSQL. Les dépendances PHP passent par Composer
(dompdf pour le PDF, PHPUnit pour les tests).

## Prérequis

- PHP 8.4 avec les extensions `pdo_pgsql`, `mbstring`, `dom`, `xml`, `gd`, `zip`
- Composer
- PostgreSQL 16 (base `postgres`, utilisateur `postgres`)

## Installation

```bash
composer install
```

`config/param.php` (non versionné) doit contenir les paramètres de la base :

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'postgres');
define('DB_USER', 'postgres');
define('DB_PASS', '...');
```

## Base de données

Les tables et les données de départ viennent des changelogs de `bddliquibase/changelogs/` :

```bash
php scripts/init_bdd.php
```

Le script applique les changelogs dans l'ordre (`master-changelogs.xml`) et ne fait rien si le
schéma existe déjà. Il remplace `liquibase update` quand Java n'est pas disponible.

## Lancer le site

```bash
bash scripts/lancer_local.sh        # port 3000
bash scripts/lancer_local.sh 8080   # autre port
```

Ou directement :

```bash
php -S 127.0.0.1:3000 -t .
```

Le site est sur <http://127.0.0.1:3000/index.php>. Les comptes de test ont le mot de passe `1234`
(par exemple `YSEHIL2026` administrateur fonctionnel, `SMARTIN2026` gestionnaire RH,
`JDUPONT2026` personnel).

## Langues

L'interface existe en français et en anglais. Les textes sont dans `Traduction/message.fr.yaml`
et `Traduction/message.en.yaml` (même clés des deux côtés). Le code les appelle par
`t('section.cle')`, et le bouton `English` / `Français` de l'en-tête change la langue de la session.
Le français reste la langue par défaut et la langue de repli.

## Tests

```bash
php vendor/bin/phpunit
```

Les tests `*PostgresTest` utilisent la base de `config/param.php` et sont ignorés si elle n'est pas
joignable ou pas à jour.
