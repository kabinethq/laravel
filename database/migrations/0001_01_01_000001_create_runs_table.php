<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kabinet_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id')->index();
            $table->string('resource');
            $table->string('action');
            $table->string('status');
            $table->bigInteger('total');
            // A queued standalone action reports once, at its end (`BulkResult`), not record by record.
            $table->json('report')->nullable();
            // What it made, such as an export's file: a path on the panel's disk.
            $table->string('file')->nullable();
            // For `kabinet:prune-uploads`, which deletes finished runs a day old.
            $table->timestamp('created_at');
        });

        // One row per selected record, written in the same transaction as the record's change: the
        // run's progress, and the proof that a retried job already did its work.
        Schema::create('kabinet_run_outcomes', function (Blueprint $table) {
            $table->foreignUuid('run_id')->constrained('kabinet_runs')->cascadeOnDelete();
            // The id's place in `ids`: the same id may be selected twice, and failures keep their order.
            $table->integer('position');
            $table->string('record_id');
            $table->string('reason')->nullable();
            $table->primary(['run_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kabinet_run_outcomes');
        Schema::dropIfExists('kabinet_runs');
    }
};
