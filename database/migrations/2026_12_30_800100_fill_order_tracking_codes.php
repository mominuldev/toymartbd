<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives every existing order a tracking code (audit S-2), 500 orders per statement batch.
 *
 * The generator is frozen here (alphabet and length as of 2026-12-21) so a later change to
 * TrackingCode cannot change what this did. Only rows without a code are touched, so a re-run
 * — or a run after orders were placed with the new code — changes nothing.
 */
return new class extends Migration
{
    private const string ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function up(): void
    {
        DB::table('orders')->whereNull('tracking_code')->select('id')->orderBy('id')
            ->chunkById(500, function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('orders')->where('id', $order->id)->whereNull('tracking_code')
                        ->update(['tracking_code' => self::code()]);
                }
            });
    }

    public function down(): void
    {
        // Nothing: the previous migration's down() drops the column.
    }

    private static function code(): string
    {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= self::ALPHABET[random_int(0, 31)];
        }

        return $code;
    }
};
