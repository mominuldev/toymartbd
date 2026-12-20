<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `orders.tracking_code` (audit S-2, owner decision 2026-12-21): the six-character code public
 * tracking asks for beside the order number and the last 4 phone digits (rule 22).
 *
 * Expand step: nullable, so the add is an instant metadata change on MySQL 8.4 (no table copy,
 * no lock on `orders`). The next migration fills existing orders; new orders get one at creation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->char('tracking_code', 6)->nullable()->after('number')
                ->comment('Six characters, no 0/O/1/I; asked for by public tracking with the last 4 phone digits');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('tracking_code');
        });
    }
};
