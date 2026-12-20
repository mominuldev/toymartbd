<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The purchase receipt a third-party landed-cost expense was booked for (AUDIT D-9). It replaces
// the old idempotency check, a LIKE on the editable description, with a UNIQUE key, so a replayed
// event after an edit cannot create a second capitalised expense. Expand-only: nullable, and the
// existing rows are linked by the separate backfill migration that follows.
// Named after the newest migration, not today's date, so it also sorts last on a fresh install (AUDIT D-15).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('purchase_receipt_id')->nullable()->unique()->after('shipment_id')
                ->constrained('purchase_receipts');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('purchase_receipt_id');
        });
    }
};
