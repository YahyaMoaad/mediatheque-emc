#!/bin/sh
# Start-up of the application container:
#   1. APP_SECRET (given, or generated once and kept in the app_share volume);
#   2. wait for MySQL;
#   3. apply the Doctrine migrations;
#   4. load the demo data ONLY if the database is empty (a restart never overwrites anything);
#   5. warm the cache and start the web server.
# This file must keep LF line endings (see .gitattributes).
set -e

log() { echo "[entrypoint] $*"; }

# Only for the web server: other commands (`docker compose run app php bin/phpunit`…) skip the set-up.
if [ "$1" = "frankenphp" ] || [ "${1#-}" != "$1" ]; then

    # 1. APP_SECRET
    if [ -z "${APP_SECRET:-}" ]; then
        secret_file=var/share/app_secret
        mkdir -p var/share
        if [ ! -s "$secret_file" ]; then
            php -r 'echo bin2hex(random_bytes(16));' > "$secret_file"
            log "APP_SECRET généré dans $secret_file (volume app_share)."
        fi
        APP_SECRET=$(cat "$secret_file")
        export APP_SECRET
    fi

    # 2. MySQL
    log "Attente de MySQL…"
    tries=0
    until php bin/console dbal:run-sql -q "SELECT 1" > /dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            log "MySQL injoignable après 120 s. Dernière erreur :"
            php bin/console dbal:run-sql "SELECT 1" || true
            exit 1
        fi
        sleep 2
    done
    log "MySQL est prêt."

    # 3. Migrations
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    # 4. Demo data, only on an empty database
    # (fixtures:load purges the tables: any error of the check stops here instead of loading)
    has_data=0
    php docker/php/db-has-data.php || has_data=$?
    if [ "$has_data" -eq 0 ]; then
        log "Base déjà remplie : données existantes conservées."
    elif [ "$has_data" -ne 1 ]; then
        log "Impossible de vérifier si la base est vide (code $has_data) : arrêt sans rien charger."
        exit 1
    else
        log "Base vide : chargement des données de démonstration (environ 30 s)…"
        # DoctrineFixturesBundle is a dev bundle: load with the dev kernel, without debug (memory).
        php -d memory_limit=1G bin/console doctrine:fixtures:load --no-interaction --env=dev --no-debug
        log "Données de démonstration chargées."
    fi

    # 5. Cache
    php bin/console cache:clear
    log "Application prête sur http://localhost:${APP_PORT:-8080}"
fi

exec "$@"
