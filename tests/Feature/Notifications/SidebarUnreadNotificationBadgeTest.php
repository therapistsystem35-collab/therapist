<?php

declare(strict_types=1);

use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function sidebarBadgeTherapistUser(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

function sidebarBadgePatientFor(User $patientUser): Patient
{
    return Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => sidebarBadgeTherapistUser()->id,
    ]);
}

function sidebarBadgeNotification(int $toUserId, array $overrides = []): Notification
{
    $fromUser = $overrides['from_user_id'] ?? User::factory()->admin()->create()->id;
    $status = $overrides['status'] ?? 'unread';

    return Notification::query()->create(array_merge([
        'from_user_id' => $fromUser,
        'to_user_id' => $toUserId,
        'user_id' => $toUserId,
        'title' => 'Visible notification',
        'message' => 'Notification body',
        'body' => 'Notification body',
        'type' => 'patient_created',
        'status' => $status,
        'read_at' => $status === 'read' ? now() : null,
        'severity' => null,
    ], $overrides));
}

function sidebarBadgeGuardianWithWard(): array
{
    $guardian = User::factory()->patient()->create(['is_active' => true]);
    $wardUser = User::factory()->patient()->create(['is_active' => true]);
    $wardPatient = sidebarBadgePatientFor($wardUser);

    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $wardPatient->id,
    ]);

    return compact('guardian', 'wardUser', 'wardPatient');
}

it('counts guardian own and ward unread notifications through the service', function (): void {
    ['guardian' => $guardian, 'wardUser' => $wardUser] = sidebarBadgeGuardianWithWard();
    $otherUser = User::factory()->patient()->create(['is_active' => true]);

    sidebarBadgeNotification((int) $guardian->id, ['title' => 'Guardian own']);
    sidebarBadgeNotification((int) $wardUser->id, ['title' => 'Ward unread']);
    sidebarBadgeNotification((int) $wardUser->id, [
        'title' => 'Ward read',
        'status' => 'read',
        'read_at' => now(),
    ]);
    sidebarBadgeNotification((int) $otherUser->id, ['title' => 'Other unread']);

    expect(app(NotificationService::class)->unreadCount((int) $guardian->id))->toBe(2);
});

it('shows guardian own and ward rows in the patient notifications inbox', function (): void {
    ['guardian' => $guardian, 'wardUser' => $wardUser] = sidebarBadgeGuardianWithWard();
    $otherUser = User::factory()->patient()->create(['is_active' => true]);

    sidebarBadgeNotification((int) $guardian->id, ['title' => 'Guardian own notice']);
    sidebarBadgeNotification((int) $wardUser->id, ['title' => 'Ward notice']);
    sidebarBadgeNotification((int) $otherUser->id, ['title' => 'Hidden other notice']);

    $titles = app(NotificationService::class)
        ->listForUser((int) $guardian->id, new NotificationFilterData)
        ->pluck('title');

    expect($titles)->toContain('Guardian own notice', 'Ward notice')
        ->not->toContain('Hidden other notice');
});

it('allows a guardian to mark a ward notification as read', function (): void {
    ['guardian' => $guardian, 'wardUser' => $wardUser] = sidebarBadgeGuardianWithWard();
    $notice = sidebarBadgeNotification((int) $wardUser->id, [
        'title' => 'Ward mark read',
        'user_id' => null,
    ]);

    app(NotificationService::class)->markAsRead((int) $notice->id, (int) $guardian->id);

    expect($notice->fresh()->read_at)->not->toBeNull()
        ->and($notice->fresh()->status)->toBe('read');
});

it('keeps non-guardian notification visibility unchanged', function (): void {
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    sidebarBadgePatientFor($patientUser);
    $otherUser = User::factory()->patient()->create(['is_active' => true]);

    sidebarBadgeNotification((int) $patientUser->id, ['title' => 'Own only']);
    sidebarBadgeNotification((int) $otherUser->id, ['title' => 'Still hidden']);

    $titles = app(NotificationService::class)
        ->listForUser((int) $patientUser->id, new NotificationFilterData)
        ->pluck('title');

    expect($titles)->toContain('Own only')
        ->not->toContain('Still hidden')
        ->and(app(NotificationService::class)->unreadCount((int) $patientUser->id))->toBe(1);
});

it('isolates ward notifications between different guardians', function (): void {
    ['guardian' => $guardianA, 'wardUser' => $wardUserA] = sidebarBadgeGuardianWithWard();
    ['guardian' => $guardianB, 'wardUser' => $wardUserB] = sidebarBadgeGuardianWithWard();

    sidebarBadgeNotification((int) $wardUserA->id, ['title' => 'Guardian A ward']);
    sidebarBadgeNotification((int) $wardUserB->id, ['title' => 'Guardian B ward']);
    sidebarBadgeNotification((int) $guardianB->id, ['title' => 'Guardian B own']);

    $titles = app(NotificationService::class)
        ->listForUser((int) $guardianA->id, new NotificationFilterData)
        ->pluck('title');

    expect($titles)->toContain('Guardian A ward')
        ->not->toContain('Guardian B ward', 'Guardian B own')
        ->and(app(NotificationService::class)->unreadCount((int) $guardianA->id))->toBe(1);
});

it('boots each panel notifications page with the SPA root', function (string $url, callable $user): void {
    $actor = $user();
    sidebarBadgeNotification((int) $actor->id);

    $this->actingAs($actor)
        ->get($url)
        ->assertOk()
        ->assertSee('id="root"', false);
})->with([
    'admin' => [
        '/admin-dashboard/notifications',
        fn (): User => User::factory()->admin()->create(),
    ],
    'physio' => [
        '/physio-dashboard/notifications',
        function (): User {
            return sidebarBadgeTherapistUser();
        },
    ],
    'patient' => [
        '/patient-dashboard/notifications',
        function (): User {
            $patientUser = User::factory()->patient()->create(['is_active' => true]);
            sidebarBadgePatientFor($patientUser);

            return $patientUser;
        },
    ],
]);
