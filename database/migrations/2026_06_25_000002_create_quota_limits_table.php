<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quota_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('number')->nullable()->comment('Generic count, allows multipurpose use');
            $table->string('type', 48)->default('generic')->comment('Type of quota (eg. days, files, storage, etc)');
       
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['therapist_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quota_limits');
    }
};
