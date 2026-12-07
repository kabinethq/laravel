<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Laravel's `make:notifications-table`, but for any users' key: the `database` notification channel stores here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kabinet_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            // Strings, as `kabinet_runs.user_id`: `morphs` makes the id a bigint, which a UUID key doesn't fit.
            $table->string('notifiable_type');
            $table->string('notifiable_id');
            $table->index(['notifiable_type', 'notifiable_id']);
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kabinet_notifications');
    }
};
