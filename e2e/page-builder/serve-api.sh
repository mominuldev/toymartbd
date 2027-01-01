#!/bin/sh
# The real Laravel app with a fresh, seeded SQLite database and its own build of the admin.
# PB_KEEP=1 keeps the database and the bundle of the last run.
set -e
. "$(dirname "$0")/env.sh"
cd "$ROOT"

if [ -z "$PB_KEEP" ] || [ ! -f "$RUN/seeded" ]; then
    rm -rf "$RUN/storage" "$RUN/seeded" "$DB_DATABASE" "$DB_DATABASE-wal" "$DB_DATABASE-shm"
    mkdir -p "$RUN/public" "$RUN/storage/app/public" "$RUN/storage/app/private" "$RUN/storage/framework/cache/data" "$RUN/storage/framework/sessions" "$RUN/storage/framework/views" "$RUN/storage/logs"
    touch "$DB_DATABASE"

    # Never migrate anything but the file made a line ago.
    CONNECTED="$("$PHP_BIN" artisan tinker --execute='echo DB::connection()->getDriverName()."|".DB::connection()->getDatabaseName();' 2>/dev/null | tail -1)"
    [ "$CONNECTED" = "sqlite|$DB_DATABASE" ] || { echo "Refusing to migrate: connected to '$CONNECTED'" >&2; exit 1; }

    # No storefront while seeding: it is not up yet.
    STOREFRONT_URL= "$PHP_BIN" artisan migrate:fresh --seed --force >"$RUN/seed.log" 2>&1 || { tail -40 "$RUN/seed.log" >&2; exit 1; }
    for SEEDER in DemoStaffSeeder DemoContentSeeder; do
        STOREFRONT_URL= "$PHP_BIN" artisan db:seed --class="$SEEDER" --force >>"$RUN/seed.log" 2>&1 || { tail -40 "$RUN/seed.log" >&2; exit 1; }
    done
    touch "$RUN/seeded"
fi

# A document root of its own. `public/hot` of a running `npm run dev` would switch this app to that
# dev server, and `public/storage` holds the developer's uploads.
ln -sfn "$RUN/storage/app/public" "$RUN/public/storage"
cp public/favicon.ico public/favicon-32.png public/apple-touch-icon.png "$RUN/public/"
cat >"$RUN/public/index.php" <<PHP
<?php
define('LARAVEL_START', microtime(true));
require '$ROOT/vendor/autoload.php';
\$app = require_once '$ROOT/bootstrap/app.php';
\$app->usePublicPath(__DIR__)->useStoragePath('$RUN/storage');
\$app->handleRequest(Illuminate\Http\Request::capture());
PHP
if [ -z "$PB_KEEP" ] || [ ! -f "$RUN/public/build/manifest.json" ]; then
    npx vite build --outDir "$RUN/public/build" --emptyOutDir >"$RUN/vite.log" 2>&1 || { tail -40 "$RUN/vite.log" >&2; exit 1; }
fi

# Several workers: the storefront reads the API while the admin waits for its own answer.
cd "$RUN/public"
PHP_CLI_SERVER_WORKERS=4 exec "$PHP_BIN" -S "localhost:$PB_API_PORT" "$ROOT/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"
