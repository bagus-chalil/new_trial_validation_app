<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft delete for the records users can remove from the UI (decision
 * 2026-12-11: "pastikan semua softdelete"). Additive and guarded: only adds
 * nullable `deleted_at` / `deleted_by` columns, never touches existing data.
 * `trial_attachment_files` is deliberately NOT here: the legacy app still
 * reads that table without a deleted_at filter, so a soft-deleted photo
 * would reappear there.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = [
        'pm_stages',
        'pm_milestones',
        'pm_quotations',
        'pm_purchase_orders',
        'pm_purchase_order_items',
        'pm_files',
        'pm_improvement_files',
        'trial_additional_attachments',
        'vd_mixing_files',
        'vd_im_files',
        'mc_option_maps',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'deleted_at')) {
                    $table->timestamp('deleted_at')->nullable();
                }
                if (! Schema::hasColumn($name, 'deleted_by')) {
                    $table->unsignedBigInteger('deleted_by')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) use ($name) {
                foreach (['deleted_by', 'deleted_at'] as $column) {
                    if (Schema::hasColumn($name, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
