<?php

declare(strict_types=1);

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
        Schema::create('admin_settings', function (Blueprint $table): void {
            $table->id();

            // Branding & identity
            $table->string('system_name', 120)->default('TheraLink');
            $table->string('brand_logo_url', 2048)->nullable();
            $table->string('primary_color', 7)->default('#3e6ab3');

            // Locale & session
            $table->string('time_zone', 64)->default('UTC');
            $table->unsignedInteger('session_timeout')->default(30); // minutes

            // Operational toggles
            $table->boolean('maintenance_mode')->default(false);

            // Mail
            $table->text('email_signature')->nullable();

            // Uploads
            $table->unsignedInteger('max_upload_size')->default(10); // megabytes
            $table->json('allowed_file_types')->nullable();          // ['pdf','jpg','png',...]

            // Notifications
            $table->boolean('payment_reminder')->default(true);
            $table->boolean('expiry_reminders')->default(true);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_settings');
    }
};
