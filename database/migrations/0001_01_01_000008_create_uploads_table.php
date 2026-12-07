<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Files uploaded ahead of a save (`Kabinet\Upload`); a save that takes one deletes its row.
        Schema::create('kabinet_uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id');
            // The record's model and key; a null key: for a new record.
            $table->string('model');
            $table->string('record_id')->nullable();
            $table->string('field');
            $table->string('path');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kabinet_uploads');
    }
};
