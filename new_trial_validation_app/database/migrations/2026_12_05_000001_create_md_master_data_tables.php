<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0 Tahap M: central master data for Finished Goods,
 * Bulks and Packaging Materials (one table per kind, one owner per column).
 * Additive only: new `md_*` tables, hasTable-guarded, no foreign keys (natural
 * keys: fg_code / bulk_code / pm_code), nothing altered on shared tables.
 * The `md_` prefix is deliberately separate from `vd_` so the whole set can be
 * moved to a dedicated database or the DWH later.
 *
 * shelf_life_months and coding_formula are NOT here: IPC owns them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('md_finished_goods')) {
            Schema::create('md_finished_goods', function (Blueprint $table) {
                $table->id();
                $table->string('fg_code', 60)->unique();
                $table->string('name', 255);
                $table->string('brand_customer', 120)->nullable();
                $table->string('product_type', 120)->nullable();
                $table->boolean('is_active')->default(true);
                // Matched against the official iERP list (vd_fg_mappings).
                $table->boolean('is_verified')->default(false);
                $table->dateTime('verified_at')->nullable();
                // ipc_seed, manual, ierp, ipc_app
                $table->string('source', 20)->default('manual');
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index('name');
            });
        }

        if (! Schema::hasTable('md_bulks')) {
            Schema::create('md_bulks', function (Blueprint $table) {
                $table->id();
                $table->string('bulk_code', 60)->unique();
                $table->string('name', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('source', 20)->default('manual');
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('md_packaging_materials')) {
            Schema::create('md_packaging_materials', function (Blueprint $table) {
                $table->id();
                $table->string('pm_code', 60)->unique();
                $table->string('name', 255);
                // primary, secondary, tertiary
                $table->string('pm_type', 20)->nullable();
                $table->string('supplier', 160)->nullable();
                $table->string('uom', 30)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_verified')->default(false);
                $table->dateTime('verified_at')->nullable();
                $table->string('source', 20)->default('manual');
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // FG <-> Bulk, many-to-many (kits and sets have several bulks; one bulk
        // feeds many FGs). Kept by natural code, no foreign keys.
        if (! Schema::hasTable('md_fg_bulks')) {
            Schema::create('md_fg_bulks', function (Blueprint $table) {
                $table->id();
                $table->string('fg_code', 60);
                $table->string('bulk_code', 60);
                $table->boolean('is_primary')->default(false);
                $table->timestamps();
                $table->unique(['fg_code', 'bulk_code'], 'md_fg_bulks_pair_unique');
                $table->index('bulk_code');
            });
        }

        // FG <-> Packaging Material, many-to-many.
        if (! Schema::hasTable('md_fg_packaging_materials')) {
            Schema::create('md_fg_packaging_materials', function (Blueprint $table) {
                $table->id();
                $table->string('fg_code', 60);
                $table->string('pm_code', 60);
                $table->timestamps();
                $table->unique(['fg_code', 'pm_code'], 'md_fg_pm_pair_unique');
                $table->index('pm_code');
            });
        }

        // Change history, kept for the DWH and for "who changed this FG".
        if (! Schema::hasTable('md_change_logs')) {
            Schema::create('md_change_logs', function (Blueprint $table) {
                $table->id();
                // finished_good, bulk, packaging_material
                $table->string('entity', 30);
                $table->string('entity_key', 60);
                // create, update, deactivate, activate, verify
                $table->string('action', 20);
                $table->json('old_data')->nullable();
                $table->json('new_data')->nullable();
                // trial, ipc
                $table->string('source_app', 10)->default('trial');
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('actor_name', 120)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['entity', 'entity_key']);
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty: v2.0 tables are never dropped from a migration.
    }
};
