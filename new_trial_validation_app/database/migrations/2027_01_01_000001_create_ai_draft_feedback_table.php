<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per AI draft shown to a person (kind = which feature, e.g. feedback_loop_draft), with the
     * anonymised facts that were sent, the draft text, and the rater's thumbs up/down + short correction.
     * Thumbs-up rows rated by a trusted role become the golden set (`ai:export-golden`): few-shot
     * examples and an eval set for prompt changes. Facts never carry people names; the rater is a
     * pseudonym (user_ref) plus the role/department so trust can be decided later.
     *
     * Brand-new Laravel-only table (no legacy impact); the hasTable guard keeps it idempotent.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ai_draft_feedback')) {
            Schema::create('ai_draft_feedback', function (Blueprint $table) {
                $table->increments('id');
                $table->string('kind', 40);
                $table->string('subject_type', 40)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('locale', 5)->default('id');
                $table->char('facts_hash', 40);
                $table->json('facts');
                $table->text('draft_text');
                $table->string('user_ref', 20)->nullable();
                // 1 = thumbs up, -1 = thumbs down, null = not rated yet.
                $table->tinyInteger('rating')->nullable();
                $table->string('correction', 1000)->nullable();
                $table->string('rated_by_ref', 20)->nullable();
                $table->string('rater_role', 40)->nullable();
                $table->string('rater_department', 40)->nullable();
                $table->timestamp('rated_at')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['kind', 'rating'], 'ai_draft_feedback_kind_rating_idx');
                $table->index(['kind', 'facts_hash'], 'ai_draft_feedback_hash_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_draft_feedback');
    }
};
