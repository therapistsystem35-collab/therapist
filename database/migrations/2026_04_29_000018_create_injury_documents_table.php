<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('injury_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->string('file_url');
            $table->string('file_name')->nullable();
            $table->string('file_type');
            $table->string('category')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['injury_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('injury_documents');
    }
};
