<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('theralink:clear-stale-device-sessions')
    ->everyFifteenMinutes()
    ->name('clear-stale-device-sessions')
    ->withoutOverlapping();

// Ordering intent: backup (01:00) → reconcile-storage (02:00) → livewire-tmp (03:00) → clean-therapist-exports (04:00)
Schedule::command('theralink:backup-database')
    ->dailyAt('01:00')
    ->name('backup-database')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('theralink:reconcile-storage')->dailyAt('02:00');

Schedule::command('theralink:clean-therapist-exports')
    ->dailyAt('04:00') // after reconcile-storage (02:00) and livewire-tmp clean (03:00)
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('theralink:reconcile-stuck-therapist-exports')
    ->everyFifteenMinutes()
    ->name('reconcile-stuck-therapist-exports')
    ->withoutOverlapping();

Schedule::command('theralink:grant-subscription-expiry-grace')->dailyAt('06:00');

Schedule::command('theralink:check-subscription-expiry')->dailyAt('08:00');

Schedule::command('theralink:process-addon-expiry')->dailyAt('07:00');

Schedule::command('theralink:send-subscription-expiry-whatsapp')
    ->hourly()
    ->name('send-subscription-expiry-whatsapp')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('theralink:send-monthly-neglected-cases-report')
    ->monthlyOn(1, '09:00')
    ->name('send-monthly-neglected-cases-report')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::job(new \App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob)
    ->everyThirtyMinutes()
    ->name('auto-decline-stale-pending-reports')
    ->withoutOverlapping();

Schedule::job(new \App\Domains\PatientPortal\Jobs\ResendDuePatientActivationLinksJob)
    ->hourly()
    ->name('resend-due-patient-activation-links')
    ->withoutOverlapping();

Schedule::call(function (): void {
    $disk = (string) config('livewire.temporary_file_upload.disk', 'local');
    $files = Storage::disk($disk)->allFiles('livewire-tmp');

    foreach ($files as $file) {
        $lastModified = Storage::disk($disk)->lastModified($file);

        if ($lastModified < now()->subHours(24)->timestamp) {
            Storage::disk($disk)->delete($file);
        }
    }
})->dailyAt('03:00')->name('clean-livewire-tmp')->withoutOverlapping();
