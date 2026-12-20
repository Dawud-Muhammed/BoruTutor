#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/../.."

case "${1:-all}" in
    all|accessibility|ai) ;;
    *) echo 'Usage: bash tests/Browser/run.sh [all|accessibility|ai]' >&2; exit 1 ;;
esac

if [[ -e public/hot || ! -f public/build/manifest.json ]]; then
    echo 'Stop Vite and run npm run build before the browser suite.' >&2
    exit 1
fi

# RefreshDatabase checks the live connection in Tests\TestCase before this rebuild.
export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT="${DB_PORT:-55432}"
export DB_DATABASE=borututor_test DB_USERNAME=borututor_test DB_URL=''
export OPENAI_API_KEY='' AI_LIVE_TESTS_ENABLED=false AI_LOCAL_DEVELOPER=false AI_FAKE=true APP_DEBUG=false
export AI_ASSISTANT_ENABLED=false AI_TRANSLATION_ENABLED=false AI_DEMO_ENABLED=false
DB_PASSWORD="$(php -r 'require "vendor/autoload.php";echo Dotenv\Dotenv::createArrayBacked(getcwd(),".env.testing")->load()["DB_PASSWORD"];')"
export DB_PASSWORD
APP_ENV=testing php artisan test --filter='test_required_extensions_survive_a_database_refresh'

# Only a local boot can register the real development inbox.
export APP_ENV=local APP_DEBUG=false APP_URL=http://localhost:8014
export SESSION_DRIVER=database SESSION_ENCRYPT=true QUEUE_CONNECTION=database CACHE_STORE=database
export DB_CACHE_CONNECTION=pgsql DB_CACHE_TABLE=cache
APP_KEY="base64:$(openssl rand -base64 32)"
SESSION_COOKIE="browser_$(openssl rand -hex 16)"
SMS_CATCHER_PASSWORD="$(openssl rand -hex 32)"
SMS_CATCHER_INBOX="phase1-$(openssl rand -hex 12)"
export APP_KEY SESSION_COOKIE SMS_CATCHER_PASSWORD SMS_CATCHER_INBOX SMS_CATCHER_ENABLED=true
# Playwright intercepts Google's authorization page and simulates a cancellation.
GOOGLE_CLIENT_ID="browser-$(openssl rand -hex 8).apps.googleusercontent.com"
GOOGLE_CLIENT_SECRET="$(openssl rand -hex 32)"
export GOOGLE_CLIENT_ID GOOGLE_CLIENT_SECRET
export EVIDENCE_DIR="$PWD/storage/app/phase1-screens"

cleanup() {
    kill "$server" 2>/dev/null || true
    wait "$server" 2>/dev/null || true
    php artisan sms:clear
}
run_browser_suite() {
    (cd public && exec php -S 127.0.0.1:8014 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) >/dev/null 2>&1 &
    server=$!
    trap cleanup EXIT
    node tests/Browser/member.mjs "$1"
    cleanup
    trap - EXIT
}
suite="${1:-all}"
if [[ $suite != ai ]]; then
    run_browser_suite "$suite"
fi
if [[ $suite != accessibility ]]; then
    export AI_ASSISTANT_ENABLED=true AI_TRANSLATION_ENABLED=true AI_DEMO_ENABLED=true
    run_browser_suite ai
fi
