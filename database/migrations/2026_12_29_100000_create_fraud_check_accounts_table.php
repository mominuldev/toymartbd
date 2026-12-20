<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A courier fraud-check aggregator account (DATABASE-DESIGN §3.6a): today only BD Courier, which
 * answers one phone's delivery history at every courier through its own published, key-based API.
 * `credentials` (api_key, base_url) is encrypted at rest and never leaves the server (rule 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fraud_check_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique()->comment('bdcourier');
            $table->text('credentials')->nullable()->comment('encrypted:array — api_key, base_url');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_check_accounts');
    }
};
