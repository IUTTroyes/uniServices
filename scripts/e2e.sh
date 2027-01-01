#!/usr/bin/env bash
# Tests de bout en bout : prépare une base jetable, compile le shell, lance les serveurs puis Cypress.
# Usage : DATABASE_URL="mysql://root:root@127.0.0.1:3399/uniservices_e2e?serverVersion=8.0.32" scripts/e2e.sh [run|open]
# La base désignée est VIDÉE : son nom doit contenir « e2e ».
set -euo pipefail

cd "$(dirname "$0")/.."
: "${DATABASE_URL:?DATABASE_URL doit désigner une base jetable dont le nom contient « e2e »}"
base=$(php -r 'echo ltrim((string) parse_url(getenv("DATABASE_URL"), PHP_URL_PATH), "/");')
case "$base" in
  *e2e*) ;;
  *) echo "Refus : la base « $base » ne contient pas « e2e » dans son nom." >&2; exit 1 ;;
esac

export APP_ENV=dev
export DATABASE_URL_ORIGINAL="$DATABASE_URL"
export MAILER_DSN=null://null

console() { php -d memory_limit=1G back/bin/console --no-debug "$@"; }
console lexik:jwt:generate-keypair --skip-if-exists
console doctrine:database:create --if-not-exists
console doctrine:schema:drop --full-database --force
console doctrine:schema:create
console doctrine:fixtures:load --no-interaction

# VITE_BASE_URL vide : le navigateur appelle /api sur la même origine, relayé par « vite preview ».
export VITE_BASE_URL=
export VITE_API_URL=http://127.0.0.1:8010
pnpm --filter @uni-service/shell build

journaux=back/var/e2e
mkdir -p "$journaux"
# variables_order=EGPCS : sans lui, le serveur intégré ignore les variables d'environnement au profit des fichiers .env.
php -d variables_order=EGPCS -d memory_limit=512M -S 127.0.0.1:8010 -t back/public > "$journaux/php.log" 2>&1 &
serveurs=($!)
(cd packages/shell && exec ../../node_modules/.bin/vite preview --port 3010 --strictPort) > "$journaux/vite.log" 2>&1 &
serveurs+=($!)
trap 'kill "${serveurs[@]}" 2>/dev/null || true' EXIT

for _ in $(seq 60); do
  curl -fs -o /dev/null http://localhost:3010/app/ && break
  sleep 1
done
for pid in "${serveurs[@]}"; do
  kill -0 "$pid" 2>/dev/null || { echo "Un serveur n'a pas démarré :" >&2; cat "$journaux"/*.log >&2; exit 1; }
done

pnpm exec cypress "${1:-run}" ${1:+--e2e}
