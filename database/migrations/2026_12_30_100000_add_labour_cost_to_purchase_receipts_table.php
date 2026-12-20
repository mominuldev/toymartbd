<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Labour (loading/unloading, porters) as its own landed cost on a receipt (owner request 2026-12-20),
// beside freight (shown as "Transport"), customs/duty and other. Additive with a default: existing
// receipts read as zero labour — any labour they carried stays in `other_cost` — so no backfill.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $table): void {
            $table->decimal('labour_cost', 14, 2)->default(0)->after('freight');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $table): void {
            $table->dropColumn('labour_cost');
        });
    }
};
