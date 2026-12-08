<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Piloting feedback #10: one trial can have several dated validation runs
 * (Trial 1 Filling, Trial 2 Sealing, ...), each with its own PM date.
 * Additive side table; trials_header.validation_date keeps the first run's date.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vd_trial_validation_dates')) {
            return;
        }

        Schema::create('vd_trial_validation_dates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('trial_id')->index();
            $table->unsignedSmallInteger('seq');
            $table->string('scope', 100)->nullable();
            $table->date('trial_date');
            $table->date('pm_date')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['trial_id', 'seq'], 'uq_vd_trial_validation_dates');
        });
    }

    public function down(): void
    {
        // Never drop vd_* tables from a migration: they hold validation records.
    }
};
