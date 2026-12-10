<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product Journey phase 5: one cross-department comment thread per Journey.
 * Additive table, no foreign keys (same convention as the other vd_* tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_journey_comments')) {
            Schema::create('vd_journey_comments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('case_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('author_dept', 12)->nullable(); // PRNI | RNI | PIE | QA | PPIC
                $table->unsignedTinyInteger('stage')->nullable(); // 1-6 strip stage this is about
                $table->text('body');
                $table->json('mentioned_depts')->nullable();
                $table->timestamps();
                $table->index(['case_id', 'created_at'], 'idx_vd_journey_comments_case');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vd_journey_comments');
    }
};
