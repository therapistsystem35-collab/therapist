<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A therapist may propose another time on a pending request. `date` and `start_time` keep what the
 * patient asked for; the proposal sits beside them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->date('proposed_date')->nullable();
            $table->time('proposed_start_time')->nullable();
            $table->timestamp('proposed_at')->nullable();
            $table->timestamp('proposal_sent_at')->nullable();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
        });

        $this->allowStatuses(['pending', 'time_proposed', 'accepted', 'rejected', 'declined', 'expired', 'cancelled_by_patient', 'void']);
    }

    public function down(): void
    {
        // Fails on purpose while a row still holds one of the new statuses.
        $this->allowStatuses(['pending', 'accepted', 'rejected', 'expired', 'cancelled_by_patient', 'void']);

        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('proposed_by');
            $table->dropColumn(['proposed_date', 'proposed_start_time', 'proposed_at', 'proposal_sent_at']);
        });
    }

    /**
     * @param  list<string>  $statuses
     */
    private function allowStatuses(array $statuses): void
    {
        $list = "'".implode("', '", $statuses)."'";

        DB::statement('ALTER TABLE booking_requests DROP CONSTRAINT booking_requests_status_allowed');
        DB::statement("ALTER TABLE booking_requests ADD CONSTRAINT booking_requests_status_allowed CHECK (status IN ({$list}))");
    }
};
