#!/bin/sh
# artisan inside the integration run: sh e2e/page-builder/artisan.sh toymart:content:publish-due
. "$(dirname "$0")/env.sh"
cd "$ROOT"
exec "$PHP_BIN" artisan "$@"
