<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A user's image: a lightweight record that points to the stored file.
     */
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table): void {
            // ULIDs are not guessable and sort by creation time, which keeps
            // cursor pagination on a single indexed column.
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('stored_file_id')->constrained();
            $table->string('original_name');
            $table->timestamps();

            // A user holds each unique image at most once.
            $table->unique(['user_id', 'stored_file_id']);
            // "List my images, newest first".
            $table->index(['user_id', 'id']);
            // "Is this file still referenced by anyone?"
            $table->index('stored_file_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
