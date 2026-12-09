<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Piloting feedback #8: Product Type "base on iERP". The iERP item master
 * carries a management type per item (Lipstick, Foundation, Skin ...). It is
 * kept apart from md_finished_goods.product_type, which PIE maintains as the
 * packaging type. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('md_finished_goods')) {
            return;
        }

        Schema::table('md_finished_goods', function (Blueprint $table) {
            if (! Schema::hasColumn('md_finished_goods', 'ierp_item_type')) {
                $table->string('ierp_item_type', 150)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
