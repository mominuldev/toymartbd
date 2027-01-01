#!/bin/sh
# Environment of the page builder integration run (real API + real admin + real storefront).
# Sourced, not run, by serve-api.sh, serve-storefront.sh and artisan.sh. Every connection is set here on
# purpose: a developer's .env points at a real MySQL, Redis, Reverb and Meilisearch.
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"
export PB_API_PORT="${PB_API_PORT:-8125}" PB_STOREFRONT_PORT="${PB_STOREFRONT_PORT:-3825}"
# Database, uploads, sessions, cache, document root and admin bundle of this run. Safe to delete.
RUN="${PB_RUN_DIR:-${TMPDIR:-/tmp}/tm-page-builder}"
API="http://localhost:$PB_API_PORT"
SHOP="http://localhost:$PB_STOREFRONT_PORT"

export LARAVEL_STORAGE_PATH="$RUN/storage"
# A cached config would win over everything below: look for it where none is ever written.
export APP_CONFIG_CACHE="$RUN/no-config-cache.php" APP_ROUTES_CACHE="$RUN/no-routes-cache.php" APP_EVENTS_CACHE="$RUN/no-events-cache.php"
export APP_ENV=local APP_DEBUG=false APP_URL="$API"
export DB_CONNECTION=sqlite DB_DATABASE="$RUN/pb.sqlite" DB_URL= DB_BUSY_TIMEOUT=10000 DB_JOURNAL_MODE=WAL
# Dead addresses: nothing in this run may reach the developer's servers, even by mistake.
export DB_HOST=127.0.0.1 DB_PORT=1 REDIS_HOST=127.0.0.1 REDIS_PORT=1 REDIS_URL= MEILISEARCH_HOST=http://127.0.0.1:1
export SESSION_DRIVER=file SESSION_DOMAIN= CACHE_STORE=file QUEUE_CONNECTION=sync BROADCAST_CONNECTION=log SCOUT_DRIVER=null
export FILESYSTEM_DISK=local MAIL_MAILER=log SMS_DRIVER=log LOG_CHANNEL=single LOG_LEVEL=debug SENTRY_LARAVEL_DSN= SENTRY_ADMIN_DSN=
export SANCTUM_STATEFUL_DOMAINS="localhost:$PB_API_PORT"
export STOREFRONT_URL="$SHOP"
export STOREFRONT_REVALIDATE_SECRET=pb-e2e-revalidate-secret-4Tn7Qz STOREFRONT_SHOPPER_IP_SECRET=pb-e2e-shopper-ip-secret-0123456789abcdef
export AUTH_LOGIN_PER_MINUTE=600 AUTH_LOGIN_PER_ACCOUNT_PER_15_MIN=2000 ADMIN_API_PER_MINUTE=6000 TWO_FACTOR_ENFORCE=false
# The demo catalogue and pages with their pictures; no orders, staff history or inbox.
export DEMO_SEED_IMAGES="${DEMO_SEED_IMAGES:-true}" DEMO_SEED_TRANSACTIONS=false DEMO_SEED_BRANCHES=false DEMO_SEED_INBOX=false
# The admin bundle without Reverb: a key from .env would connect it to the developer's Reverb server.
export VITE_REVERB_APP_KEY= SENTRY_AUTH_TOKEN=
