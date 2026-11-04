<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append only: one row per open of a /map or /contact link from an appointment message. No foreign
 * key, so a click outlives the link code prune (7 days after the appointment). The IP is kept only
 * as an HMAC, to fold a reload into the click it repeats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_link_clicks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('appointment_schedule_id');
            $table->string('purpose', 10);
            $table->char('ip_hash', 64)->nullable();
            $table->string('user_agent_class', 20)->nullable();
            $table->timestamp('clicked_at');
            $table->timestamps();

            $table->index(['appointment_schedule_id', 'purpose', 'clicked_at'], 'alc_appointment_purpose_clicked_index');
            $table->index('clicked_at', 'alc_clicked_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_link_clicks');
    }
};
