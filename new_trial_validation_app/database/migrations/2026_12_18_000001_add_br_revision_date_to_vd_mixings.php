<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Piloting feedback #19/#20: the batch record revision date ("After" proof date).
 * RNI lead time = revision date minus mixing date. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_mixings')) {
            return;
        }

        Schema::table('vd_mixings', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_mixings', 'br_revision_date')) {
                $table->date('br_revision_date')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
