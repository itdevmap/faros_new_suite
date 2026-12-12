#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")/faros-app"
[ ! -f .env.production ] || { echo "Gunakan satu berkas .env operasional." >&2; exit 1; }
export APP_ENV=production APP_DEBUG=false
exec php artisan serve --env=production --host=127.0.0.1 --port="${FAROS_PORT:-8871}"
