<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Notification\Actions\SyncDefaultTemplates;
use Illuminate\Database\Seeder;

/**
 * Every catalog notification template that has no row yet (six migrations call the same Action;
 * a fresh install built from the schema dump skips them — audit D-12). Never overwrites a row:
 * an admin's edit wins.
 */
final class NotificationTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        app(SyncDefaultTemplates::class)->handle();
    }
}
