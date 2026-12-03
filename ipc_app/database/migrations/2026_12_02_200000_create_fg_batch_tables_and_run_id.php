<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0 Tahap 7b: FG Batch Number (imported from iERP), an
 * internal Run ID per IPC batch, and the FG lot <-> bulk lot consumption table
 * (D17, table only, no UI yet). Additive only; new batches get a Run ID, old
 * batches stay NULL (decision 2026-12-02).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ipc_fg_batches', function (Blueprint $table) {
            $table->id();
            $table->string('fg_code', 60);
            $table->string('fg_batch_no', 80);
            $table->decimal('qty', 14, 3)->nullable();
            $table->date('batch_date')->nullable();
            $table->string('source_file')->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // The same FG batch number may exist on different FGs.
            $table->unique(['fg_code', 'fg_batch_no']);
            $table->index('fg_batch_no');
        });

        Schema::table('ipc_batches', function (Blueprint $table) {
            // One IPC batch = one run of an FG batch (an FG batch can have many runs).
            $table->unsignedBigInteger('fg_batch_id')->nullable()->after('no_batch')->index();
            $table->string('run_id', 20)->nullable()->after('fg_batch_id')->unique();
        });

        Schema::create('fg_bulk_consumption', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('fg_batch_id')->nullable()->index();
            $table->string('fg_code', 60);
            $table->string('fg_lot', 80);
            $table->string('bulk_code', 60);
            $table->string('bulk_lot', 80);
            $table->decimal('qty_consumed', 14, 3)->nullable();
            $table->string('unit', 20)->nullable();
            $table->timestamps();

            $table->index(['fg_code', 'fg_lot']);
            $table->index(['bulk_code', 'bulk_lot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fg_bulk_consumption');
        Schema::table('ipc_batches', function (Blueprint $table) {
            $table->dropUnique(['run_id']);
            $table->dropIndex(['fg_batch_id']);
            $table->dropColumn(['fg_batch_id', 'run_id']);
        });
        Schema::dropIfExists('ipc_fg_batches');
    }
};
