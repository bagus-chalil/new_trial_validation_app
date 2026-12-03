<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Check Tooling and the Line Configuration report keep their customer text, and
 * gain a separate brand (Check Tooling also the customer name next to its code).
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_toolings')) {
            Schema::table('pm_toolings', function (Blueprint $table) {
                if (! Schema::hasColumn('pm_toolings', 'client_name')) {
                    $table->string('client_name', 200)->nullable();
                }
                if (! Schema::hasColumn('pm_toolings', 'brand')) {
                    $table->string('brand', 150)->nullable();
                }
            });
        }

        if (Schema::hasTable('trial_line_configuration_reports') && ! Schema::hasColumn('trial_line_configuration_reports', 'client_brand')) {
            Schema::table('trial_line_configuration_reports', function (Blueprint $table) {
                $table->string('client_brand', 150)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_toolings')) {
            Schema::table('pm_toolings', function (Blueprint $table) {
                foreach (['client_name', 'brand'] as $c) {
                    if (Schema::hasColumn('pm_toolings', $c)) {
                        $table->dropColumn($c);
                    }
                }
            });
        }
        if (Schema::hasTable('trial_line_configuration_reports') && Schema::hasColumn('trial_line_configuration_reports', 'client_brand')) {
            Schema::table('trial_line_configuration_reports', fn (Blueprint $table) => $table->dropColumn('client_brand'));
        }
    }
};
