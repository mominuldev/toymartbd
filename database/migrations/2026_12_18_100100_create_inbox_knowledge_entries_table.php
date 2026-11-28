<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The AI auto-reply's custom knowledge base (owner request 2026-11-28): short articles the owner
 * writes — FAQs, policies, delivery and payment rules — in Bangla or English. For each customer
 * message the most relevant active articles are given to the AI as facts (ShopFacts-style
 * retrieval by words in the title, keywords and text). Not the legacy cms faq_items (rule 34a).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_knowledge_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 160);
            $table->string('keywords', 300)->nullable()->comment('extra words customers use, comma separated');
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_knowledge_entries');
    }
};
