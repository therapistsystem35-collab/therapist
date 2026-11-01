<?php

declare(strict_types=1);

use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Notifications as AdminNotifications;
use App\Filament\Physio\Pages\Notifications as PhysioNotifications;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

function sharedNotifCreate(int $toUserId, int $fromUserId, array $overrides = []): Notification
{
    return Notification::query()->create(array_merge([
        'from_user_id' => $fromUserId,
        'to_user_id' => $toUserId,
        'user_id' => $toUserId,
        'title' => 'Test notification',
        'message' => 'This is a test notification message.',
        'body' => 'This is a test notification message.',
        'type' => 'patient_created',
        'status' => 'unread',
        'read_at' => null,
        'severity' => null,
    ], $overrides));
}

function sharedNotifPatientContext(): array
{
    $adminUser = User::factory()->admin()->create();
    $therapistUser = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
    ]);

    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    return compact('patientUser', 'adminUser', 'therapistUser', 'profile');
}

it('allows admin to access admin-dashboard notifications', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/notifications');

    $response->assertOk();
});

it('allows physio to access physio-dashboard notifications', function (): void {
    config(['theralink.react_preview' => false]);
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $response = $this->actingAs($therapist)->get('/physio-dashboard/notifications');

    $response->assertOk();
});



it('allows patient to access patient-dashboard notifications', function (): void {
    ['patientUser' => $patientUser] = sharedNotifPatientContext();

    $response = $this->actingAs($patientUser)->get('/patient-dashboard/notifications');

    $response->assertOk();
});

it('redirects unauthenticated users from admin notifications', function (): void {
    $this->get('/admin-dashboard/notifications')
        ->assertRedirect();
});

it('redirects unauthenticated users from physio notifications', function (): void {
    $this->get('/physio-dashboard/notifications')
        ->assertRedirect();
});

it('redirects unauthenticated users from patient notifications', function (): void {
    $this->get('/patient-dashboard/notifications')
        ->assertRedirect();
});

it('scopes notifications list to the authenticated user', function (): void {
    ['patientUser' => $patientUser, 'adminUser' => $adminUser] = sharedNotifPatientContext();

    $otherPatient = User::factory()->patient()->create(['is_active' => true]);

    sharedNotifCreate((int) $patientUser->id, (int) $adminUser->id, ['title' => 'Visible notice']);
    sharedNotifCreate((int) $otherPatient->id, (int) $adminUser->id, ['title' => 'Hidden notice']);

    $titles = app(NotificationService::class)
        ->listForUser((int) $patientUser->id, new NotificationFilterData)
        ->pluck('title');

    expect($titles)->toContain('Visible notice')->not->toContain('Hidden notice');
});


















