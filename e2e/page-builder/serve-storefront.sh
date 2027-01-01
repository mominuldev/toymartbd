#!/bin/sh
# The real Next.js storefront, built in production mode into a folder of its own against the API of this run.
# PB_KEEP=1 reuses the last build. The repository is the sibling folder, or STOREFRONT_DIR.
set -e
. "$(dirname "$0")/env.sh"
STOREFRONT_DIR="${STOREFRONT_DIR:-$ROOT/../toymartbd-storefront}"
cd "$STOREFRONT_DIR"
# A second run beside this one (PB_API_PORT, PB_STOREFRONT_PORT, PB_RUN_DIR) needs a build of its own: it holds the addresses.
DIST="${PB_DIST_DIR:-.next-page-builder}"

export API_URL="$API" ADMIN_URL="$API" SITE_URL="$SHOP" MEDIA_ORIGINS= NEXT_DIST_DIR="$DIST" NEXT_TELEMETRY_DISABLED=1
# Database\Seeders\DatabaseSeeder::LOCAL_STOREFRONT_TOKEN
export STOREFRONT_API_TOKEN=local-dev-storefront-token SENTRY_DSN= NEXT_PUBLIC_SENTRY_DSN= STOREFRONT_MAINTENANCE=

if [ -z "$PB_KEEP" ] || [ ! -f "$DIST/BUILD_ID" ]; then
    i=0
    until curl -fsS "$API/up" >/dev/null 2>&1; do i=$((i + 1)); [ $i -lt 300 ] || { echo "The API did not start" >&2; exit 1; }; sleep 1; done
    # `next build` adds its folder to tsconfig.json and next-env.d.ts, and the CSS is generated in place: put all back.
    KEEP="$RUN/storefront-files"
    mkdir -p "$KEEP"
    for f in tsconfig.json next-env.d.ts app/globals.css; do [ ! -f "$f" ] || cp -p "$f" "$KEEP/$(basename "$f")"; done
    restore() { for f in tsconfig.json next-env.d.ts app/globals.css; do [ ! -f "$KEEP/$(basename "$f")" ] || cp -p "$KEEP/$(basename "$f")" "$f"; done; }
    trap restore EXIT INT TERM
    rm -rf "$DIST"
    npm run css >"$RUN/next.log" 2>&1
    NEXT_BUILD_CPUS="${NEXT_BUILD_CPUS:-2}" npx next build >>"$RUN/next.log" 2>&1 || { tail -60 "$RUN/next.log" >&2; exit 1; }
    restore
    trap - EXIT INT TERM
fi
exec npx next start --hostname localhost --port "$PB_STOREFRONT_PORT"
