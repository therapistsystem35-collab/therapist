<?php

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Booking\Jobs\CatchUpTimeProposalsJob;
use App\Domains\Booking\Jobs\ExpireBookingRequestsJob;
use App\Domains\Booking\Jobs\PurgeBookingRequestDataJob;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use Illuminate\Support\Facades\Schedule;

// Clear device_fingerprints.session_id when the session store no longer holds that session (idle expiry cleanup).
Schedule::command('theralink:clear-stale-device-sessions')
    ->everyFifteenMinutes()
    ->name('clear-stale-device-sessions')
    ->withoutOverlapping();

// Warn the admin before the shared Redis (queue, cache, sessions) nears its maxmemory cap.
Schedule::command('theralink:check-redis-memory')
    ->everyFifteenMinutes()
    ->name('check-redis-memory')
    ->withoutOverlapping()
    ->onOneServer();

// Ordering intent: backup (01:00) → reconcile-storage (02:00) → clean-therapist-exports (04:00)
// Create an encrypted PostgreSQL dump and upload it to R2 (scheduled backups only).
Schedule::command('theralink:backup-database')
    ->dailyAt('01:00')
    ->name('backup-database')
    ->withoutOverlapping()
    ->onOneServer();

// Capture the completed previous day in the business time zone. Idempotent upsert.
Schedule::command('theralink:capture-admin-analytics-snapshot')
    ->dailyAt('00:10')
    ->timezone('Asia/Beirut')
    ->name('capture-admin-analytics-snapshot')
    ->withoutOverlapping()
    ->onOneServer();

// Recalculate storage_used_bytes for all therapists from the file_usage ledger.
Schedule::command('theralink:reconcile-storage')
    ->dailyAt('02:00')
    ->name('reconcile-storage')
    ->withoutOverlapping()
    ->onOneServer();

// Delete R2 objects and expire therapist export requests past their expires_at.
Schedule::command('theralink:clean-therapist-exports')
    ->dailyAt('04:00') // after reconcile-storage (02:00)
    ->withoutOverlapping()
    ->onOneServer();

// Delete R2 objects and expire physio export requests past their expires_at.
Schedule::command('theralink:clean-physio-exports')
    ->dailyAt('04:15')
    ->withoutOverlapping()
    ->onOneServer();

// Delete R2 objects and expire admin export requests past their expires_at.
Schedule::command('theralink:clean-admin-exports')
    ->dailyAt('04:20')
    ->withoutOverlapping()
    ->onOneServer();

// Fail therapist export requests stuck in pending/generating past the job timeout.
Schedule::command('theralink:reconcile-stuck-therapist-exports')
    ->everyFifteenMinutes()
    ->name('reconcile-stuck-therapist-exports')
    ->withoutOverlapping();

// Fail physio export requests stuck in pending/generating past the job timeout.
Schedule::command('theralink:reconcile-stuck-physio-exports')
    ->everyFifteenMinutes()
    ->name('reconcile-stuck-physio-exports')
    ->withoutOverlapping();

// Fail admin export requests stuck in pending/generating past the job timeout.
Schedule::command('theralink:reconcile-stuck-admin-exports')
    ->everyFifteenMinutes()
    ->name('reconcile-stuck-admin-exports')
    ->withoutOverlapping();

// Send in-app notifications for subscription expiry at 7d, 1d, and past-due.
Schedule::command('theralink:check-subscription-expiry')
    ->dailyAt('08:00')
    ->name('check-subscription-expiry')
    ->withoutOverlapping()
    ->onOneServer();

// Process AI and other therapist add-on renewals, expiry, and 1-day reminders.
Schedule::command('theralink:process-addon-expiry')
    ->dailyAt('07:00')
    ->name('process-addon-expiry')
    ->withoutOverlapping()
    ->onOneServer();

// Re-check unconfirmed Whish subscription payments, so a lost callback cannot leave a paid plan inactive.
Schedule::command('theralink:reconcile-whish-payments')
    ->everyTenMinutes()
    ->name('reconcile-whish-payments')
    ->withoutOverlapping()
    ->onOneServer();

// Queue therapist WhatsApp alerts for subscriptions expiring in less than 24 hours.
Schedule::command('theralink:send-subscription-expiry-whatsapp')
    ->hourly()
    ->name('send-subscription-expiry-whatsapp')
    ->withoutOverlapping()
    ->onOneServer();

// Queue same-day appointment reminders for therapists on fixed daily time (match HH:MM).
Schedule::command('theralink:send-fixed-time-appointment-reminders')
    ->everyMinute()
    ->name('send-fixed-time-appointment-reminders')
    ->withoutOverlapping()
    ->onOneServer();

