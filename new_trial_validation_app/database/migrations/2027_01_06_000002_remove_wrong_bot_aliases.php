<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two taught wordings ask what the bot can do but were mapped to the trial list, so the bot answered
     * "apa yang bisa kamu lakukan" with trial counts. Removing them lets the built-in help answer again.
     * Only these exact rows with that wrong meaning are touched (approved by the owner, 2026-12-24).
     */
    public function up(): void
    {
        if (! Schema::hasTable('ai_bot_aliases')) {
            return;
        }

        DB::table('ai_bot_aliases')
            ->whereIn('phrase', ['apa yang bisa kamu lakukan', 'kamu bisa aa'])
            ->where('target', 'trials_by_status')
            ->delete();
    }

    public function down(): void
    {
        // Nothing to restore: the rows were mistakes and can be taught again on the Pertanyaan Bot page.
    }
};
