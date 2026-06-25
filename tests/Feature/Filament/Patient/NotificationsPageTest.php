<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Notifications;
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
        'therapist_id' => $profile->id,
    ]);

    return compact('patientUser', 'adminUser', 'therapistUser', 'profile');
}

function createNotifForUser(int $toUserId, array $overrides = []): Notification
{
    $admin = User::query()->where('role', 'admin')->first()
        ?? User::factory()->admin()->create();

    return Notification::query()->create(array_merge([
        'from_user_id' => $admin->id,
        'to_user_id' => $toUserId,
        'title' => 'Test notification',
        'message' => 'This is a test notification message.',
        'type' => 'security',
        'status' => 'unread',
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
        createNotifForUser((int) $patientUser->id, ['title' => 'Read notice', 'status' => 'read']);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->assertSee('Unread notice')
            ->assertSee('Read notice');
    });

    it('shows only unread notifications on the Unread tab', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id, ['title' => 'Fresh one']);
        createNotifForUser((int) $patientUser->id, ['title' => 'Old one', 'status' => 'read']);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('setFilter', 'unread')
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
            ->call('markRead', $own->id)
            ->assertOk();

        expect($own->fresh()->status)->toBe('read');
        expect($other->fresh()->status)->toBe('unread');
    });

    it('does not mark a notification belonging to another user via ownership guard', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $otherPatientUser = User::factory()->patient()->create(['is_active' => true]);
        $other = createNotifForUser((int) $otherPatientUser->id);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('markRead', $other->id)
            ->assertOk();

        expect($other->fresh()->status)->toBe('unread');
    });

    it('marks all unread as read for the authenticated user only', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $otherPatientUser = User::factory()->patient()->create(['is_active' => true]);

        $a = createNotifForUser((int) $patientUser->id, ['title' => 'A']);
        $b = createNotifForUser((int) $patientUser->id, ['title' => 'B']);
        $c = createNotifForUser((int) $otherPatientUser->id, ['title' => 'C']);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('markAllRead')
            ->assertOk();

        expect($a->fresh()->status)->toBe('read');
        expect($b->fresh()->status)->toBe('read');
        expect($c->fresh()->status)->toBe('unread');
    });
});

describe('Patient notifications nav badge', function (): void {
    it('reflects the unread count', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id);
        createNotifForUser((int) $patientUser->id);
        createNotifForUser((int) $patientUser->id, ['status' => 'read']);

        $this->actingAs($patientUser);

        expect(Notifications::getNavigationBadge())->toBe('2');
    });

    it('returns null when there are no unread notifications', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id, ['status' => 'read']);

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

    it('renders caught-up message on unread tab when all are read', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        createNotifForUser((int) $patientUser->id, ['status' => 'read']);

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('setFilter', 'unread')
            ->assertSee("You're all caught up", escape: false);
    });

    it('renders system empty message on system tab', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('setFilter', 'system')
            ->assertSee('No system alerts');
    });

    it('renders activity empty message on activity tab', function (): void {
        ['patientUser' => $patientUser] = notifPatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Notifications::class)
            ->call('setFilter', 'activity')
            ->assertSee('No activity yet');
    });
});
