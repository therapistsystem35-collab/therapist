<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapist_leads', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone');
            $table->string('phone_digits', 30);
            $table->string('status', 32)->default('not_contacted');
            $table->text('notes')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->string('source', 32)->nullable();
            $table->timestamps();

            $table->unique('phone_digits');
            $table->index('status');
            $table->index('follow_up_date');
            $table->index('source');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_leads');
    }
};
