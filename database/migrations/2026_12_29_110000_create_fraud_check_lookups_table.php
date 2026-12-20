<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cached answers of a fraud-check aggregator (DATABASE-DESIGN §3.6a, rules 24, 33b): one row per
 * successful lookup of one phone. Verified EXTERNAL data with its retrieval time — shown beside
 * our risk score, never blended into it. A failed lookup writes nothing (an unanswered phone is
 * not a clean phone). Append-only in practice; old rows are pruned by age.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fraud_check_lookups', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 30)->comment('bdcourier');
            $table->string('phone', 20)->comment('E.164');
            $table->unsignedInteger('total_parcels')->comment('counted couriers only');
            $table->unsignedInteger('total_delivered');
            $table->unsignedInteger('total_returned');
            $table->json('couriers')->comment('per-courier rows as parsed');
            $table->json('reports')->nullable()->comment('other merchants\' reports, no names');
            $table->timestamp('fetched_at');
            $table->timestamps();

            $table->index(['source', 'phone', 'fetched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_check_lookups');
    }
};
