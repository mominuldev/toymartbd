<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facebook Page comments, F6 (docs/_design/10-inbox-free-replies.md §13): one row per comment under a
 * Page post (`external_id` unique: the webhook is idempotent per comment). `action` is what the free
 * rules decided (answer | thanks | hide_phone | hide_blocked | delete_blocked | hide_complaint) and
 * `status` where it stands (to_check until the provider confirms; answered | hidden | deleted | done;
 * needs_you for a person). A phone written in the comment is kept E.164 in `phone` (rule 30) and only
 * ever shown masked (rule 20). Comments by the Page itself are never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_comments', function (Blueprint $table): void {
            $table->id();
            $table->string('external_id', 191)->unique()->comment('Graph comment id');
            $table->foreignId('post_id')->constrained('inbox_posts')->cascadeOnDelete();
            $table->string('parent_external_id', 191)->nullable()->comment('the comment replied to; null under the post');
            $table->string('commenter_id', 191)->nullable()->comment('page-scoped id of the person');
            $table->string('commenter_name', 191)->nullable();
            $table->text('message')->nullable();
            $table->dateTime('commented_at');
            $table->string('kind', 12)->default('other')->comment('question | praise | complaint | junk | other');
            $table->string('status', 12)->default('to_check')->comment('to_check | answered | needs_you | hidden | deleted | done');
            $table->string('action', 16)->nullable()->comment('what the free rules decided');
            $table->foreignId('saved_reply_id')->nullable()->constrained('saved_replies')->nullOnDelete();
            $table->string('public_reply_text', 1000)->nullable();
            $table->foreignId('public_reply_by')->nullable()->comment('null = sent by the free rules')->constrained('users')->nullOnDelete();
            $table->string('public_reply_id', 191)->nullable();
            $table->dateTime('public_replied_at')->nullable();
            $table->string('private_reply_text', 2000)->nullable();
            $table->string('private_reply_id', 191)->nullable();
            $table->dateTime('private_replied_at')->nullable();
            $table->boolean('is_hidden')->default(false)->comment('hidden on Facebook, as last confirmed');
            $table->boolean('phone_hidden')->default(false)->comment('hidden because it held a phone number');
            $table->string('phone', 20)->nullable()->comment('E.164; never shown in full (rule 20)');
            $table->foreignId('customer_id')->nullable()->comment('an existing customer with that phone')->constrained('customers')->nullOnDelete();
            $table->dateTime('liked_at')->nullable();
            $table->dateTime('removed_at')->nullable()->comment('removed on Facebook by its author or by us');
            $table->string('last_error', 191)->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('checked_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'id']);
            $table->index(['checked_at', 'id']);
            $table->index(['kind', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_comments');
    }
};
