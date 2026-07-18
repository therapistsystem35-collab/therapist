<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Notifications;
use Livewire\Livewire;

function physioNotifTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function physioNotifCreate(int $toUserId, int $fromUserId, array $overrides = []): Notification
{
    $status = $overrides['status'] ?? 'unread';

    return Notification::query()->create(array_merge([
        'from_user_id' => $fromUserId,
        'to_user_id' => $toUserId,
        'user_id' => $toUserId,
        'title' => 'Session completed',
        'message' => 'Patient completed their session today.',
        'body' => 'Patient completed their session today.',
        'type' => 'physio_session_completed',
        'status' => $status,
        'read_at' => $status === 'read' ? now() : null,
        'severity' => 'success',
    ], $overrides));
}

describe('Physio notification detail modal', function (): void {
    it('opens detail for an owned notification and shows full content', function (): void {
        $therapist = physioNotifTherapist();
        $admin = User::factory()->admin()->create();

        $notification = physioNotifCreate((int) $therapist->id, (int) $admin->id, [
            'title' => 'Assessment due tomorrow',
            'body' => 'Complete the initial assessment for this patient.',
        ]);

        $this->actingAs($therapist);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertSet('viewingNotificationId', $notification->id)
            ->assertSee('Assessment due tomorrow')
            ->assertSee('Complete the initial assessment for this patient.')
            ->assertSee('Session Completed');
    });

    it('marks an unread notification as read when opening detail', function (): void {
        $therapist = physioNotifTherapist();
        $admin = User::factory()->admin()->create();

        $notification = physioNotifCreate((int) $therapist->id, (int) $admin->id);

        $this->actingAs($therapist);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertSet('viewingNotificationId', $notification->id)
            ->assertDispatched('refresh-sidebar');

        expect($notification->fresh()->read_at)->not->toBeNull();
        expect(Notifications::getNavigationBadge())->toBeNull();
    });

    it('does not refresh sidebar badge when opening an already-read notification', function (): void {
        $therapist = physioNotifTherapist();
        $admin = User::factory()->admin()->create();

        $notification = physioNotifCreate((int) $therapist->id, (int) $admin->id, [
            'status' => 'read',
            'read_at' => now()->subHour(),
        ]);

        $this->actingAs($therapist);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertNotDispatched('refresh-sidebar');
    });

    it('opens detail for an already-read notification', function (): void {
        $therapist = physioNotifTherapist();
        $admin = User::factory()->admin()->create();

        $notification = physioNotifCreate((int) $therapist->id, (int) $admin->id, [
            'status' => 'read',
            'read_at' => now()->subHour(),
            'title' => 'Read notice',
        ]);

        $this->actingAs($therapist);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertSet('viewingNotificationId', $notification->id)
            ->assertSee('Read notice')
            ->assertSee('Read');
    });

    it('forbids opening another users notification', function (): void {
        $therapist = physioNotifTherapist();
        $otherTherapist = physioNotifTherapist();
        $admin = User::factory()->admin()->create();

        $foreign = physioNotifCreate((int) $otherTherapist->id, (int) $admin->id);

        $this->actingAs($therapist);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $foreign->id)
            ->assertForbidden();

        expect($foreign->fresh()->read_at)->toBeNull();
    });

    it('clears viewing state when closing detail', function (): void {
        $therapist = physioNotifTherapist();
        $admin = User::factory()->admin()->create();

        $notification = physioNotifCreate((int) $therapist->id, (int) $admin->id);

        $this->actingAs($therapist);

        Livewire::test(Notifications::class)
            ->call('openNotificationDetail', $notification->id)
            ->assertSet('viewingNotificationId', $notification->id)
            ->call('closeNotificationDetail')
            ->assertSet('viewingNotificationId', null);
    });
});
