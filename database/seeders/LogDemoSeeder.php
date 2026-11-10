<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Writes sample warning/error entries into system_errors for Admin → Errors smoke checks.
 * Safe to re-run — only appends rows, no other DB mutations.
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

        $this->command?->info('Writing sample warning and error rows to system_errors…');

        if ($admin !== null) {
            $this->actingAsUser($admin);
        }

        SystemErrorReporter::report('Storage: therapist approaching quota limit', 'warning', [
            'therapist_id' => $therapist?->therapistProfile?->id ?? 42,
            'used_bytes' => 4_400_000_000,
            'quota_mb' => 5120,
            'percent_used' => 82.5,
        ]);

        SystemErrorReporter::report('Storage: quota exceeded, upload blocked', 'warning', [
            'therapist_id' => $therapist?->therapistProfile?->id ?? 42,
            'quota_mb' => 5120,
            'used_bytes' => 5_368_709_120,
            'file_size' => 524_288_000,
        ]);

        SystemErrorReporter::report('Queue job failed', 'error', [
            'job' => 'App\\Domains\\Appointments\\Jobs\\SendAppointmentReminderJob',
            'connection' => 'redis',
            'queue' => 'default',
        ], new RuntimeException('Simulated reminder failure for demo'));

        SystemErrorReporter::report('whatsapp.send_failed', 'error', [
            'user_id' => $patient?->id,
            'message' => 'Simulated WhatsApp failure',
        ]);

        SystemErrorReporter::report('csp.violation', 'warning', [
            'document_uri' => 'https://example.test/admin-dashboard',
            'violated_directive' => 'script-src',
            'blocked_uri' => 'inline',
        ]);

        $this->command?->info('Done. Open Admin → Errors to review the seeded rows.');
    }

    private function actingAsUser(User $user): void
    {
        auth()->login($user);
    }
}
