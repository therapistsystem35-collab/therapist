<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercise_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exercise_id')->constrained('exercise')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name')->nullable();
            $table->string('file_type');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('formatted_file_size', 32)->nullable();
            $table->string('file_hash', 64)->nullable();
            $table->string('category');
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['exercise_id', 'category']);
            $table->index('file_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_documents');
    }
};
