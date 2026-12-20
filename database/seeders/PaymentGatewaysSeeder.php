<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The payment gateway rows (docs/api/payments.md). Three migrations insert them too
 * (2026_11_20_600000 sslcommerz, 2026_12_11_100000 paystation, 2026_12_17_100000 bkash); a fresh
 * install built from database/schema/mysql-schema.sql skips those, so this supplies the rows
 * (audit D-12). Inserts a missing code only — never touches a row an owner configured (active
 * flag, sandbox, credentials). Every gateway starts inactive and unverified.
 */
final class PaymentGatewaysSeeder extends Seeder
{
    /** @var list<array{code: string, name: string, position: int}> */
    public const array GATEWAYS = [
        ['code' => 'sslcommerz', 'name' => 'SSLCommerz', 'position' => 1],
        ['code' => 'paystation', 'name' => 'PayStation', 'position' => 2],
        ['code' => 'bkash', 'name' => 'bKash', 'position' => 3],
    ];

    public function run(): void
    {
        foreach (self::GATEWAYS as $gateway) {
            if (DB::table('payment_gateways')->where('code', $gateway['code'])->exists()) {
                continue;
            }
            DB::table('payment_gateways')->insert([
                ...$gateway,
                'is_active' => false,
                'verified' => false,
                'sandbox' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
