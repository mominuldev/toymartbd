<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * The suite wipes the database it runs on (RefreshDatabase → migrate:fresh). A cached config
 * (bootstrap/cache/config.php) makes Laravel ignore phpunit.xml's SQLite settings, and on
 * 2026-12-22 that wiped a developer's local `toymartbd` database. So the suite refuses to
 * start unless it is pointed at a throwaway database: SQLite, or a MySQL database whose name
 * ends in `_testing` (what CI and `make test-mysql` use).
 */
final class ThrowawayDatabase
{
    public static function assert(string $driver, string $database, bool $configCached): void
    {
        if ($driver === 'sqlite') {
            return;
        }

        if (str_ends_with($database, '_testing')) {
            return;
        }

        $hint = $configCached
            ? ' The config is cached (bootstrap/cache/config.php), which overrides phpunit.xml: run `php artisan config:clear`.'
            : '';

        throw new RuntimeException(sprintf(
            'Refusing to run tests on the %s database "%s": the suite wipes the database it runs on. Use SQLite or a database whose name ends in "_testing".%s',
            $driver,
            $database,
            $hint,
        ));
    }
}
