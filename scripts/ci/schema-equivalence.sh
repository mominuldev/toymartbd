#!/usr/bin/env bash
# Proves database/schema/mysql-schema.sql builds the same database as the full migration history
# (AUDIT D-12, 02-database.md §4.3 step 4). Two fresh databases on the same MySQL server:
#
#   A  every migration from the first, the dump ignored        (how existing databases got here)
#   B  the dump, then the migrations newer than it              (how a fresh install gets here)
#
# Then ReferenceDataSeeder on both (as every deploy does), and these must be identical:
# mysqldump --no-data, information_schema columns, indexes, foreign keys and check constraints,
# the migrations table, and the reference rows. Any difference fails.
#
# Needs: php, mysql and mysqldump clients matching the server, and DB_HOST/DB_PORT/DB_USERNAME/
# DB_PASSWORD in the environment. Creates and drops eq_history and eq_dump only.
set -euo pipefail

: "${DB_HOST:?}" "${DB_PORT:?}" "${DB_USERNAME:?}"
export MYSQL_PWD="${DB_PASSWORD:-}"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

sql() { mysql -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USERNAME" -N -B "$@"; }

build() {
  local db="$1"; shift
  sql -e "DROP DATABASE IF EXISTS \`$db\`; CREATE DATABASE \`$db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci"
  DB_CONNECTION=mysql DB_DATABASE="$db" php artisan migrate --force --no-interaction "$@" >/dev/null
  DB_CONNECTION=mysql DB_DATABASE="$db" php artisan db:seed --class='Database\Seeders\ReferenceDataSeeder' --force --no-interaction >/dev/null
}

snapshot() {
  local db="$1" out="$work/$1"
  mysqldump -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USERNAME" --no-data --skip-comments --skip-dump-date --no-tablespaces --column-statistics=0 --set-gtid-purged=OFF "$db" 2>/dev/null \
    | sed -E 's/ AUTO_INCREMENT=[0-9]+//' > "$out.ddl"
  sql -e "SELECT table_name, column_name, ordinal_position, column_type, is_nullable, column_default, extra, character_set_name, collation_name, generation_expression, column_comment
          FROM information_schema.columns WHERE table_schema='$db' ORDER BY 1, 3" > "$out.columns"
  sql -e "SELECT table_name, index_name, non_unique, seq_in_index, column_name, sub_part, index_type, expression
          FROM information_schema.statistics WHERE table_schema='$db' ORDER BY 1, 2, 4" > "$out.indexes"
  sql -e "SELECT rc.table_name, rc.constraint_name, k.column_name, rc.referenced_table_name, k.referenced_column_name, rc.update_rule, rc.delete_rule
          FROM information_schema.referential_constraints rc
          JOIN information_schema.key_column_usage k ON k.constraint_schema = rc.constraint_schema AND k.constraint_name = rc.constraint_name AND k.table_name = rc.table_name
          WHERE rc.constraint_schema='$db' ORDER BY 1, 2, k.ordinal_position" > "$out.fks"
  sql -e "SELECT tc.table_name, cc.constraint_name, cc.check_clause FROM information_schema.check_constraints cc
          JOIN information_schema.table_constraints tc ON tc.constraint_schema = cc.constraint_schema AND tc.constraint_name = cc.constraint_name
          WHERE cc.constraint_schema='$db' ORDER BY 1, 2" > "$out.checks"
  sql -e "SELECT migration FROM \`$db\`.migrations ORDER BY migration" > "$out.migrations"
  sql "$db" -e "
    SELECT 'payment_gateways', code, name, is_active, verified, sandbox, position FROM payment_gateways ORDER BY code;
    SELECT 'courier_providers', code, name, name_bn, is_active, verified FROM courier_providers ORDER BY code;
    SELECT 'stock_locations', code, name, name_bn, is_default, is_active FROM stock_locations ORDER BY code;
    SELECT 'media_folders', system_key, name, name_key, position FROM media_folders ORDER BY system_key;
    SELECT 'notification_templates', \`key\`, channel, MD5(CONCAT_WS('|', subject_en, subject_bn, preheader_en, preheader_bn, body_en, body_bn, provider_template)),
           chars_en, chars_bn, segments_en, segments_bn, is_active FROM notification_templates ORDER BY \`key\`, channel;" > "$out.reference"
}

if [ ! -f database/schema/mysql-schema.sql ]; then
  echo "::error::database/schema/mysql-schema.sql is missing"; exit 1
fi

echo "A: full migration history (dump ignored)…"
build eq_history --schema-path="$work/no-dump.sql"
echo "B: schema dump, then newer migrations…"
build eq_dump
snapshot eq_history
snapshot eq_dump

status=0
for part in ddl columns indexes fks checks migrations reference; do
  if diff -u "$work/eq_history.$part" "$work/eq_dump.$part" > "$work/$part.diff"; then
    echo "  $part: identical ($(wc -l < "$work/eq_history.$part" | tr -d ' ') lines)"
  else
    echo "::error::schema dump differs from the migration history: $part"
    head -n 60 "$work/$part.diff"
    status=1
  fi
done

sql -e "DROP DATABASE eq_history; DROP DATABASE eq_dump"
[ "$status" -eq 0 ] && echo "The schema dump builds the same database as the migration history."
exit "$status"
