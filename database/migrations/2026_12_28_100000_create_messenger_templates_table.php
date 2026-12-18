<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messenger utility templates created on the store's Facebook Page (docs/api/inbox.md,
 * "Messenger utility messages"). One row per order-update template, language and body version:
 * the Meta name carries a hash of the body, so editing the WhatsApp copy makes a new template
 * rather than changing an approved one, and a row whose body is no longer current is simply
 * not used. `status` is a WhatsAppApprovalStatus value (Meta's template statuses are the same
 * set on both products). Written only by SyncMessengerTemplates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messenger_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('template_key', 64)->comment('notification_templates.key');
            $table->string('locale', 5)->comment('en | bn');
            $table->string('meta_name', 128);
            $table->string('meta_language', 16);
            $table->string('meta_template_id', 64)->nullable();
            $table->string('status', 16)->comment('WhatsAppApprovalStatus');
            $table->text('body')->comment('Exactly what was sent to Meta');
            $table->string('error', 500)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['meta_name', 'meta_language']);
            $table->index(['template_key', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messenger_templates');
    }
};