// Delete WhatsApp map and contact link codes 7 days after their appointment.
// Read the WhatsApp sender's quality rating and alert the admin when it drops.
Schedule::command('whatsapp:check-quality')
    ->hourly()
    ->name('whatsapp-check-quality')
    ->withoutOverlapping()
    ->onOneServer();

// Backstop for the per-appointment auto close job: complete Scheduled rows whose end passed
// (only those ending at or after config appointments.auto_close_sweep.cutoff).
Schedule::command('theralink:sweep-overdue-appointments')
    ->cron(sprintf('*/%d * * * *', (int) config('appointments.auto_close_sweep.every_minutes')))
    ->name('sweep-overdue-appointments')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('theralink:prune-appointment-link-codes')
    ->dailyAt('03:30')
    ->name('prune-appointment-link-codes')
    ->withoutOverlapping()
    ->onOneServer();

// WhatsApp message log: clear raw Meta payloads after 30 days and link clicks after 180; rows are kept (config/whatsapp_reminder_log.php).
Schedule::command('theralink:prune-whatsapp-reminder-log')
    ->dailyAt('03:45')
    ->name('prune-whatsapp-reminder-log')
    ->withoutOverlapping()
    ->onOneServer();

// Resolve appointment reminders stuck after delivery succeeded but mark-sent failed.
Schedule::command('theralink:reconcile-stuck-reminder-claims')
    ->daily()
    ->name('reconcile-stuck-reminder-claims')
    ->withoutOverlapping()
    ->onOneServer();

// Email therapists their monthly workbook of overdue open cases.
Schedule::command('theralink:send-monthly-neglected-cases-report')
    ->monthlyOn(1, '09:00')
    ->name('send-monthly-neglected-cases-report')
    ->withoutOverlapping()
    ->onOneServer();

// Auto-decline patient portal report-access requests left pending too long.
Schedule::job(new AutoDeclineStalePendingReportsAccessJob)
    ->everyThirtyMinutes()
    ->name('auto-decline-stale-pending-reports')
    ->withoutOverlapping();

// Delete system_errors older than retention (default 30 days).
Schedule::command('theralink:prune-system-errors')
    ->dailyAt('03:30')
    ->name('prune-system-errors')
    ->withoutOverlapping()
    ->onOneServer();

// Notification inbox and hourly activity retention (after the 01:00 backup). Audit logs are never pruned.
Schedule::command('theralink:prune-activity-and-notifications')
    ->dailyAt('03:50')
    ->name('prune-activity-and-notifications')
    ->withoutOverlapping()
    ->onOneServer();

// Online booking (spec 18). Both jobs exit at once while BOOKING_ENABLED is off.
// Expire pending requests past their response window, and void the pending requests of locked out therapists.
Schedule::job(new ExpireBookingRequestsJob)
    ->everyFiveMinutes()
    ->name('booking-expire-requests')
    ->withoutOverlapping()
    ->onOneServer();

// Sends the time proposals whose delayed job was lost (booking.proposal_send_catchup_minutes overdue).
Schedule::job(new CatchUpTimeProposalsJob)
    ->everyMinute()
    ->name('booking-catch-up-time-proposals')
    ->withoutOverlapping()
    ->onOneServer();

// Reports a stopped expiry sweep (BookingExpiryWatchdog). A command, so it runs in the scheduler itself and
// works with no web traffic and with the queue worker down.
Schedule::command('booking:expiry-heartbeat')
    ->everyFiveMinutes()
    ->name('booking-expiry-heartbeat')
    ->withoutOverlapping()
    ->onOneServer();

// Purge names and phone numbers 30 days after a request closed, and delete booking OTPs older than 24 hours.
Schedule::job(new PurgeBookingRequestDataJob)
    ->dailyAt('03:15')
    ->name('booking-purge-request-data')
    ->withoutOverlapping()
    ->onOneServer();

// Every task above: a run that exits non-zero (a command returning FAILURE without throwing) lands in System Errors.
// A thrown exception is already reported by the exception handler; this adds which task failed and its exit code.
foreach (Schedule::events() as $scheduledEvent) {
    $scheduledEvent->onFailure(static function () use ($scheduledEvent): void {
        $task = $scheduledEvent->description ?? $scheduledEvent->getSummaryForDisplay();

        // The task is in the event text because System Errors dedupes on it: two tasks failing together stay two rows.
        SystemErrorReporter::report('Scheduled task failed: '.$task, 'error', [
            'task' => $task,
            'exit_code' => $scheduledEvent->exitCode,
        ]);
    });
}
