#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/../.."

case "${1:-all}" in
    all|cms|member|accessibility|localization|ai|translation|access|features|guidance|profiles|profile-ai|public|publication|publication-disabled) ;;
    *) echo 'Usage: bash tests/Browser/run.sh [all|cms|member|accessibility|localization|ai|translation|access|features|guidance|profiles|profile-ai|public|publication|publication-disabled]' >&2; exit 1 ;;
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
[[ ! -f bootstrap/cache/config.php && ! -f bootstrap/cache/routes-v7.php ]] || { echo 'Clear configuration and route caches first.' >&2; exit 1; }
[[ -n "$DB_PASSWORD" ]]
export APP_PREVIOUS_KEYS='' SESSION_CONNECTION=pgsql MAIL_MAILER=array BROADCAST_CONNECTION=null

# Only a local boot can register the real development inbox.
export APP_ENV=local APP_DEBUG=false LOG_CHANNEL=null APP_URL=http://localhost:8014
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
scratch="$(mktemp -d /tmp/borututor-test-XXXXXXXX)"
server=
stop_server() {
    if [[ -n "$server" ]]; then
        kill "$server" 2>/dev/null || true
        wait "$server" 2>/dev/null || true
        server=
    fi
}
cleanup() {
    stop_server
    php -r 'require "vendor/autoload.php"; $root = $argv[1]; if (preg_match("~^/tmp/borututor-test-[a-zA-Z0-9]{8}$~D", $root)) (new Illuminate\Filesystem\Filesystem)->deleteDirectory($root);' "$scratch"
    local inbox="storage/app/sms-catcher/$SMS_CATCHER_INBOX"
    if [[ "$SMS_CATCHER_INBOX" =~ ^phase1-[a-f0-9]{24}$ && -d "$inbox" && ! -L "$inbox" ]]; then
        for file in messages.enc messages.enc.lock; do
            if [[ -f "$inbox/$file" ]]; then unlink "$inbox/$file"; fi
        done
        rmdir "$inbox"
    fi
}
trap cleanup EXIT
export EVIDENCE_DIR="${EVIDENCE_DIR:-$scratch/evidence}"
mkdir -p "$EVIDENCE_DIR"
run_browser_suite() {
    php -r 'exit(@stream_socket_server("tcp://127.0.0.1:8014") ? 0 : 1);' || { echo 'Test port 8014 is occupied.' >&2; exit 1; }
    export MEDIA_ROOT="$scratch/media-$1"
    APP_ENV=testing php artisan test --filter='test_required_extensions_survive_a_database_refresh'
    APP_ENV=testing php artisan db:seed --class=ReferenceSeeder --quiet
    if [[ $1 != publication-disabled ]]; then
        APP_ENV=testing php artisan db:seed --class=PublicContentSeeder --quiet
    fi
    (cd public && exec php -S 127.0.0.1:8014 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) >/dev/null 2>&1 &
    server=$!
    for ((attempt = 0; attempt < 50; attempt++)); do
        kill -0 "$server" 2>/dev/null || exit 1
        if curl --silent --fail --noproxy '*' http://127.0.0.1:8014/up >/dev/null; then break; fi
        sleep 0.1
    done
    kill -0 "$server" 2>/dev/null || exit 1
    case "$1" in
        profiles|profile-ai) PROFILE_ACCOUNTS=1 node "tests/Browser/$1.mjs" ;;
        cms) node tests/Browser/cms.mjs ;;
        public) node tests/Browser/public.mjs ;;
        publication|publication-disabled) node tests/Browser/publication.mjs ;;
        access) node tests/Browser/access.mjs ;;
        features|guidance) node tests/Browser/features.mjs "$1" ;;
        *) node tests/Browser/member.mjs "$1" ;;
    esac
    stop_server
    php artisan sms:clear
}
suite="${1:-all}"
if [[ $suite == member || $suite == accessibility || $suite == localization || $suite == all ]]; then
    run_browser_suite "$suite"
fi
if [[ $suite == features || $suite == all ]]; then
    run_browser_suite features
fi
for check in profiles public publication-disabled; do
    if [[ $suite == "$check" || $suite == all ]]; then
        run_browser_suite "$check"
    fi
done
export AI_ASSISTANT_ENABLED=true AI_TRANSLATION_ENABLED=true AI_DEMO_ENABLED=true
if [[ $suite == translation ]]; then
    run_browser_suite translation
fi
for check in profile-ai ai access guidance publication cms; do
    if [[ $suite == "$check" || $suite == all ]]; then
        run_browser_suite "$check"
    fi
done
