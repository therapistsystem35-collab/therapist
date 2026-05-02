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
        Schema::create('template_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('templates')->cascadeOnDelete();
            $table->string('label');
            $table->string('field_key');
            $table->string('type');
            $table->boolean('required')->default(false);
            $table->json('option_json')->nullable();
            $table->unsignedInteger('order_indx')->default(0);
            $table->timestamps();

            $table->unique(['template_id', 'field_key']);
            $table->index(['template_id', 'order_indx']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('template_fields');
    }
};
