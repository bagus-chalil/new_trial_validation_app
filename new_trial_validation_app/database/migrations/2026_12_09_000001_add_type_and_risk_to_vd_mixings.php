<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0, requirement "Mixing type input form (1st batch,
 * pilot, rework)" and "Mixing risk assessment (High, Med, Low)" from
 * docs/DB Validation.xlsx. Additive only: two nullable columns on the
 * v2.0-owned `vd_mixings` table (never trials_header), hasColumn-guarded.
 * Rows made before this migration keep NULL (shown as "not recorded"); no
 * value is guessed for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_mixings')) {
            return;
        }

        Schema::table('vd_mixings', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_mixings', 'mixing_type')) {
                // first_batch, pilot, rework
                $table->string('mixing_type', 20)->nullable()->after('product_type')->index();
            }
            if (! Schema::hasColumn('vd_mixings', 'risk_level')) {
                // Low, Medium, High
                $table->string('risk_level', 10)->nullable()->after('mixing_type')->index();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
