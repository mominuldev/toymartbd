<?php

declare(strict_types=1);

use Database\Seeders\DeliverySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Carrybee courier driver (P10, docs/api/couriers.md). DeliverySeeder adds the row on a fresh
 * install; an existing database never re-runs it, so this inserts the same row — inactive and
 * unverified (rule 33a) — only when it is missing. Insert-only: an owner's edits are never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('courier_providers')->where('code', 'carrybee')->exists()) {
            return;
        }

        $row = collect(DeliverySeeder::PROVIDERS)->firstWhere('code', 'carrybee');
        if ($row === null) {
            return;
        }

        DB::table('courier_providers')->insert([...$row, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Only a row nothing has used: a booked shipment or saved keys keep it.
        DB::table('courier_providers')
            ->where('code', 'carrybee')
            ->whereNull('credentials')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('shipments')->whereColumn('shipments.provider_id', 'courier_providers.id'))
            ->delete();
    }
};
