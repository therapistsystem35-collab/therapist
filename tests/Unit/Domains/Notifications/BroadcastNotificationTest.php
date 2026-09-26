<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Notifications\Actions\BroadcastNotificationAction;
use App\Domains\Notifications\DTO\BroadcastNotificationData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Events\NotificationInboxUpdated;
use App\Domains\Notifications\Jobs\BroadcastNotificationsJob;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Queue::fake();
});

it('resolves all users excluding admins inactive blocked and soft-deleted', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    $patient = User::factory()->patient()->create(['is_active' => true]);
    $inactive = User::factory()->therapist()->create(['is_active' => false]);
    $blocked = User::factory()->patient()->create([
        'is_active' => true,
        'blocked_at' => now(),
    ]);
    $trashed = User::factory()->therapist()->create(['is_active' => true]);
    $trashed->delete();

    $ids = app(NotificationService::class)->resolveBroadcastRecipientIds(BroadcastAudience::AllUsers);

    expect($ids)->toContain((int) $therapist->id)
        ->and($ids)->toContain((int) $patient->id)
        ->and($ids)->not->toContain((int) $admin->id)
        ->and($ids)->not->toContain((int) $inactive->id)
        ->and($ids)->not->toContain((int) $blocked->id)
        ->and($ids)->not->toContain((int) $trashed->id);
});

it('resolves all therapists with active and unblocked filters', function (): void {
    $activeTherapist = User::factory()->therapist()->create(['is_active' => true]);
    $inactiveTherapist = User::factory()->therapist()->create(['is_active' => false]);
    $patient = User::factory()->patient()->create(['is_active' => true]);

    $ids = app(NotificationService::class)->resolveBroadcastRecipientIds(BroadcastAudience::AllTherapists);

    expect($ids)->toBe([(int) $activeTherapist->id])
        ->and($ids)->not->toContain((int) $inactiveTherapist->id)
        ->and($ids)->not->toContain((int) $patient->id);
});

it('resolves therapists by current plan subscription', function (): void {
    $starterPlan = SubscriptionPlan::factory()->create(['name' => 'Starter']);
    $basicPlan = SubscriptionPlan::factory()->create(['name' => 'Basic']);

    $starterTherapist = User::factory()->therapist()->create(['is_active' => true]);
    $basicTherapist = User::factory()->therapist()->create(['is_active' => true]);
    $upgradedTherapist = User::factory()->therapist()->create(['is_active' => true]);
    $inactiveOnStarter = User::factory()->therapist()->create(['is_active' => false]);

    Subscription::factory()->create([
        'therapist_id' => $starterTherapist->id,
        'plan_id' => $starterPlan->id,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $basicTherapist->id,
        'plan_id' => $basicPlan->id,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $upgradedTherapist->id,
        'plan_id' => $starterPlan->id,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $upgradedTherapist->id,
        'plan_id' => $basicPlan->id,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $inactiveOnStarter->id,
        'plan_id' => $starterPlan->id,
    ]);

    $starterIds = app(NotificationService::class)->resolveBroadcastRecipientIds(
        BroadcastAudience::TherapistsByPlan,
        [],
        (int) $starterPlan->id,
    );

    expect($starterIds)->toBe([(int) $starterTherapist->id])
        ->and($starterIds)->not->toContain((int) $basicTherapist->id)
        ->and($starterIds)->not->toContain((int) $upgradedTherapist->id)
        ->and($starterIds)->not->toContain((int) $inactiveOnStarter->id);

    $basicIds = app(NotificationService::class)->resolveBroadcastRecipientIds(
        BroadcastAudience::TherapistsByPlan,
        [],
        (int) $basicPlan->id,
    );

    expect($basicIds)->toEqualCanonicalizing([
        (int) $basicTherapist->id,
        (int) $upgradedTherapist->id,
    ]);
});

it('requires a plan id for therapists by plan broadcasts', function (): void {
    expect(fn () => app(NotificationService::class)->resolveBroadcastRecipientIds(
        BroadcastAudience::TherapistsByPlan,
    ))->toThrow(InvalidArgumentException::class);
});

it('resolves all patients with active and unblocked filters', function (): void {
    $activePatient = User::factory()->patient()->create(['is_active' => true]);
    $blockedPatient = User::factory()->patient()->create([
        'is_active' => true,
        'blocked_at' => now(),
    ]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);

    $ids = app(NotificationService::class)->resolveBroadcastRecipientIds(BroadcastAudience::AllPatients);

    expect($ids)->toBe([(int) $activePatient->id])
        ->and($ids)->not->toContain((int) $blockedPatient->id)
        ->and($ids)->not->toContain((int) $therapist->id);
});

