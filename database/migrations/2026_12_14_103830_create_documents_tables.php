<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table) {
            $table->id();
            $table->string('disk');
            $table->string('path')->unique();
            $table->char('hash', 64);
            $table->unsignedBigInteger('size');
            $table->string('mime_type');
            $table->boolean('is_corrupted')->default(false)->index();
            $table->timestamp('integrity_checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->unique()->constrained('stored_files')->restrictOnDelete();
            $table->foreignId('original_file_id')->nullable()->unique()->constrained('stored_files')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('original_name');
            $table->longText('extracted_text');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('stored_files');
    }
};
