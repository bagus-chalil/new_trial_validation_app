<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records which intent the LLM router (Vision Service `/api/insights/route`) picked for a question
     * the rules left unmatched. The row stays `matched = false`, so it remains in the intent backlog
     * and an admin can teach an alias; this column only shows what the AI understood.
     *
     * Additive and nullable; hasColumn keeps it idempotent.
     */
    public function up(): void
    {
        if (Schema::hasTable('ai_bot_interactions') && ! Schema::hasColumn('ai_bot_interactions', 'routed_intent')) {
            Schema::table('ai_bot_interactions', function (Blueprint $table) {
                $table->string('routed_intent', 40)->nullable()->after('intent');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ai_bot_interactions', 'routed_intent')) {
            Schema::table('ai_bot_interactions', function (Blueprint $table) {
                $table->dropColumn('routed_intent');
            });
        }
    }
};
