<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F2 (docs/_design/10-inbox-free-replies.md): a shared saved reply may answer by itself, free —
 * when a customer writes one of its trigger lines. Off by default; the table is new (F1), so the
 * column is added with its default in one step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_replies', function (Blueprint $table): void {
            $table->boolean('auto_send')->default(false)->after('owner_user_id')->comment('answer matching customer messages by itself (shared replies only)');
        });
    }

    public function down(): void
    {
        Schema::table('saved_replies', function (Blueprint $table): void {
            $table->dropColumn('auto_send');
        });
    }
};
