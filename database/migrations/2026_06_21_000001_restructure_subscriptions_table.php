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
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['therapist_id', 'status']);
            $table->dropIndex(['end_date', 'status']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['status', 'renewal_date', 'auto_renew', 'trial_ends_at']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->json('plan_json')->nullable()->after('plan_id');
            $table->json('discount_json')->nullable()->after('plan_json');
            $table->foreignId('discount_id')->nullable()->after('discount_json')
                ->constrained('discount_subscription_plans')->nullOnDelete();
            $table->decimal('total_price', 10, 2)->default(0)->after('discount_id');

            $table->index('therapist_id');
            $table->index('end_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['therapist_id']);
            $table->dropIndex(['end_date']);
            $table->dropConstrainedForeignId('discount_id');
            $table->dropColumn(['plan_json', 'discount_json', 'total_price']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->enum('status', ['active', 'trial', 'expired', 'cancelled', 'suspended'])->default('trial')->after('plan_id');
            $table->date('renewal_date')->nullable()->after('end_date');
            $table->boolean('auto_renew')->default(true)->after('renewal_date');
            $table->timestamp('trial_ends_at')->nullable()->after('cancelled_at');

            $table->index(['therapist_id', 'status']);
            $table->index(['end_date', 'status']);
        });
    }
};
