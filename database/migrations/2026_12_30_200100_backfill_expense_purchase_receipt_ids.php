<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Data, kept apart from the schema change: link each landed-cost expense booked before
// 2026_12_30_200000 to its receipt. BookThirdPartyLandedCosts wrote its description as
// "{GRN number} · {PO number} landed costs: …", and GRN numbers are unique. Only the oldest
// expense per receipt is linked, so a duplicate the old LIKE check let through stays
// visible (unlinked) for an accountant to void. Forward-only: down() leaves the links.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('purchase_receipts')->whereNotNull('number')->orderBy('id')->select(['id', 'number'])
            ->chunkById(500, function ($receipts): void {
                foreach ($receipts as $receipt) {
                    $prefix = addcslashes((string) $receipt->number.' · ', '\\%_');
                    $expenseId = DB::table('expenses')
                        ->whereNull('purchase_receipt_id')
                        ->where('description', 'like', $prefix.'%')
                        ->orderBy('id')
                        ->value('id');

                    if ($expenseId !== null) {
                        DB::table('expenses')->where('id', $expenseId)->update(['purchase_receipt_id' => $receipt->id]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Forward-only data migration.
    }
};
