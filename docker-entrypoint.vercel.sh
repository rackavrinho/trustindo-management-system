#!/bin/sh
set -eu

if [ "${APP_DEBUG:-false}" != "false" ]; then
    echo 'APP_DEBUG must be false' >&2
    exit 1
fi

case "${APP_URL:-}" in
    https://*) ;;
    *)
        echo 'APP_URL must use HTTPS' >&2
        exit 1
        ;;
esac

if [ "${SESSION_SECURE_COOKIE:-true}" != "true" ]; then
    echo 'SESSION_SECURE_COOKIE must be true' >&2
    exit 1
fi

if [ "${QUEUE_CONNECTION:-sync}" != "sync" ]; then
    echo 'QUEUE_CONNECTION must be sync without a persistent worker' >&2
    exit 1
fi

export APP_CONFIG_CACHE=/tmp/trustindo-config.php
php artisan config:cache
exec frankenphp run --config /app/Caddyfile.vercel