it('resolves multiple specific users without active or blocked filters', function (): void {
    $inactive = User::factory()->therapist()->create(['is_active' => false]);
    $blocked = User::factory()->patient()->create([
        'is_active' => true,
        'blocked_at' => now(),
    ]);
    $adminTarget = User::factory()->admin()->create(['is_active' => true]);

    $ids = app(NotificationService::class)->resolveBroadcastRecipientIds(
        BroadcastAudience::SpecificUser,
        [(int) $inactive->id, (int) $blocked->id, (int) $adminTarget->id],
    );

    expect($ids)->toBe([
        (int) $inactive->id,
        (int) $blocked->id,
        (int) $adminTarget->id,
    ]);
});

it('drops soft-deleted ids from a specific-user list and keeps the rest', function (): void {
    $alive = User::factory()->therapist()->create(['is_active' => true]);
    $trashed = User::factory()->therapist()->create(['is_active' => true]);
    $trashed->delete();

    $ids = app(NotificationService::class)->resolveBroadcastRecipientIds(
        BroadcastAudience::SpecificUser,
        [(int) $trashed->id, (int) $alive->id],
    );

    expect($ids)->toBe([(int) $alive->id]);
});

it('rejects non-admin actors', function (): void {
    $therapist = User::factory()->therapist()->create();
    $patient = User::factory()->patient()->create();

    expect(fn () => app(BroadcastNotificationAction::class)->execute(new BroadcastNotificationData(
        audience: BroadcastAudience::AllPatients,
        title: 'Hello',
        message: 'Body',
        actorUserId: (int) $therapist->id,
    )))->toThrow(AuthorizationException::class);

    expect(fn () => app(BroadcastNotificationAction::class)->execute(new BroadcastNotificationData(
        audience: BroadcastAudience::SpecificUser,
        title: 'Hello',
        message: 'Body',
        actorUserId: (int) $patient->id,
        specificUserIds: [(int) $therapist->id],
    )))->toThrow(AuthorizationException::class);
});

it('rejects audiences over the max recipient cap', function (): void {
    expect(fn () => BroadcastNotificationAction::rejectOversizedAudience(
        BroadcastNotificationAction::MAX_RECIPIENTS_PER_BROADCAST + 1,
    ))->toThrow(InvalidArgumentException::class, 'maximum');

    expect(fn () => BroadcastNotificationAction::rejectOversizedAudience(
        BroadcastNotificationAction::MAX_RECIPIENTS_PER_BROADCAST,
    ))->not->toThrow(InvalidArgumentException::class);
});

it('audits then dispatches with resolved recipient ids', function (): void {
    Event::fake([NotificationInboxUpdated::class]);

    $admin = User::factory()->admin()->create();
    $therapistA = User::factory()->therapist()->create(['is_active' => true]);
    $therapistB = User::factory()->therapist()->create(['is_active' => true]);
    User::factory()->patient()->create(['is_active' => true]);

    $longBody = str_repeat('x', 250);

    $result = app(BroadcastNotificationAction::class)->execute(new BroadcastNotificationData(
        audience: BroadcastAudience::AllTherapists,
        title: 'Plan update',
        message: $longBody,
        actorUserId: (int) $admin->id,
    ));

    expect($result['recipient_count'])->toBe(2)
        ->and($result['recipient_ids'])->toEqualCanonicalizing([
            (int) $therapistA->id,
            (int) $therapistB->id,
        ]);

    Event::assertNotDispatched(NotificationInboxUpdated::class);

    $audit = AuditLog::query()->where('action', 'admin.broadcast_notification_sent')->sole();
    expect($audit->user_id)->toBe((int) $admin->id)
        ->and($audit->new_values['audience'])->toBe('all_therapists')
        ->and($audit->new_values['recipient_count'])->toBe(2)
        ->and($audit->new_values['title'])->toBe('Plan update')
        ->and($audit->new_values['specific_user_ids'])->toBe([])
        ->and(mb_strlen((string) $audit->new_values['body']))->toBe(200);

    Queue::assertPushed(BroadcastNotificationsJob::class, function (BroadcastNotificationsJob $job) use ($admin, $therapistA, $therapistB, $longBody): bool {
        return $job->fromUserId === (int) $admin->id
            && $job->title === 'Plan update'
            && $job->message === $longBody
            && collect($job->recipientUserIds)->sort()->values()->all()
                === collect([(int) $therapistA->id, (int) $therapistB->id])->sort()->values()->all();
    });
});

