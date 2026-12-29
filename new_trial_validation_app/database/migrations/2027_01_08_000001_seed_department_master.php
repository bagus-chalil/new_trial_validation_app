<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Department master (`master_options`, type `department`): where a person
 * comes from. Separate from the review teams (`reviewer_department`), so a
 * department added here never shows up as a trial reviewer. Names come from
 * the company list of 2026-12-29 (Departemen-siap-impor.xlsx, 26 rows).
 *
 * Insert-only: a row that already exists, also one switched off by hand, is
 * left alone, and no user or improvement is changed.
 */
return new class extends Migration
{
    private const NAMES = [
        'BM', 'CIS', 'F&A', 'GA&EHS', 'HR', 'IT', 'KKI', 'LOGISTIC', 'M&U', 'MAKE UP',
        'MANAGEMENT & ANALYSIS', 'MIXING', 'MKT', 'MP', 'NEW BUSINESS', 'PIE', 'PPIC', 'PRNI',
        'PROD', 'PUR', 'QA', 'QC', 'REGULATORY & INNOVATION', 'SENSORY', 'SKIN CARE', 'SMKT',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('master_options')) {
            return;
        }

        foreach (self::NAMES as $i => $name) {
            $key = ['type' => 'department', 'name' => $name];
            if (! DB::table('master_options')->where($key)->exists()) {
                DB::table('master_options')->insert([...$key, 'sort_order' => $i + 1, 'is_active' => 1]);
            }
        }
    }

    public function down(): void
    {
        // Additive migration: nothing is removed from the shared database.
    }
};
