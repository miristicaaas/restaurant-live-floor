#!/bin/sh
set -e

# Nilai bawaan hanya untuk dicoba di komputer sendiri.
if [ "$APP_ENV" = "production" ]; then
    case "$DB_PASSWORD$REVERB_APP_SECRET" in
        *-lokal*) echo "APP_ENV=production membutuhkan DB_PASSWORD dan REVERB_APP_SECRET sendiri." >&2; exit 1 ;;
    esac
fi

# APP_KEY dibuat sekali lalu disimpan di volume, supaya semua layanan memakai kunci yang sama.
if [ -z "$APP_KEY" ]; then
    KEY_FILE=/app/storage/app/app.key
    [ -s "$KEY_FILE" ] || (umask 077 && php artisan key:generate --show --no-ansi > "$KEY_FILE")
    APP_KEY=$(cat "$KEY_FILE")
    export APP_KEY
fi

if [ "$1" = "php-fpm" ]; then
    php artisan migrate --force
    # Data contoh disusun ulang setiap kali aplikasi dijalankan, sehingga peragaan selalu mulai dari malam yang sama.
    if [ "$DEMO_MODE" = "true" ] && [ "$APP_ENV" != "production" ]; then
        php artisan db:seed --force
    fi
fi

exec "$@"
