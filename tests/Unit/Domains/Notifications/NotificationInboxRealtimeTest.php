<?php

declare(strict_types=1);

use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Events\NotificationInboxUpdated;
use App\Domains\Notifications\Events\System\ExportReady;
use App\Domains\Notifications\Jobs\BroadcastNotificationsJob;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;

function inboxRealtimeTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function inboxRealtimeCreateNotification(int $toUserId, array $overrides = []): Notification
{
    return app(NotificationService::class)->create(new CreateNotificationData(
        type: SystemNotificationType::AdminBroadcast,
        toUserId: $toUserId,
        fromUserId: (int) ($overrides['from_user_id'] ?? User::factory()->admin()->create()->id),
        title: $overrides['title'] ?? 'Inbox realtime',
        message: $overrides['message'] ?? 'Body for realtime card',
        metadata: ['source' => 'test'],
    ));
}

it('builds a private channel and slim broadcast payload on the event', function (): void {
    $event = new NotificationInboxUpdated(
        listenerUserId: 42,
        unreadCount: 3,
        notification: [
            'id' => 9,
            'title' => 'Hello',
            'type' => 'admin_broadcast',
            'body' => 'Preview',
            'created_at' => '2026-01-01T00:00:00+00:00',
        ],
        reason: 'created',
    );

    $channels = $event->broadcastOn();

    expect($event->broadcastAs())->toBe('notification.inbox.updated')
        ->and($channels)->toHaveCount(1)
        ->and($channels[0])->toBeInstanceOf(PrivateChannel::class)
        ->and($channels[0]->name)->toBe('private-App.Domains.Users.Models.User.42')
        ->and($event->broadcastWith())->toMatchArray([
            'unread_count' => 3,
            'reason' => 'created',
            'notification' => [
                'id' => 9,
                'title' => 'Hello',
                'type' => 'admin_broadcast',
                'body' => 'Preview',
                'created_at' => '2026-01-01T00:00:00+00:00',
            ],
        ]);
});

it('dispatches a slim created payload for the recipient', function (): void {
    Event::fake([NotificationInboxUpdated::class]);

    $therapist = inboxRealtimeTherapist();
    $notification = inboxRealtimeCreateNotification((int) $therapist->id);

    Event::assertDispatched(NotificationInboxUpdated::class, function (NotificationInboxUpdated $event) use ($therapist, $notification): bool {
        return $event->listenerUserId === (int) $therapist->id
            && $event->reason === 'created'
            && $event->unreadCount === 1
            && is_array($event->notification)
            && (int) $event->notification['id'] === (int) $notification->getKey()
            && $event->notification['title'] === 'Inbox realtime'
            && $event->notification['type'] === SystemNotificationType::AdminBroadcast->value
            && $event->notification['body'] === ''
            && array_key_exists('created_at', $event->notification);
    });
});

it('dispatches to guardians when a ward receives a notification', function (): void {
    Event::fake([NotificationInboxUpdated::class]);

    $guardian = User::factory()->patient()->create(['is_active' => true]);
    $wardUser = User::factory()->patient()->create(['is_active' => true]);
    $therapist = inboxRealtimeTherapist();
    $wardPatient = Patient::factory()->create([
        'user_id' => $wardUser->id,
        'therapist_id' => $therapist->id,
    ]);
    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $wardPatient->id,
    ]);

    inboxRealtimeCreateNotification((int) $wardUser->id);

    $listenerIds = Event::dispatched(NotificationInboxUpdated::class)
        ->map(static fn (array $args): int => (int) $args[0]->listenerUserId)
        ->all();

    expect($listenerIds)->toContain((int) $wardUser->id, (int) $guardian->id);
});

it('dispatches created events through NotificationService::notify', function (): void {
    Event::fake([NotificationInboxUpdated::class]);

    $therapist = inboxRealtimeTherapist();

    $admin = User::factory()->admin()->create();

    app(NotificationService::class)->notify(new ExportReady(
        requestedByUserId: (int) $therapist->id,
        fromUserId: (int) $admin->id,
        therapistName: 'Realtime Therapist',
        expiresAt: now()->addDay()->toDateTimeString(),
        downloadUrl: 'https://example.test/export',
    ));

    Event::assertDispatched(NotificationInboxUpdated::class, function (NotificationInboxUpdated $event) use ($therapist): bool {
        return $event->listenerUserId === (int) $therapist->id
            && $event->reason === 'created'
            && is_array($event->notification)
            && $event->unreadCount >= 1;
    });
});

