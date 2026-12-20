<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('allowed')->default(true);
        });

        // Laravel's `make:session-table`, for the tests that need sessions to outlive a request.
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('title');
            $table->string('status');
            $table->string('attachment')->nullable();
            $table->json('options')->nullable();
            $table->foreignId('parent_id')->nullable();
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->string('body');
            // What it is a note on, if anything: a post's notes are a morph-many relation.
            $table->nullableMorphs('noteable');
        });

        // A post's related posts: a many-to-many relation whose links hold values of their own.
        Schema::create('post_links', function (Blueprint $table) {
            $table->foreignId('post_id');
            $table->foreignId('related_id');
            $table->boolean('pinned')->default(false);
            $table->unsignedTinyInteger('quantity')->default(1);
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->date('day')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->timestamps();
        });
    }
};
