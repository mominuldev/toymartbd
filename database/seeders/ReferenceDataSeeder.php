<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The rows the application cannot run without, which migrations used to insert (audit D-12,
 * docs/audits/full-review-2026-12/02-database.md §3.3): payment gateways, courier providers and
 * delivery defaults, the default stock location, the media library's system folders, and the
 * notification templates.
 *
 * Since `database/schema/mysql-schema.sql` exists, a fresh MySQL install loads that dump and marks
 * every migration in it as run without running it, so this seeder is where those rows come from.
 * Existing databases already have them. Each seeder inserts what is missing and never overwrites
 * an owner's change, so this runs on every deploy.
 */
final class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PaymentGatewaysSeeder::class);
        $this->call(DeliverySeeder::class);
        $this->call(StockLocationsSeeder::class);
        $this->call(MediaFoldersSeeder::class);
        $this->call(NotificationTemplatesSeeder::class);
    }
}
