<?php

declare(strict_types=1);

/*
 * database/schema/mysql-schema.sql is what a fresh MySQL install is built from (AUDIT D-12, §6).
 * Its `migrations` rows must name real files, in the same order as the files, and it must not
 * fall far behind: re-dump at each phase gate (docs/DATABASE-DESIGN.md, "Schema dump"). Whether
 * the dump builds the same database as the history is proved on MySQL by
 * scripts/ci/schema-equivalence.sh in CI.
 */

const SCHEMA_DUMP = __DIR__.'/../../../database/schema/mysql-schema.sql';
const MAX_MIGRATIONS_AFTER_DUMP = 30;

/** @return list<string> */
function dumpedMigrations(): array
{
    preg_match_all("/^INSERT INTO `migrations` \\(`id`, `migration`, `batch`\\) VALUES \\(\\d+,'([^']+)',\\d+\\);$/m", (string) file_get_contents(SCHEMA_DUMP), $m);

    return $m[1];
}

/** @return list<string> */
function migrationFiles(): array
{
    $files = array_map(static fn (string $f): string => basename($f, '.php'), glob(__DIR__.'/../../../database/migrations/*.php') ?: []);
    sort($files, SORT_STRING);

    return $files;
}

it('lists exactly the migration files up to its newest entry, in file order', function (): void {
    $dumped = dumpedMigrations();
    expect($dumped)->not->toBeEmpty();

    $last = end($dumped);
    $upToLast = array_values(array_filter(migrationFiles(), static fn (string $f): bool => strcmp($f, $last) <= 0));

    expect($dumped)->toBe($upToLast);
});

it('is no more than '.MAX_MIGRATIONS_AFTER_DUMP.' migrations behind', function (): void {
    $dumped = dumpedMigrations();
    $newer = array_diff(migrationFiles(), $dumped);

    expect(count($newer))->toBeLessThanOrEqual(MAX_MIGRATIONS_AFTER_DUMP, 'Re-dump the schema: see docs/DATABASE-DESIGN.md, "Schema dump".');
});

it('carries no data rows except the migrations table', function (): void {
    preg_match_all('/^INSERT INTO `([^`]+)`/m', (string) file_get_contents(SCHEMA_DUMP), $m);

    expect(array_values(array_unique($m[1])))->toBe(['migrations']);
});
