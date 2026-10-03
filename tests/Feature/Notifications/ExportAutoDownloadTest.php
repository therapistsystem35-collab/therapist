<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Livewire\ExportAutoDownload;
use Livewire\Livewire;

function exportAutoDownloadTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function exportAutoDownloadNotification(int $toUserId, int $fromUserId, array $overrides = []): Notification
{
    $status = $overrides['status'] ?? 'unread';

    return Notification::query()->create(array_merge([
        'from_user_id' => $fromUserId,
        'to_user_id' => $toUserId,
        'user_id' => $toUserId,
        'title' => 'Export Ready',
        'message' => 'Your export is ready.',
        'body' => 'Your export is ready.',
        'type' => 'export_ready',
        'status' => $status,
        'read_at' => $status === 'read' ? now() : null,
        'severity' => 'success',
        'metadata' => [
            'action_url' => 'https://example.test/physio-dashboard/physio-exports/1/download',
            'action_expires_at' => now()->addHours(48)->toIso8601String(),
        ],
    ], $overrides));
}

it('dispatches download for a ready export without marking the notification read', function (): void {
    $therapist = exportAutoDownloadTherapist();
    $admin = User::factory()->admin()->create();
    $notification = exportAutoDownloadNotification((int) $therapist->id, (int) $admin->id);

    $this->actingAs($therapist);

    Livewire::test(ExportAutoDownload::class)
        ->dispatch('export-ready-auto-download', id: (int) $notification->id)
        ->assertDispatched(
            'download-notification-export',
            url: 'https://example.test/physio-dashboard/physio-exports/1/download',
        );

    expect($notification->fresh()->read_at)->toBeNull();
});

it('does not dispatch download for expired export_ready notifications', function (): void {
    $therapist = exportAutoDownloadTherapist();
    $admin = User::factory()->admin()->create();
    $notification = exportAutoDownloadNotification((int) $therapist->id, (int) $admin->id, [
        'metadata' => [
            'action_url' => 'https://example.test/physio-dashboard/physio-exports/2/download',
            'action_expires_at' => now()->subMinute()->toIso8601String(),
        ],
    ]);

    $this->actingAs($therapist);

    Livewire::test(ExportAutoDownload::class)
        ->dispatch('export-ready-auto-download', id: (int) $notification->id)
        ->assertNotDispatched('download-notification-export');
});

it('does not dispatch download for another users notification', function (): void {
    $owner = exportAutoDownloadTherapist();
    $stranger = exportAutoDownloadTherapist();
    $admin = User::factory()->admin()->create();
    $notification = exportAutoDownloadNotification((int) $owner->id, (int) $admin->id);

    $this->actingAs($stranger);

    Livewire::test(ExportAutoDownload::class)
        ->dispatch('export-ready-auto-download', id: (int) $notification->id)
        ->assertNotDispatched('download-notification-export');
});

it('ignores non export_ready notifications', function (): void {
    $therapist = exportAutoDownloadTherapist();
    $admin = User::factory()->admin()->create();
    $notification = exportAutoDownloadNotification((int) $therapist->id, (int) $admin->id, [
        'type' => 'admin_broadcast',
        'metadata' => [
            'action_url' => 'https://example.test/should-not-download',
        ],
    ]);

    $this->actingAs($therapist);

    Livewire::test(ExportAutoDownload::class)
        ->dispatch('export-ready-auto-download', id: (int) $notification->id)
        ->assertNotDispatched('download-notification-export');
});
