<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * RefreshDatabase, always built from the full migration history. On MySQL, `migrate:fresh` would
 * otherwise load database/schema/mysql-schema.sql and skip the data migrations, so the MySQL
 * group would test a database with no default stock location (AUDIT D-12). The dump is proved
 * equal to the history by its own CI job (scripts/ci/schema-equivalence.sh); the tests keep
 * running on exactly what every existing database ran.
 */
trait RefreshDatabaseFromHistory
{
    use RefreshDatabase {
        migrateFreshUsing as private refreshDatabaseMigrateFreshUsing;
    }

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return [
            ...$this->refreshDatabaseMigrateFreshUsing(),
            '--schema-path' => base_path('tests/Support/no-schema-dump.sql'),
        ];
    }
}
