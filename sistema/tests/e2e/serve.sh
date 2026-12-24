#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
export PATH="$PWD/bin:$PATH" npm_config_cache=/tmp/npm-cache
R43_TMP=$(mktemp -d /tmp/techcomputer-r43-e2e.XXXXXX)
touch "$R43_TMP/database.sqlite"
mkdir "$R43_TMP/uploads"
R43_CONTAINER="techcomputer-r43-e2e-${R43_TMP##*.}"
cleanup() {
    docker rm -f "$R43_CONTAINER" >/dev/null 2>&1 || true
    rm -rf "$R43_TMP"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
R43_DOCKER=(docker run --rm -i -p 127.0.0.1:8137:8137 -u "$(id -u):$(id -g)" -v "$PWD:/app" -v "$PWD/database:/app/database:ro" -v "$R43_TMP:/r43" -v "$R43_TMP/uploads:/app/public/uploads" -w /app
    -e APP_ENV=testing -e APP_DEBUG=false -e APP_URL=http://127.0.0.1:8137
    -e APP_KEY=base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=
    -e DB_CONNECTION=sqlite -e DB_DATABASE=/r43/database.sqlite -e DB_URL=
    -e CACHE_STORE=array -e SESSION_DRIVER=database -e QUEUE_CONNECTION=sync
    -e MAIL_MAILER=array -e BCRYPT_ROUNDS=4
    -e R55_FIXTURES="${R55_ARTIFACTS:+1}" -e OPENAI_API_KEY=e2e-sin-llamadas-reales)
"${R43_DOCKER[@]}" techcomputer-php:8.3 php artisan migrate --force >/dev/null
"${R43_DOCKER[@]}" techcomputer-php:8.3 php tests/e2e/seed.php
"${R43_DOCKER[@]}" --name "$R43_CONTAINER" --detach techcomputer-php:8.3 php -S 0.0.0.0:8137 -t public tests/e2e/router.php >/dev/null
docker logs --follow "$R43_CONTAINER" >"$R43_TMP/server.log" 2>&1 &
R43_LOG_PID=$!
wait "$R43_LOG_PID"
