<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Master data split by iERP supply type (decision 2026-12-11): 1 FG, 2 WIP,
 * 3 Bulk, 6 Raw Material, 7 Packaging Material. `md_ierp_items` is the plain
 * copy of the iERP item list for those five types (WIP and Raw Material are
 * read from it directly); FG / Bulk / PM keep their own masters, which now
 * record the iERP supply type and status of their code. Additive only.
 */
return new class extends Migration
{
    private const MASTERS = ['md_finished_goods', 'md_bulks', 'md_packaging_materials'];

    public function up(): void
    {
        if (! Schema::hasTable('md_ierp_items')) {
            Schema::create('md_ierp_items', function (Blueprint $table) {
                $table->id();
                $table->string('item_code', 40)->unique();
                $table->char('supply_type', 1)->index();
                $table->string('name', 255);
                $table->string('management_type', 150)->nullable();
                $table->string('management_type_code', 20)->nullable();
                $table->string('unit', 20)->nullable();
                // iERP status: N = Selesai (in use), Z = Tidak Berlanjut (discontinued).
                $table->string('status', 2)->nullable();
                $table->boolean('is_partial')->default(false);
                $table->string('ierp_id', 40)->nullable();
                $table->timestamp('ierp_created_at')->nullable();
                $table->timestamp('ierp_updated_at')->nullable();
                $table->timestamps();
                $table->index(['supply_type', 'status']);
            });
        }

        foreach (self::MASTERS as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'ierp_supply_type')) {
                    $table->char('ierp_supply_type', 1)->nullable();
                }
                if (! Schema::hasColumn($name, 'ierp_status')) {
                    $table->string('ierp_status', 2)->nullable();
                }
                if (! Schema::hasColumn($name, 'ierp_item_type')) {
                    $table->string('ierp_item_type', 150)->nullable();
                }
                if (! Schema::hasColumn($name, 'ierp_synced_at')) {
                    $table->timestamp('ierp_synced_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
