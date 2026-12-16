<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Third sign-off lane: who may give the final Trial approval. Signers are
     * stored in the existing `line_configuration_lane_users` table. Additive
     * and idempotent. While no signer is configured the Trial wizard keeps its
     * old per-trial approver picker.
     */
    public function up(): void
    {
        if (! Schema::hasTable('line_configuration_lanes')) {
            return;
        }

        if (! DB::table('line_configuration_lanes')->where('stage_key', 'trial_approval')->exists()) {
            DB::table('line_configuration_lanes')->insert([
                'stage_key' => 'trial_approval',
                'label' => 'Approval Trial',
                'required_team_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('line_configuration_lanes')) {
            $id = DB::table('line_configuration_lanes')->where('stage_key', 'trial_approval')->value('id');
            if ($id) {
                DB::table('line_configuration_lane_users')->where('lane_id', $id)->delete();
                DB::table('line_configuration_lanes')->where('id', $id)->delete();
            }
        }
    }
};
