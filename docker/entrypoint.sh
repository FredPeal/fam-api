#!/bin/sh
set -e

cd /app

# One-off commands (key:generate, tinker...) skip the server bootstrap.
if [ "$1" != "frankenphp" ]; then
    exec "$@"
fi

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is empty. Generate one with: docker compose run --rm api php artisan key:generate --show" >&2
    exit 1
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    attempt=0
    until php artisan migrate --force; do
        attempt=$((attempt + 1))
        if [ "$attempt" -ge 20 ]; then
            echo "Could not run the migrations after $attempt attempts." >&2
            exit 1
        fi
        echo "Database not ready, retrying in 3s ($attempt/20)..."
        sleep 3
    done
fi

if [ "$APP_ENV" = "production" ]; then
    php artisan optimize
fi

exec "$@"
