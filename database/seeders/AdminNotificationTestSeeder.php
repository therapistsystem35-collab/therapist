<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Rich admin inbox data for testing the notifications page.
 *
 * Login: admin@example.com / password → /admin-dashboard/notifications
 *
 * Idempotent — re-run safely; replaces only rows seeded by this class.
 *
 * php artisan db:seed --class=AdminNotificationTestSeeder
 */
class AdminNotificationTestSeeder extends Seeder
{
    public const TITLE_PREFIX = 'Notif demo — ';

    private const SEED_MARKER = 'admin-notification-test';

    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@example.com')->first();

        if ($admin === null) {
            $this->command?->warn('Admin account not found. Run AdminAccountSeeder first.');

            return;
        }

        $fromUser = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first()
            ?? $admin;

        $this->removePreviousSeedBatch((int) $admin->id);

        $entries = array_merge(
            $this->heroEntries(),
            $this->generatedEntries(),
        );

        foreach ($entries as $entry) {
            Notification::query()->create([
                'from_user_id' => $entry['from_user_id'] ?? $fromUser->id,
                'to_user_id' => $admin->id,
                'user_id' => $admin->id,
                'title' => self::TITLE_PREFIX.$entry['title'],
                'message' => $entry['message'],
                'body' => $entry['message'],
                'type' => $entry['type'],
                'status' => $entry['status'],
                'read_at' => $entry['read_at'],
                'severity' => $entry['severity'] ?? null,
                'metadata' => ['source' => self::SEED_MARKER],
                'created_at' => $entry['created_at'],
                'updated_at' => $entry['created_at'],
            ]);
        }

        $total = count($entries);
        $unread = collect($entries)->where('status', 'unread')->count();
        $read = $total - $unread;