it('creates one admin_broadcast row per recipient with correct from and to', function (): void {
    $admin = User::factory()->admin()->create();
    $recipients = User::factory()->therapist()->count(3)->create(['is_active' => true]);

    $job = new BroadcastNotificationsJob(
        fromUserId: (int) $admin->id,
        title: 'Maintenance',
        message: 'Platform maintenance tonight.',
        recipientUserIds: $recipients->pluck('id')->map(fn ($id): int => (int) $id)->all(),
    );

    app()->call([$job, 'handle']);

    $rows = Notification::query()
        ->where('type', SystemNotificationType::AdminBroadcast->value)
        ->orderBy('to_user_id')
        ->get();

    expect($rows)->toHaveCount(3)
        ->and($rows->pluck('from_user_id')->unique()->all())->toBe([(int) $admin->id])
        ->and($rows->pluck('to_user_id')->map(fn ($id): int => (int) $id)->sort()->values()->all())
        ->toEqual($recipients->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all())
        ->and($rows->every(fn (Notification $n): bool => (int) $n->user_id === (int) $n->to_user_id))->toBeTrue()
        ->and($rows->every(fn (Notification $n): bool => $n->title === 'Maintenance'))->toBeTrue()
        ->and($rows->every(fn (Notification $n): bool => $n->severity === null))->toBeTrue()
        ->and($rows->every(fn (Notification $n): bool => ($n->metadata['source'] ?? null) === 'admin_broadcast'))->toBeTrue();
});

it('chunks large audiences into multiple broadcast jobs', function (): void {
    $admin = User::factory()->admin()->create();
    $chunk = BroadcastNotificationAction::RECIPIENT_CHUNK_SIZE;
    $recipients = User::factory()->therapist()->count($chunk + 3)->create(['is_active' => true]);

    $result = app(BroadcastNotificationAction::class)->execute(new BroadcastNotificationData(
        audience: BroadcastAudience::AllTherapists,
        title: 'Chunked blast',
        message: 'Hello everyone.',
        actorUserId: (int) $admin->id,
    ));

    expect($result['recipient_count'])->toBe($chunk + 3);

    Queue::assertPushed(BroadcastNotificationsJob::class, 2);

    $jobs = Queue::pushed(BroadcastNotificationsJob::class);
    $flat = collect($jobs)
        ->flatMap(static fn (BroadcastNotificationsJob $job): array => $job->recipientUserIds)
        ->map(static fn ($id): int => (int) $id)
        ->sort()
        ->values()
        ->all();

    expect(collect($jobs)->every(
        static fn (BroadcastNotificationsJob $job): bool => $job->fromUserId === (int) $admin->id
            && count($job->recipientUserIds) <= BroadcastNotificationAction::RECIPIENT_CHUNK_SIZE,
    ))->toBeTrue()
        ->and($flat)->toBe(
            $recipients->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all(),
        );
});

it('audits therapists-by-plan broadcasts with plan metadata', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Starter']);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    app(BroadcastNotificationAction::class)->execute(new BroadcastNotificationData(
        audience: BroadcastAudience::TherapistsByPlan,
        title: 'Starter perk',
        message: 'New feature unlocked.',
        actorUserId: (int) $admin->id,
        subscriptionPlanId: (int) $plan->id,
    ));

    $audit = AuditLog::query()->where('action', 'admin.broadcast_notification_sent')->sole();

    expect($audit->new_values['audience'])->toBe('therapists_by_plan')
        ->and($audit->new_values['recipient_count'])->toBe(1)
        ->and($audit->new_values['plan_id'])->toBe((int) $plan->id)
        ->and($audit->new_values['plan_name'])->toBe('Starter');

    Queue::assertPushed(BroadcastNotificationsJob::class, function (BroadcastNotificationsJob $job) use ($admin, $therapist): bool {
        return $job->fromUserId === (int) $admin->id
            && $job->recipientUserIds === [(int) $therapist->id];
    });
});

it('audits specific-user broadcasts with specific_user_ids array', function (): void {
    $admin = User::factory()->admin()->create();
    $targetA = User::factory()->patient()->create(['is_active' => false]);
    $targetB = User::factory()->therapist()->create(['is_active' => true]);

    app(BroadcastNotificationAction::class)->execute(new BroadcastNotificationData(
        audience: BroadcastAudience::SpecificUser,
        title: 'Direct note',
        message: 'Hello patients',
        actorUserId: (int) $admin->id,
        specificUserIds: [(int) $targetA->id, (int) $targetB->id],
    ));

    $audit = AuditLog::query()->where('action', 'admin.broadcast_notification_sent')->sole();

    expect($audit->new_values['audience'])->toBe('specific_user')
        ->and($audit->new_values['recipient_count'])->toBe(2)
        ->and($audit->new_values['specific_user_ids'])->toBe([(int) $targetA->id, (int) $targetB->id])
        ->and($audit->new_values['body'])->toBe('Hello patients');

    Queue::assertPushed(BroadcastNotificationsJob::class, function (BroadcastNotificationsJob $job) use ($admin, $targetA, $targetB): bool {
        return $job->fromUserId === (int) $admin->id
            && $job->recipientUserIds === [(int) $targetA->id, (int) $targetB->id];
    });
});

it('includes admin_broadcast in system type values used by the inbox system tab', function (): void {
    $values = array_map(
        static fn (SystemNotificationType $case): string => $case->value,
        SystemNotificationType::cases(),
    );

    expect($values)->toContain('admin_broadcast')
        ->and(SystemNotificationType::AdminBroadcast->label())->toBe('Admin Broadcast');
});
