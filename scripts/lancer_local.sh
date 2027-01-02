#!/usr/bin/env bash
# scripts/lancer_local.sh
# lance PostgreSQL puis le serveur PHP en local
# bash scripts/lancer_local.sh avec le port en option

set -euo pipefail

# chemins par défaut qu'on peut changer avec PHP PGBIN et PGDATA
PORT="${1:-3000}"
RACINE="$(cd "$(dirname "$0")/.." && pwd)"
PHP="${PHP:-$HOME/tools/php}"
PGBIN="${PGBIN:-$HOME/tools/pg/bin}"
PGDATA="${PGDATA:-$HOME/pgdata}"

# on cherche PHP dans tools sinon celui de la machine
if [ ! -x "$PHP" ]; then
    PHP="$(command -v php || true)"
fi
if [ -z "$PHP" ] || [ ! -x "$PHP" ]; then
    echo "PHP introuvable. Installez PHP 8.4 (extensions pdo_pgsql, mbstring, dom, gd) ou posez le binaire dans \$HOME/tools/php." >&2
    exit 1
fi

# PostgreSQL local s'il est installé
if [ -x "$PGBIN/pg_ctl" ] && [ -d "$PGDATA" ]; then
    if ! LD_LIBRARY_PATH="$HOME/tools/pg/lib" "$PGBIN/pg_ctl" -D "$PGDATA" status > /dev/null 2>&1; then
        echo "Démarrage de PostgreSQL..."
        LD_LIBRARY_PATH="$HOME/tools/pg/lib" "$PGBIN/pg_ctl" -D "$PGDATA" \
            -o "-p 5432 -k /tmp -c listen_addresses=127.0.0.1" -l "$PGDATA/server.log" start
        sleep 2
    fi
else
    echo "PostgreSQL local absent ($PGBIN) : le site utilisera la base de config/param.php." >&2
fi

# crée la base si elle n'existe pas
"$PHP" "$RACINE/scripts/init_bdd.php" || true

echo "Site sur http://127.0.0.1:$PORT/index.php"
cd "$RACINE"
exec "$PHP" -S "0.0.0.0:$PORT" -t "$RACINE"
