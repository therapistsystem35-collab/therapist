<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

/**
 * Writes sample warning/error log entries for LogBull smoke checks.
 * Safe to re-run — only appends logs, no DB mutations.
 *
 *   php artisan db:seed --class=LogDemoSeeder
 */
final class LogDemoSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@example.com')->first();
        $therapist = User::query()->where('email', 'physio@example.com')->first();
        $patient = User::query()->where('email', PatientSeeder::DEMO_PATIENT_EMAIL)->first();

        $this->command?->info('Writing sample warning and error logs for LogBull…');

        Log::warning('Storage: therapist approaching quota limit', [
            'therapist_id' => $therapist?->therapistProfile?->id ?? 42,
            'used_bytes' => 4_400_000_000,
            'quota_mb' => 5120,
            'percent_used' => 82.5,
        ]);

        Log::warning('Storage: quota exceeded, upload blocked', [
            'therapist_id' => $therapist?->therapistProfile?->id ?? 42,
            'quota_mb' => 5120,
            'used_bytes' => 5_368_709_120,
            'file_size' => 524_288_000,
        ]);

        Log::warning('Auth: unauthorized access attempt', [
            'user_id' => $patient?->id ?? 999,
            'user_email' => $patient?->email ?? PatientSeeder::DEMO_PATIENT_EMAIL,
            'url' => url('/admin-dashboard'),
            'middleware' => 'EnsureUserIsAdmin',
        ]);

        Log::warning('Auth: unauthorized access attempt', [
            'user_id' => $therapist?->id ?? 998,
            'user_email' => $therapist?->email ?? 'physio@example.com',
            'url' => url('/patient-dashboard'),
            'middleware' => 'FilamentRedirectToLogin',
        ]);

        Log::error('Activation: account activation failed', [
            'user_id' => $patient?->id ?? 999,
            'user_email' => $patient?->email ?? PatientSeeder::DEMO_PATIENT_EMAIL,
            'exception' => 'Simulated demo failure — password hash rejected.',
        ]);

        Log::error('OTP: delivery failed', [
            'user_id' => $therapist?->id ?? 998,
            'user_email' => $therapist?->email ?? 'physio@example.com',
            'channel' => 'whatsapp',
            'exception' => 'Simulated demo failure — Twilio unreachable.',
        ]);

        Log::error('PasswordReset: reset failed', [
            'email' => $therapist?->email ?? 'physio@example.com',
            'exception' => 'Simulated demo failure — notification transport error.',
        ]);

        Log::error('Auth: account permanently blocked', [
            'email' => 'blocked-demo@example.com',
            'ip' => '203.0.113.50',
        ]);

        Log::warning('Patient: deactivated', [
            'patient_id' => 101,
            'user_id' => $patient?->id ?? 999,
            'user_email' => $patient?->email ?? PatientSeeder::DEMO_PATIENT_EMAIL,
            'by' => $admin?->id ?? 1,
            'by_email' => $admin?->email ?? 'admin@example.com',
        ]);

        $this->command?->newLine();
        $this->command?->info('Done. Open LogBull at http://localhost:4005 and filter by level warning / error.');
    }
}