        $this->command?->info("Seeded {$total} admin notifications ({$unread} unread, {$read} read).");
    }

    private function removePreviousSeedBatch(int $adminId): void
    {
        Notification::query()
            ->where('user_id', $adminId)
            ->where('title', 'like', self::TITLE_PREFIX.'%')
            ->delete();
    }

    /**
     * Hand-picked rows that mirror real admin alerts and UI screenshots.
     *
     * @return list<array<string, mixed>>
     */
    private function heroEntries(): array
    {
        return [
            [
                'title' => 'Therapist Account Suspended',
                'message' => 'Physio Demo account was suspended due to overdue subscription payment.',
                'type' => SystemNotificationType::ACCOUNT_SUSPENDED->value,
                'status' => 'unread',
                'read_at' => null,
                'severity' => 'danger',
                'created_at' => now()->setTime(9, 50),
            ],
            [
                'title' => 'Therapist Plan Expired',
                'message' => 'Starter plan for Physio Demo expired yesterday. Access is limited until renewal.',
                'type' => SystemNotificationType::SUB_EXPIRED->value,
                'status' => 'unread',
                'read_at' => null,
                'severity' => 'danger',
                'created_at' => now()->setTime(8, 0),
            ],
            [
                'title' => 'Storage at 95%',
                'message' => 'Ali Hassan crossed 95% of the assigned storage quota.',
                'type' => SystemNotificationType::STORAGE_95->value,
                'status' => 'unread',
                'read_at' => null,
                'severity' => 'warning',
                'created_at' => now()->subHours(5),
            ],
            [
                'title' => 'New Patient',
                'message' => 'Sarah Demo was registered under Physio Demo.',
                'type' => ClinicalNotificationType::PATIENT_CREATED->value,
                'status' => 'read',
                'read_at' => now()->subHours(1),
                'severity' => null,
                'created_at' => now()->subHours(2),
            ],
            [
                'title' => 'Subscription Expiring in 7 Days',
                'message' => 'Physio Demo subscription renews on '.now()->addDays(7)->format('M d, Y').'.',
                'type' => SystemNotificationType::SUB_EXPIRY_7D->value,
                'status' => 'read',
                'read_at' => now()->subDay(),
                'severity' => 'warning',
                'created_at' => now()->subDays(2),
            ],
            [
                'title' => 'Case Opened',
                'message' => 'Lower Back Rehabilitation case opened for Sarah Demo.',
                'type' => ClinicalNotificationType::CASE_OPENED->value,
                'status' => 'unread',
                'read_at' => null,
                'severity' => null,
                'created_at' => now()->subDays(3),
            ],
            [
                'title' => 'Account Reactivated',
                'message' => 'Itorp Chen therapist account was reactivated after payment.',
                'type' => SystemNotificationType::ACCOUNT_REACTIVATED->value,
                'status' => 'read',
                'read_at' => now()->subDays(4),
                'severity' => 'success',
                'created_at' => now()->subDays(5),
            ],
            [
                'title' => 'Reports Access Requested',
                'message' => 'Sarah Demo requested reports access from Physio Demo.',
                'type' => ClinicalNotificationType::REPORTS_ACCESS_REQUESTED->value,
                'status' => 'unread',
                'read_at' => null,
                'severity' => null,
                'created_at' => now()->subWeek()->addDay(),
            ],
        ];
    }

    /**
     * Bulk rows for pagination, filters, and date grouping.
     *
     * @return list<array<string, mixed>>
     */
    private function generatedEntries(): array
    {
        $entries = [];

        $templates = [
            [
                'title' => 'Storage at 80%',
                'message' => 'Therapist storage crossed the 80% threshold.',
                'type' => SystemNotificationType::STORAGE_80->value,
                'severity' => 'info',
            ],
            [
                'title' => 'Storage Full',
                'message' => 'A therapist reached the storage limit. Uploads are blocked.',
                'type' => SystemNotificationType::STORAGE_FULL->value,
                'severity' => 'danger',
            ],
            [
                'title' => 'Subscription Expiring Tomorrow',
                'message' => 'A therapist subscription expires in 24 hours.',
                'type' => SystemNotificationType::SUB_EXPIRY_1D->value,
                'severity' => 'warning',
            ],
            [
                'title' => 'Subscription Renewal Reminder',
                'message' => 'Grace period started for an expired therapist plan.',
                'type' => SystemNotificationType::SUB_RENEWAL_GRACE->value,
                'severity' => 'warning',
            ],
            [
                'title' => 'Patient Activated Portal',
                'message' => 'A patient completed portal activation.',
                'type' => ClinicalNotificationType::PATIENT_PORTAL_ACTIVATED->value,
                'severity' => null,
            ],
            [
                'title' => 'Case Closed',
                'message' => 'A rehabilitation case was marked as closed.',
                'type' => ClinicalNotificationType::CASE_CLOSED->value,
                'severity' => null,
            ],
            [
                'title' => 'Patient Inactive',
                'message' => 'No sessions recorded for a patient in 30 days.',
                'type' => ClinicalNotificationType::PATIENT_INACTIVITY->value,
                'severity' => null,
            ],
        ];

        // Today — extra rows for the TODAY group
        for ($i = 1; $i <= 6; $i++) {
            $template = $templates[$i % count($templates)];
            $isUnread = $i % 2 === 1;

            $entries[] = [
                ...$template,
                'status' => $isUnread ? 'unread' : 'read',
                'read_at' => $isUnread ? null : now()->subMinutes(30 + $i),
                'created_at' => now()->subHours($i),
            ];
        }

        // This week
        for ($i = 1; $i <= 14; $i++) {
            $template = $templates[($i + 2) % count($templates)];
            $isUnread = $i % 3 !== 0;
            $createdAt = now()->subDays($i)->setTime(10 + ($i % 8), ($i * 7) % 60);

            $entries[] = [
                ...$template,
                'status' => $isUnread ? 'unread' : 'read',
                'read_at' => $isUnread ? null : $createdAt->copy()->addHours(2),
                'created_at' => $createdAt,
            ];
        }

        // Earlier — enough volume to test pagination (50 per page)
        for ($i = 1; $i <= 42; $i++) {
            $template = $templates[$i % count($templates)];
            $isUnread = $i % 4 === 0;
            $createdAt = Carbon::parse('2026-01-15')->addDays($i)->setTime(9 + ($i % 10), ($i * 11) % 60);

            $entries[] = [
                ...$template,
                'status' => $isUnread ? 'unread' : 'read',
                'read_at' => $isUnread ? null : $createdAt->copy()->addDay(),
                'created_at' => $createdAt,
            ];
        }

        return $entries;
    }
}
