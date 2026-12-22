#!/usr/bin/env bash
# The protected file and media directory survive restarts. No schema reset or connection to development.
set -euo pipefail
umask 077
cd "$(dirname "$0")/../.."

[[ -f .env.testing && ! -e bootstrap/cache/config.php ]] || {
    echo 'Prepare .env.testing and clear cached configuration first.' >&2; exit 1;
}

export APP_ENV=testing APP_DEBUG=false APP_URL=http://localhost:8014
export DB_CONNECTION=pgsql DB_HOST=127.0.0.1
export DB_DATABASE=borututor_test DB_USERNAME=borututor_test DB_URL=''
export BOOKING_HOLD_MINUTES=60
export AI_FAKE=true AI_LIVE_TESTS_ENABLED=false AI_LOCAL_DEVELOPER=false OPENAI_API_KEY=''
export AI_ASSISTANT_ENABLED=true AI_TRANSLATION_ENABLED=true AI_DEMO_ENABLED=true
export SESSION_DRIVER=database SESSION_CONNECTION=pgsql SESSION_ENCRYPT=true
export CACHE_STORE=database DB_CACHE_CONNECTION=pgsql CACHE_PREFIX=borututor_demo_
export QUEUE_CONNECTION=database DB_QUEUE_CONNECTION=pgsql DB_QUEUE=demo
export GOOGLE_CLIENT_ID='' GOOGLE_CLIENT_SECRET='' SMS_CATCHER_ENABLED=false
export MAIL_MAILER=array BROADCAST_CONNECTION=null LOG_CHANNEL=null APP_PREVIOUS_KEYS=''
# Always load the test role's password and application key, even when the shell contains development values.
read_test_value() {
    php -r 'require "vendor/autoload.php"; echo Dotenv\Dotenv::createArrayBacked(getcwd(), ".env.testing")->load()[$argv[1]] ?? "";' "$1"
}
DB_PORT="${DB_PORT:-$(read_test_value DB_PORT)}"
export DB_PORT
APP_KEY="$(read_test_value APP_KEY)"
DB_PASSWORD="$(read_test_value DB_PASSWORD)"
[[ -n "$APP_KEY" && -n "$DB_PASSWORD" && -n "$DB_PORT" ]] || { echo 'Set the testing key, port and database password in .env.testing.' >&2; exit 1; }
export APP_KEY DB_PASSWORD

