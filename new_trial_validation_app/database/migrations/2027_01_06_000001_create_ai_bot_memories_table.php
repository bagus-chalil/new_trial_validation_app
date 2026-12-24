<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the bot learned by itself (`ai:bot-learn`, nightly): a question wording -> what it meant (one of
     * the bot's fixed intents, or a data query plan). Never an answer, so data and access rights are always
     * evaluated fresh for whoever asks. `ai_bot_interactions.plan` keeps what the AI understood during the
     * day, so the night run can decide which of those readings proved themselves.
     *
     * Additive only: one new table and one nullable column, both guarded.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ai_bot_memories')) {
            Schema::create('ai_bot_memories', function (Blueprint $table) {
                $table->increments('id');
                $table->string('question_key', 200)->unique();
                $table->string('question', 200);
                $table->string('locale', 5)->default('id');
                $table->string('intent', 40);
                $table->json('params');
                // click | upvote | repeat | nightly
                $table->string('source', 20);
                $table->unsignedInteger('evidence')->default(1);
                $table->decimal('confidence', 4, 2)->default(0);
                $table->string('status', 10)->default('active');
                $table->string('revoked_reason', 30)->nullable();
                $table->unsignedInteger('used_count')->default(0);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('learned_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index('status', 'ai_bot_memories_status_idx');
            });
        }

        if (Schema::hasTable('ai_bot_interactions') && ! Schema::hasColumn('ai_bot_interactions', 'plan')) {
            Schema::table('ai_bot_interactions', function (Blueprint $table) {
                $table->json('plan')->nullable()->after('routed_intent');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ai_bot_interactions', 'plan')) {
            Schema::table('ai_bot_interactions', function (Blueprint $table) {
                $table->dropColumn('plan');
            });
        }

        Schema::dropIfExists('ai_bot_memories');
    }
};
