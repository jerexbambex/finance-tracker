<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Transactions read from PDF statements, kept for a while so uploading
        // the same statement again doesn't pay for another read.
        Schema::create('statement_extractions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->char('file_hash', 64);
            // Same statement downloaded again: identical once the download's own metadata is removed.
            $table->char('content_hash', 64);
            $table->longText('rows'); // encrypted
            $table->boolean('reconciles')->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'file_hash']);
            $table->index(['user_id', 'content_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statement_extractions');
    }
};
