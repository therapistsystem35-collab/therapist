<?php

use App\Domains\Booking\Jobs\ExpireBookingRequestsJob;
use App\Domains\Booking\Jobs\PurgeBookingRequestDataJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Clear device_fingerprints.session_id when the session store no longer holds that session (idle expiry cleanup).
Schedule::command('theralink:clear-stale-device-sessions')
    ->everyFifteenMinutes()
    ->name('clear-stale-device-sessions')
    ->withoutOverlapping();

// Ordering intent: backup (01:00) → reconcile-storage (02:00) → livewire-tmp (03:00) → clean-therapist-exports (04:00)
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
Schedule::command('theralink:reconcile-storage')->dailyAt('02:00');

// Delete R2 objects and expire therapist export requests past their expires_at.
Schedule::command('theralink:clean-therapist-exports')
    ->dailyAt('04:00') // after reconcile-storage (02:00) and livewire-tmp clean (03:00)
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

// Grant 3-day subscription grace and renewal notice when expiry is today or tomorrow.
Schedule::command('theralink:grant-subscription-expiry-grace')
    ->dailyAt('06:00')
    ->withoutOverlapping()
    ->onOneServer();

// Send in-app notifications for subscription expiry at 7d, 1d, and past-due.
Schedule::command('theralink:check-subscription-expiry')->dailyAt('08:00');

// Process AI and other therapist add-on renewals, expiry, and 1-day reminders.
Schedule::command('theralink:process-addon-expiry')->dailyAt('07:00');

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

// Read the WhatsApp sender's quality rating (Meta only) and alert the admin when it drops.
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

// Delete WhatsApp map and contact link codes 7 days after their appointment.
Schedule::command('theralink:prune-appointment-link-codes')->dailyAt('03:30');

// WhatsApp message log: clear raw Meta payloads after 30 days and link clicks after 180; rows are kept (config/whatsapp_reminder_log.php).
Schedule::command('theralink:prune-whatsapp-reminder-log')
    ->dailyAt('03:45')
    ->name('prune-whatsapp-reminder-log')
    ->withoutOverlapping()
    ->onOneServer();

// Resolve appointment reminders stuck after delivery succeeded but mark-sent failed.
Schedule::command('theralink:reconcile-stuck-reminder-claims')->daily();

// Email therapists their monthly workbook of overdue open cases.
Schedule::command('theralink:send-monthly-neglected-cases-report')
    ->monthlyOn(1, '09:00')
    ->name('send-monthly-neglected-cases-report')
    ->withoutOverlapping()
    ->onOneServer();

// Auto-decline patient portal report-access requests left pending too long.
Schedule::job(new \App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob)
    ->everyThirtyMinutes()
    ->name('auto-decline-stale-pending-reports')
    ->withoutOverlapping();

// Delete system_errors older than retention (default 30 days).
Schedule::command('theralink:prune-system-errors')
    ->dailyAt('03:30')
    ->name('prune-system-errors')
    ->withoutOverlapping()
    ->onOneServer();

// Delete Livewire temporary upload files older than 24 hours (paged, one directory level).
Schedule::call(static function (): void {
    app(\App\Core\Storage\Actions\CleanLivewireTemporaryUploadsAction::class)->execute();
})->dailyAt('03:00')->name('clean-livewire-tmp')->withoutOverlapping();

// Online booking (spec 18). Both jobs exit at once while BOOKING_ENABLED is off.
// Expire pending requests past their response window, and void the pending requests of locked out therapists.
Schedule::job(new ExpireBookingRequestsJob)
    ->everyFiveMinutes()
    ->name('booking-expire-requests')
    ->withoutOverlapping()
    ->onOneServer();

// Purge names and phone numbers 30 days after a request closed, and delete booking OTPs older than 24 hours.
Schedule::job(new PurgeBookingRequestDataJob)
    ->dailyAt('03:15')
    ->name('booking-purge-request-data')
    ->withoutOverlapping()
    ->onOneServer();
