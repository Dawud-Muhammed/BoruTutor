#!/usr/bin/env bash
set -euo pipefail
set +x
umask 077
cd "$(dirname "$0")/.."

fail() {
    printf '%s\n' "$1" >&2
    exit 1
}
action="${1:-}"
case "$action" in
    prepare|start|work|credentials|browser) ;;
    fixture) [[ ${BORUTUTOR_BROWSER:-} == phase2 && ! -t 1 ]] || fail 'Use credentials in a private terminal.' ;;
    *) fail 'Usage: bash scripts/access-demo.sh prepare|start|work|credentials|browser' ;;
esac

[[ ${DB_PORT:-55433} == 55433 ]] || fail 'This demo requires the isolated test cluster on port 55433.'
[[ ! -e bootstrap/cache/config.php && ! -e bootstrap/cache/routes-v7.php ]] || fail 'Use uncached local configuration and routes for the demo.'
[[ ! -e public/hot && -f public/build/manifest.json ]] || fail 'Stop Vite and run npm run build before using this demo.'

private="$PWD/storage/app/access-demo"
[[ ! -L "$private" ]] || fail 'Unsafe demo directory.'
mkdir -p "$private"
chmod 700 "$private"
exec 9>"$private/lock"
if [[ $action == prepare ]]; then
    flock -n -x 9 || fail 'Stop the demo server and worker before preparing new fixtures.'
else
    flock -n -s 9 || fail 'Wait for demo preparation to finish.'
fi

export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55433
export DB_DATABASE=borututor_test DB_USERNAME=borututor_test DB_URL=''
DB_PASSWORD="$(php -r 'require "vendor/autoload.php"; echo Dotenv\Dotenv::createArrayBacked(getcwd(), ".env.testing")->load()["DB_PASSWORD"] ?? "";')"
[[ -n $DB_PASSWORD ]] || fail 'The private .env.testing database password is missing.'
export DB_PASSWORD

export APP_ENV=local APP_DEBUG=false APP_URL=http://localhost:8015 APP_PREVIOUS_KEYS=''
export SESSION_DRIVER=database SESSION_ENCRYPT=true QUEUE_CONNECTION=database CACHE_STORE=database
export DB_CACHE_CONNECTION=pgsql DB_CACHE_TABLE=cache SESSION_CONNECTION=pgsql
export AI_ASSISTANT_ENABLED=true AI_TRANSLATION_ENABLED=false AI_DEMO_ENABLED=true
export AI_FAKE=true AI_LOCAL_DEVELOPER=false AI_LIVE_TESTS_ENABLED=false OPENAI_API_KEY=''
export GOOGLE_CLIENT_ID='' GOOGLE_CLIENT_SECRET='' MAIL_MAILER=array BROADCAST_CONNECTION=null
export SMS_CATCHER_ENABLED=true BORUTUTOR_ACCESS_DEMO=phase2

runtime="$private/runtime"
if [[ $action == prepare ]]; then
    runtime="$(mktemp "$private/runtime.XXXXXXXX")"
    trap 'rm -f "$runtime"' EXIT
    {
        printf 'base64:%s\n' "$(openssl rand -base64 32)"
        printf 'demo_%s\n' "$(openssl rand -hex 16)"
        openssl rand -hex 32
        printf 'access-%s\n' "$(openssl rand -hex 12)"
    } > "$runtime"
fi
[[ -f $runtime && ! -L $runtime ]] || fail 'Run bash scripts/access-demo.sh prepare first.'
mapfile -t values < "$runtime"
export APP_KEY="${values[0]}" SESSION_COOKIE="${values[1]}"
export SMS_CATCHER_PASSWORD="${values[2]}" SMS_CATCHER_INBOX="${values[3]}"

if [[ $action == prepare ]]; then
    php artisan borututor:access-demo check
    # Only the existing TestCase may rebuild the test database, after verifying its write connection.
    APP_ENV=testing php artisan test --filter='test_required_extensions_survive_a_database_refresh'
    php artisan borututor:access-demo seed
    mv -f "$runtime" "$private/runtime"
    trap - EXIT
    echo 'Demo prepared. Use bash scripts/access-demo.sh start in this checkout.'
    exit
fi

case "$action" in
    credentials|fixture)
        exec php artisan borututor:access-demo "$action"
        ;;
esac
php artisan borututor:access-demo ready
if [[ $action == work ]]; then
    exec php artisan queue:work database --stop-when-empty --sleep=1
fi
serve_demo() {
    cd public
    exec php -S 127.0.0.1:8015 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
}
if [[ $action == start ]]; then
    echo 'Open http://localhost:8015/login in separate browser profiles.'
    serve_demo
fi

# Avoid sending even fictional credentials to another application on this port.
php -r 'exit(@stream_socket_server("tcp://127.0.0.1:8015") ? 0 : 1);' || fail 'Port 8015 is occupied.'
serve_demo >/dev/null 2>&1 &
server=$!
cleanup() {
    kill "$server" 2>/dev/null || true
    wait "$server" 2>/dev/null || true
}
trap cleanup EXIT
export BORUTUTOR_BROWSER=phase2 EVIDENCE_DIR="$PWD/storage/app/phase1-screens/phase2"
mkdir -p "$EVIDENCE_DIR"
for ((attempt = 0; attempt < 50; attempt++)); do
    if curl --silent --fail --noproxy '*' http://127.0.0.1:8015/up >/dev/null && kill -0 "$server" 2>/dev/null; then
        node tests/Browser/access.mjs
        exit
    fi
    sleep 0.1
done
fail 'The private demo server could not start.'
