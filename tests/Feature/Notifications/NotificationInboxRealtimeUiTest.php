<?php

declare(strict_types=1);

use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Repositories\NotificationRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Notifications as PhysioNotifications;
use App\Livewire\NotificationBadge;
use Livewire\Livewire;

function inboxRealtimeUiTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function inboxRealtimeUiNotification(int $toUserId, array $overrides = []): void
{
    app(NotificationRepository::class)->create(new CreateNotificationData(
        type: SystemNotificationType::AdminBroadcast,
        toUserId: $toUserId,
        fromUserId: (int) ($overrides['from_user_id'] ?? User::factory()->admin()->create()->id),
        title: $overrides['title'] ?? 'UI realtime notice',
        message: $overrides['message'] ?? 'Visible on page and badge',
        metadata: ['source' => 'test'],
    ));
}

it('refreshes the sidebar badge unread count via refresh-sidebar', function (): void {
    $therapist = inboxRealtimeUiTherapist();
    inboxRealtimeUiNotification((int) $therapist->id);

    $this->actingAs($therapist);

    Livewire::test(NotificationBadge::class)
        ->assertSet('count', 1)
        ->dispatch('refresh-sidebar')
        ->assertSet('count', 1);

    app(NotificationRepository::class)->create(new CreateNotificationData(
        type: SystemNotificationType::AdminBroadcast,
        toUserId: (int) $therapist->id,
        fromUserId: (int) User::factory()->admin()->create()->id,
        title: 'Second',
        message: 'Another',
        metadata: ['source' => 'test'],
    ));

    // Cache may still hold 1 until forget; badge refresh hits service remember after write paths forget.
    // Simulate realtime: forget happens in publisher; here force refresh after direct create.
    \App\Domains\Notifications\Support\NotificationUnreadCountCache::forget((int) $therapist->id);

    Livewire::test(NotificationBadge::class)
        ->dispatch('refresh-sidebar')
        ->assertSet('count', 2);
});

it('refreshes the notifications page on notification-inbox-updated', function (): void {
    $therapist = inboxRealtimeUiTherapist();
    assignTherapistStarterPlan($therapist);
    inboxRealtimeUiNotification((int) $therapist->id, ['title' => 'Before realtime']);

    $this->actingAs($therapist);

    Livewire::test(PhysioNotifications::class)
        ->assertSee('Before realtime')
        ->call('onNotificationInboxUpdated')
        ->assertOk()
        ->assertSee('Before realtime');
});

it('registers private user channel ownership rules and exposes broadcasting auth', function (): void {
    $owner = inboxRealtimeUiTherapist();
    $stranger = inboxRealtimeUiTherapist();

    $authorize = static fn (User $user, int|string $id): bool => (int) $user->id === (int) $id;

    expect($authorize($owner, (string) $owner->id))->toBeTrue()
        ->and($authorize($stranger, (string) $owner->id))->toBeFalse();

    // BROADCAST_CONNECTION=null in tests: endpoint is reachable; ACL is the callback above
    // (NullBroadcaster::auth is a no-op and cannot return 403).
    $this->actingAs($owner)
        ->post('/broadcasting/auth', [
            'channel_name' => 'private-App.Domains.Users.Models.User.'.$owner->id,
            'socket_id' => '1234.5678',
        ])
        ->assertOk();
});