directory="${BORUTUTOR_DEMO_DIR:-$HOME/.local/share/borututor/test-demo}"
if [[ ! -d "$directory" ]]; then mkdir -m 700 -p "$directory"; fi
export MEDIA_ROOT="$directory/media"
live=false
case "${1:-}" in
    --serve|--test|--test-participation|--test-participation-disabled|--test-discovery|--test-discovery-disabled|--test-marketplace|--test-marketplace-disabled|--test-agreements|--test-agreements-disabled|--test-bookings|--test-bookings-disabled|--test-messaging|--test-messaging-disabled)
        action="$1"
        shift
        if [[ "$action" == --serve && "${1:-}" == --messaging && "${2:-}" == --live && $# == 2 ]]; then
            live=true
            set -- --messaging
        fi
        if [[ "$action" == --test-*-disabled ]]; then
            export AI_ASSISTANT_ENABLED=false AI_TRANSLATION_ENABLED=false AI_DEMO_ENABLED=false
        fi
        if [[ "$action" == --test* && $# -ne 0 ]]; then echo 'The browser check requires all scenarios.' >&2; exit 1; fi
        for arg in "$@"; do
            if [[ "$arg" != --scenario=* && "$arg" != --agreements && "$arg" != --bookings && "$arg" != --messaging ]]; then echo 'Use --scenario=name, --agreements, --bookings or --messaging [--live] with --serve.' >&2; exit 1; fi
        done
        ;;
    --expire)
        [[ $# == 1 ]]
        php artisan borututor:demo-seed --check
        exec php artisan bookings:expire
        ;;
    --prepare)
        [[ $# == 1 ]]
        php artisan borututor:demo-seed --check
        exec php artisan migrate --no-interaction
        ;;
    *) exec php artisan borututor:demo-seed "$@" ;;
esac

[[ ! -e public/hot && -f public/build/manifest.json ]] || { echo 'Use a production frontend build without Vite.' >&2; exit 1; }
php -r 'exit(@stream_socket_server("tcp://127.0.0.1:8014") ? 0 : 1);' || { echo 'Test port 8014 is already occupied.' >&2; exit 1; }
if [[ "$action" == --test-agreements* ]]; then set -- --agreements; fi
if [[ "$action" == --test-bookings* ]]; then set -- --bookings; fi
if [[ "$action" == --test-messaging* ]]; then set -- --messaging; fi
if [[ "$action" == --test-messaging || "$live" == true ]]; then
    php -r 'exit(@stream_socket_server("tcp://127.0.0.1:8087") ? 0 : 1);' || { echo 'Test socket port 8087 is already occupied.' >&2; exit 1; }
    REVERB_APP_ID="$(openssl rand -hex 8)"
    REVERB_APP_KEY="$(openssl rand -hex 16)"
    REVERB_APP_SECRET="$(openssl rand -hex 32)"
    export BROADCAST_CONNECTION=reverb REVERB_APP_ID REVERB_APP_KEY REVERB_APP_SECRET
    export REVERB_HOST=127.0.0.1 REVERB_PORT=8087 REVERB_SCHEME=http
    export REVERB_SERVER_HOST=127.0.0.1 REVERB_SERVER_PORT=8087 REVERB_ALLOWED_ORIGINS=localhost
fi
php artisan borututor:demo-seed --apply "$@"

SESSION_COOKIE="bt_demo_$(openssl rand -hex 16)"
export SESSION_COOKIE
web=
worker=
socket=
exercise=
stop_demo() {
    for pid in "$exercise" "$worker" "$socket" "$web"; do
        if [[ -n "$pid" ]]; then
            if [[ "$pid" == "$exercise" || ( "${#launcher[@]}" -gt 0 && "$pid" == "$web" ) ]]; then
                kill -TERM -- "-$pid" 2>/dev/null || true
            else
                kill "$pid" 2>/dev/null || true
            fi
            wait "$pid" 2>/dev/null || true
        fi
    done
}
trap stop_demo EXIT
trap 'exit 130' INT TERM
# The two-tab check needs concurrent HTTP handlers. Isolate this listener
# and its children in their own process group for bounded cleanup.
launcher=()
if [[ "$action" == --test-marketplace* || "$action" == --test-agreements* || "$action" == --test-bookings* || "${1:-}" == --messaging ]]; then
    launcher=(setsid env PHP_CLI_SERVER_WORKERS=4)
fi
(cd public && exec "${launcher[@]}" php -S 127.0.0.1:8014 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) >/dev/null 2>&1 &
web=$!
for ((attempt=0; attempt<50; attempt++)); do
    kill -0 "$web"
    if curl --silent --fail --noproxy '*' http://127.0.0.1:8014/up >/dev/null; then break; fi
    sleep 0.1
done
kill -0 "$web"
curl --silent --fail --noproxy '*' http://127.0.0.1:8014/up >/dev/null
if [[ "$action" == --test-messaging* ]]; then
    # This check starts and stops its own Reverb and drains the actual demo
    # queue at the experiment boundaries. Keep those children together.
    setsid node tests/Browser/messaging.mjs &
    exercise=$!
    wait "$exercise"
    exit
fi
if [[ "$live" == true ]]; then
    php artisan reverb:start --host=127.0.0.1 --port=8087 --quiet &
    socket=$!
    php -r 'for ($n=0;$n<50;$n++) { if (@fsockopen("127.0.0.1",8087)) exit(0); usleep(100000); } exit(1);'
    kill -0 "$socket"
    echo 'Live demo enabled on loopback. Open localhost, as the socket restricts browser origins.'
fi
php artisan queue:work database --queue=demo --sleep=1 --tries=1 --quiet &
worker=$!
if [[ "$action" == --test ]]; then
    node tests/Browser/demo.mjs
elif [[ "$action" == --test-participation* ]]; then
    node tests/Browser/participation.mjs
elif [[ "$action" == --test-discovery* ]]; then
    node tests/Browser/discovery.mjs
elif [[ "$action" == --test-marketplace* ]]; then
    node tests/Browser/marketplace.mjs
elif [[ "$action" == --test-agreements* ]]; then
    node tests/Browser/agreements.mjs
elif [[ "$action" == --test-bookings* ]]; then
    node tests/Browser/bookings.mjs
else
    echo 'Demo sign-in: http://localhost:8014/login. Press Ctrl+C to stop the server and worker.'
    wait -n
fi
