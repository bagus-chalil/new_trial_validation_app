<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * User feedback 2026-12-21: Mixing lost the "Tim Pendukung" (support team) and
 * "Inisiator (orang/tim)" fields when it moved from trials_header to its own
 * vd_mixings table. Brought back as two nullable columns (older rows stay
 * NULL = not recorded). Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_mixings')) {
            return;
        }

        Schema::table('vd_mixings', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_mixings', 'support_team')) {
                $table->string('support_team', 200)->nullable();
            }
            if (! Schema::hasColumn('vd_mixings', 'initiated_person_team')) {
                $table->string('initiated_person_team', 200)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