it('adds a safe bell-menu hint to export ready realtime toasts', function (): void {
    Event::fake([NotificationInboxUpdated::class]);

    $therapist = inboxRealtimeTherapist();
    $admin = User::factory()->admin()->create();

    app(NotificationService::class)->notify(new ExportReady(
        requestedByUserId: (int) $therapist->id,
        fromUserId: (int) $admin->id,
        therapistName: 'Realtime Therapist',
        expiresAt: now()->addDay()->toDateTimeString(),
        downloadUrl: 'https://example.test/export',
    ));

    Event::assertDispatched(NotificationInboxUpdated::class, function (NotificationInboxUpdated $event) use ($therapist): bool {
        return $event->listenerUserId === (int) $therapist->id
            && is_array($event->notification)
            && $event->notification['type'] === SystemNotificationType::EXPORT_READY->value
            && $event->notification['title'] === 'Export Ready'
            && $event->notification['body'] === 'Your export is ready. Download starts in this tab, or use the bell menu.';
    });
});

it('dispatches count-only updates after mark as read', function (): void {
    Event::fake([NotificationInboxUpdated::class]);

    $therapist = inboxRealtimeTherapist();
    $notification = inboxRealtimeCreateNotification((int) $therapist->id);

    app(NotificationService::class)->markAsRead((int) $notification->getKey(), (int) $therapist->id);

    Event::assertDispatched(NotificationInboxUpdated::class, function (NotificationInboxUpdated $event) use ($therapist): bool {
        return $event->listenerUserId === (int) $therapist->id
            && $event->reason === 'count'
            && $event->notification === null
            && $event->unreadCount === 0;
    });
});

it('dispatches count-only updates after mark all as read and bulk delete', function (): void {
    $therapist = inboxRealtimeTherapist();
    inboxRealtimeCreateNotification((int) $therapist->id, ['title' => 'One']);
    inboxRealtimeCreateNotification((int) $therapist->id, ['title' => 'Two']);

    Event::fake([NotificationInboxUpdated::class]);

    app(NotificationService::class)->markAllAsRead((int) $therapist->id);

    Event::assertDispatched(NotificationInboxUpdated::class, function (NotificationInboxUpdated $event) use ($therapist): bool {
        return $event->listenerUserId === (int) $therapist->id
            && $event->reason === 'count'
            && $event->unreadCount === 0;
    });

    $again = inboxRealtimeCreateNotification((int) $therapist->id, ['title' => 'Three']);

    Event::fake([NotificationInboxUpdated::class]);

    app(NotificationService::class)->bulkDelete([(int) $again->getKey()], (int) $therapist->id);

    Event::assertDispatched(NotificationInboxUpdated::class, function (NotificationInboxUpdated $event) use ($therapist): bool {
        return $event->listenerUserId === (int) $therapist->id
            && $event->reason === 'count';
    });
});

it('dispatches created cards for admin broadcast job recipients after bulk insert', function (): void {
    Event::fake([NotificationInboxUpdated::class]);

    $admin = User::factory()->admin()->create();
    $recipients = User::factory()->therapist()->count(2)->create(['is_active' => true]);

    $job = new BroadcastNotificationsJob(
        fromUserId: (int) $admin->id,
        title: 'Realtime fan-out',
        message: 'Hello therapists',
        recipientUserIds: $recipients->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
    );

    app()->call([$job, 'handle']);

    $listenerIds = Event::dispatched(NotificationInboxUpdated::class)
        ->map(static fn (array $args): int => (int) $args[0]->listenerUserId)
        ->unique()
        ->values()
        ->all();

    expect($listenerIds)->toEqualCanonicalizing($recipients->pluck('id')->map(static fn ($id): int => (int) $id)->all());

    Event::assertDispatched(NotificationInboxUpdated::class, function (NotificationInboxUpdated $event): bool {
        return $event->reason === 'created'
            && is_array($event->notification)
            && $event->notification['title'] === 'Realtime fan-out'
            && $event->notification['body'] === ''
            && $event->unreadCount >= 1;
    });
});

it('redacts clinical copy from the realtime slim card', function (): void {
    Event::fake([NotificationInboxUpdated::class]);

    $therapist = inboxRealtimeTherapist();

    app(NotificationService::class)->create(new CreateNotificationData(
        type: ClinicalNotificationType::CASE_OPENED,
        toUserId: (int) $therapist->id,
        fromUserId: (int) User::factory()->admin()->create()->id,
        title: 'Case: Sensitive patient name',
        message: 'Clinical details that must not ride the websocket.',
        metadata: ['source' => 'test'],
    ));

    Event::assertDispatched(NotificationInboxUpdated::class, function (NotificationInboxUpdated $event) use ($therapist): bool {
        return $event->listenerUserId === (int) $therapist->id
            && is_array($event->notification)
            && $event->notification['title'] === 'New notification'
            && $event->notification['body'] === ''
            && $event->notification['type'] === 'case_opened';
    });
});
