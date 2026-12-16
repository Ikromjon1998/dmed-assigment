<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per unique file content. Many users can upload the same image,
     * but its bytes are stored only once.
     */
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table): void {
            $table->id();
            // SHA-256 of the uploaded bytes. The unique index is the last line
            // of defence against storing the same content twice.
            $table->char('hash', 64)->unique();
            $table->string('disk');
            $table->string('path');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('original_size');
            // Set when the optimization job is done with the file, whether or
            // not it found a smaller version.
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
