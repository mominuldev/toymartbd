<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The default stock location `main`, which migration 2026_11_14_200000 also inserts. A fresh
 * install built from the schema dump skips that migration, so this supplies the row (audit D-12).
 * Inserts it only when no location with that code exists; it becomes the default only when no
 * other location already is. Never renames or reactivates an existing row.
 */
final class StockLocationsSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('stock_locations')->where('code', 'main')->exists()) {
            return;
        }

        DB::table('stock_locations')->insert([
            'code' => 'main',
            'name' => 'Main warehouse',
            'name_bn' => 'প্রধান গুদাম',
            'is_default' => ! DB::table('stock_locations')->where('is_default', true)->exists(),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
