<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Support\UploadGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class StorageTestSeeder extends Seeder
{
    private const int QUOTA_MB = 5120;

    /** @var array<string, array{label: string, used_gb: float}> */
    private const array SCENARIOS = [
        'physio@example.com' => ['label' => 'Storage 2G', 'used_gb' => 2.0],
        'ali@example.com' => ['label' => 'Storage 3G', 'used_gb' => 3.0],
        'angelo54@example.net' => ['label' => 'Storage 4G', 'used_gb' => 4.0],
        'itorp@example.com' => ['label' => 'Storage 4.6G', 'used_gb' => 4.6],
    ];

    public function run(): void
    {
        $this->command?->info('Seeding storage demo data (5 GB quota): 2G / 3G / 4G / 4.6G…');

        $updated = 0;

        foreach (self::SCENARIOS as $email => $scenario) {
            $user = User::query()->where('email', $email)->first();

            if ($user === null) {
                $this->command?->warn("Skipped {$email} — account not found.");

                continue;
            }

            $profile = $user->therapistProfile;

            if ($profile === null) {
                $this->command?->warn("Skipped {$email} — no therapist profile.");

                continue;
            }

            $usedBytes = (int) round($scenario['used_gb'] * 1024 * 1024 * 1024);

            $profile->update([
                'max_storage' => self::QUOTA_MB,
                'storage_used_bytes' => $usedBytes,
            ]);

            $user->update(['first_name' => $scenario['label']]);

            Cache::forget("therapist:{$profile->id}:storage_used_bytes");
            Cache::forget('admin:storage:stats');

            $percent = round(($usedBytes / (self::QUOTA_MB * 1024 * 1024)) * 100, 1);
            $status = $percent >= 95 ? 'FULL' : ($percent >= 80 ? 'WARNING' : 'NORMAL');

            $this->command?->line(sprintf(
                '  • %s → %.1f GB used (%.1f%%) [%s]',
                $email,
                $scenario['used_gb'],
                $percent,
                $status,
            ));

            $updated++;
        }

        if ($updated === 0) {
            $this->command?->error('No therapist accounts updated. Run DatabaseSeeder first.');

            return;
        }

        $this->seedSampleLogs();

        $this->command?->newLine();
        $this->command?->info('Done. Check /admin-dashboard/storage and LogBull (http://localhost:4005).');
        $this->command?->warn('Note: therlink:reconcile-storage resets usage from document rows — avoid running it on this demo data.');
    }

    private function seedSampleLogs(): void
    {
        $this->command?->info('Writing sample storage warning logs…');

        $warningProfile = TherapistProfile::query()
            ->whereHas('user', fn ($q) => $q->where('email', 'angelo54@example.net'))
            ->first();

        if ($warningProfile !== null) {
            /** @var IStorageService $storageService */
            $storageService = app(IStorageService::class);
            $storageService->notifyAfterUpload($warningProfile->id, 'normal', 79.0);
        }

        $fullProfile = TherapistProfile::query()
            ->whereHas('user', fn ($q) => $q->where('email', 'itorp@example.com'))
            ->first();

        if ($fullProfile !== null) {
            $quotaBytes = self::QUOTA_MB * 1024 * 1024;
            $usedBytes = (int) $fullProfile->fresh()->storage_used_bytes;
            $incomingBytes = 500 * 1024 * 1024;

            try {
                UploadGuard::check(
                    therapistProfileId: $fullProfile->id,
                    incomingFileBytes: $incomingBytes,
                    currentUsedBytes: $usedBytes,
                    quotaBytes: $quotaBytes,
                );
            } catch (Throwable) {
                // Expected — generates "Storage: quota exceeded, upload blocked" warning log.
            }
        }
    }
}
