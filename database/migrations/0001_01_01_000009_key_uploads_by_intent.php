<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Kabinet\Laravel\Run;

return new class extends Migration
{
    public function up(): void
    {
        // An upload is bound to its intent (`POST …/uploads`), not to a model and field. Uploads live a day at
        // most, so the table starts afresh, and the files of the old rows go with them.
        foreach (DB::table('kabinet_uploads')->pluck('id') as $id) {
            Storage::disk(Run::DISK)->deleteDirectory("uploads/{$id}");
        }
        Schema::dropIfExists('kabinet_uploads');
        Schema::create('kabinet_uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id');
            // What the file is for: the form or action field, as a hash (`FileUpload::intentFor`).
            $table->string('intent', 40);
            $table->string('path');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kabinet_uploads');
    }
};
