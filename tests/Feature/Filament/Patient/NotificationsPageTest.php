<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Notifications;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

function notifPatientContext(): array
{
    $adminUser = User::factory()->admin()->create();
    $therapistUser = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
        'first_name' => 'Nadia',
        'last_name' => 'Patient',
    ]);

    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    return compact('patientUser', 'adminUser', 'therapistUser', 'profile');
}

function createNotifForUser(int $toUserId, array $overrides = []): Notification
{
    $admin = User::query()->where('role', 'admin')->first()
        ?? User::factory()->admin()->create();

    $status = $overrides['status'] ?? 'unread';

    return Notification::query()->create(array_merge([
        'from_user_id' => $admin->id,
        'to_user_id' => $toUserId,
        'user_id' => $toUserId,
        'title' => 'Test notification',
        'message' => 'This is a test notification message.',
        'body' => 'This is a test notification message.',
        'type' => 'patient_created',
        'status' => $status,
        'read_at' => $status === 'read' ? now() : null,
    ], $overrides));
}

describe('Patient notifications page access', function (): void {
    it('redirects guests to login', function (): void {
        $this->get('/patient-dashboard/notifications')
            ->assertRedirect();
    });

    it('allows authenticated patient to access the page', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->assertOk()
            ->assertSee('Notifications');
    });

    it('rejects non-patient users', function (): void {
        $therapist = User::factory()->therapist()->create();

        $this->actingAs($therapist);

        Livewire::test(Notifications::class)
            ->assertForbidden();
    });
});

describe('Patient notifications tabs', function (): void {
    it('shows all notifications on the All tab', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id, ['title' => 'Unread notice']);
        createNotifForUser((int) $patientUser->id, ['title' => 'Read notice', 'status' => 'read', 'read_at' => now()]);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->assertSee('Unread notice')
            ->assertSee('Read notice');
    });

    it('shows only unread notifications on the Unread tab', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id, ['title' => 'Fresh one']);
        createNotifForUser((int) $patientUser->id, ['title' => 'Old one', 'status' => 'read', 'read_at' => now()]);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('setTab', 'unread')
            ->assertSee('Fresh one')
            ->assertDontSee('Old one');
    });
});

describe('Patient notifications actions', function (): void {
    it('marks a notification as read and does not touch other users', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $otherPatientUser = User::factory()->patient()->create(['is_active' => true]);

        $own = createNotifForUser((int) $patientUser->id, ['title' => 'Own']);
        $other = createNotifForUser((int) $otherPatientUser->id, ['title' => 'Other']);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('markAsRead', $own->id)
            ->assertOk();

        expect($own->fresh()->read_at)->not->toBeNull();
        expect($other->fresh()->read_at)->toBeNull();
    });

    it('does not mark a notification belonging to another user via ownership guard', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $otherPatientUser = User::factory()->patient()->create(['is_active' => true]);
        $other = createNotifForUser((int) $otherPatientUser->id);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('markAsRead', $other->id)
            ->assertForbidden();

        expect($other->fresh()->read_at)->toBeNull();
    });

    it('marks all unread as read for the authenticated user only', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $otherPatientUser = User::factory()->patient()->create(['is_active' => true]);

        $a = createNotifForUser((int) $patientUser->id, ['title' => 'A']);
        $b = createNotifForUser((int) $patientUser->id, ['title' => 'B']);
        $c = createNotifForUser((int) $otherPatientUser->id, ['title' => 'C']);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('markAllAsRead')
            ->assertOk();

        expect($a->fresh()->read_at)->not->toBeNull();
        expect($b->fresh()->read_at)->not->toBeNull();
        expect($c->fresh()->read_at)->toBeNull();
    });
});

describe('Patient notifications nav badge', function (): void {
    it('reflects the unread count', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id);
        createNotifForUser((int) $patientUser->id);
        createNotifForUser((int) $patientUser->id, ['status' => 'read', 'read_at' => now()]);

        $this->actingAs($patientUser);

        expect(Notifications::getNavigationBadge())->toBe('2');
    });

    it('returns null when there are no unread notifications', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id, ['status' => 'read', 'read_at' => now()]);

        $this->actingAs($patientUser);

        expect(Notifications::getNavigationBadge())->toBeNull();
    });
});

describe('Patient notifications empty state', function (): void {
    it('renders empty state when the user has no notifications', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->assertSee('No notifications yet');
    });

    it('renders empty state on unread tab when all are read', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id, ['status' => 'read', 'read_at' => now()]);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('setTab', 'unread')
            ->assertSee('No notifications yet');
    });

    it('renders empty state on system tab', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('setTab', 'system')
            ->assertSee('No notifications yet');
    });

    it('renders empty state on activity tab', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('setTab', 'activity')
            ->assertSee('No notifications yet');
    });
});
