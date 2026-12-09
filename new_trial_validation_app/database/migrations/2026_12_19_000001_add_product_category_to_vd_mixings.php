<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Piloting feedback #17.2: Mixing gets a Product Category (Make up / Skin Care,
 * from the iERP-based product list), separate from the packaging-type style
 * product_type that drives the validation parameter set. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_mixings')) {
            return;
        }

        Schema::table('vd_mixings', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_mixings', 'product_category')) {
                $table->string('product_category', 100)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
