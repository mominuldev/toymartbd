<?php

declare(strict_types=1);

use Database\Seeders\DeliverySeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

/*
 * Audit D-12: a fresh MySQL install built from database/schema/mysql-schema.sql marks every
 * migration in the dump as run without running it, so the rows those migrations insert must come
 * from ReferenceDataSeeder — the same rows, idempotently, never overwriting an owner's change.
 */

/** @return array<string, list<array<string, mixed>>> the reference rows, without ids and timestamps */
function referenceRows(): array
{
    $tables = [
        'payment_gateways' => ['code', 'name', 'is_active', 'verified', 'sandbox', 'position'],
        'courier_providers' => ['code', 'name'],
        'stock_locations' => ['code', 'name', 'name_bn', 'is_default', 'is_active'],
        'media_folders' => ['system_key', 'name', 'name_key', 'position'],
        'notification_templates' => ['key', 'channel', 'body_en', 'body_bn', 'provider_template', 'chars_en', 'chars_bn', 'segments_en', 'segments_bn'],
    ];

    $rows = [];
    foreach ($tables as $table => $columns) {
        $rows[$table] = DB::table($table)->orderBy($columns[0])->when($table === 'notification_templates', fn ($q) => $q->orderBy('channel'))
            ->get($columns)->map(fn (object $row): array => array_map(
                static fn (mixed $v): mixed => is_bool($v) ? (int) $v : $v,
                (array) $row,
            ))->all();
    }

    return $rows;
}

it('supplies exactly the rows the data migrations insert', function (): void {
    $fromMigrations = referenceRows();
    expect($fromMigrations['payment_gateways'])->toHaveCount(3)
        ->and($fromMigrations['stock_locations'])->toHaveCount(1)
        ->and($fromMigrations['media_folders'])->not->toBeEmpty()
        ->and($fromMigrations['notification_templates'])->not->toBeEmpty();

    foreach (array_keys($fromMigrations) as $table) {
        DB::table($table)->delete();
    }
    $this->seed(ReferenceDataSeeder::class);
    $seeded = referenceRows();

    // Couriers: the migrations add carrybee and redx; DeliverySeeder (always the source on a fresh
    // install) has every provider, so the seeded set holds the migrations' rows and the rest.
    expect($seeded['courier_providers'])->toEqualCanonicalizing(array_map(
        static fn (array $p): array => ['code' => $p['code'], 'name' => $p['name']],
        DeliverySeeder::PROVIDERS,
    ));
    foreach ($fromMigrations['courier_providers'] as $row) {
        expect($seeded['courier_providers'])->toContain($row);
    }
    unset($seeded['courier_providers'], $fromMigrations['courier_providers']);

    expect($seeded)->toEqual($fromMigrations);
});

it('is idempotent and keeps what an owner changed', function (): void {
    $this->seed(ReferenceDataSeeder::class);
    DB::table('payment_gateways')->where('code', 'bkash')->update(['is_active' => true, 'sandbox' => false]);
    DB::table('stock_locations')->where('code', 'main')->update(['name' => 'Mirpur store']);
    DB::table('notification_templates')->where('key', 'order.placed')->update(['body_en' => 'Edited by the owner {order_number}']);
    $before = referenceRows();

    $this->seed(ReferenceDataSeeder::class);
    $this->seed(ReferenceDataSeeder::class);

    expect(referenceRows())->toEqual($before);
});

it('never makes a second default stock location', function (): void {
    DB::table('stock_locations')->where('code', 'main')->update(['code' => 'mirpur']);

    $this->seed(ReferenceDataSeeder::class);

    expect(DB::table('stock_locations')->where('is_default', true)->pluck('code')->all())->toBe(['mirpur'])
        ->and(DB::table('stock_locations')->where('code', 'main')->value('is_default'))->toBeFalsy();
});
