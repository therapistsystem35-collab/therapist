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

it('redirects physio notifications to the react preview', function (): void {
    $this->withoutVite();
    config(['theralink.react_preview' => true]);
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($therapist)
        ->get('/physio-dashboard/notifications')
        ->assertRedirect('/next/physio-dashboard/notifications');

    Livewire::actingAs($therapist)->test(PhysioNotifications::class)->assertSuccessful();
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

it('marks all notifications as read for a physio user', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $admin = User::factory()->admin()->create();

    sharedNotifCreate((int) $therapist->id, (int) $admin->id, ['title' => 'One']);
    sharedNotifCreate((int) $therapist->id, (int) $admin->id, ['title' => 'Two']);
    sharedNotifCreate((int) $therapist->id, (int) $admin->id, ['title' => 'Three']);

    $this->actingAs($therapist);

    Livewire::test(PhysioNotifications::class)
        ->call('markAllAsRead')
        ->assertOk();

    expect(Notification::query()->where('to_user_id', $therapist->id)->whereNull('read_at')->count())->toBe(0);
});

it('bulk deletes selected notifications and rejects foreign ownership', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $otherTherapist = User::factory()->therapist()->create();
    $admin = User::factory()->admin()->create();

    $first = sharedNotifCreate((int) $therapist->id, (int) $admin->id);
    $second = sharedNotifCreate((int) $therapist->id, (int) $admin->id);
    $third = sharedNotifCreate((int) $therapist->id, (int) $admin->id);
    $foreign = sharedNotifCreate((int) $otherTherapist->id, (int) $admin->id);

    $this->actingAs($therapist);

    Livewire::test(PhysioNotifications::class)
        ->set('selectedIds', [(string) $first->id, (string) $second->id])
        ->call('bulkDelete')
        ->assertOk();

    expect(Notification::query()->find($first->id))->toBeNull();
    expect(Notification::query()->find($second->id))->toBeNull();
    expect(Notification::query()->find($third->id))->not->toBeNull();

    expect(fn () => app(NotificationService::class)->bulkDelete([(int) $foreign->id], (int) $therapist->id))
        ->toThrow(AuthorizationException::class);
});

it('renders admin notifications page via Livewire', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test(AdminNotifications::class)
        ->assertOk()
        ->assertSee('Notifications');
});

it('shows TheraLink instead of the placeholder admin sender for clinical notifications', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $systemAdmin = User::factory()->admin()->create([
        'first_name' => 'Admin',
        'middle_name' => null,
        'last_name' => 'User',
    ]);

    sharedNotifCreate((int) $therapist->id, (int) $systemAdmin->id, [
        'title' => 'Case Closed',
        'type' => ClinicalNotificationType::CASE_CLOSED->value,
    ]);

    $this->actingAs($therapist);

    Livewire::test(PhysioNotifications::class)
        ->assertSeeHtml('title="TheraLink">TheraLink</span>')
        ->assertDontSeeHtml('title="Admin User">Admin User</span>');
});

it('keeps the real sender for admin-authored broadcast notifications', function (): void {
    $admin = User::factory()->admin()->create();
    $sender = User::factory()->admin()->create([
        'first_name' => 'Maya',
        'middle_name' => null,
        'last_name' => 'Admin',
    ]);

    sharedNotifCreate((int) $admin->id, (int) $sender->id, [
        'title' => 'Policy update',
        'type' => SystemNotificationType::AdminBroadcast->value,
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminNotifications::class)
        ->assertSeeHtml('title="Maya Admin">Maya Admin</span>')
        ->assertDontSeeHtml('title="TheraLink">TheraLink</span>');
});

it('keeps the real sender for referral gift grant notifications', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $sender = User::factory()->admin()->create([
        'first_name' => 'Gift',
        'middle_name' => null,
        'last_name' => 'Admin',
    ]);

    sharedNotifCreate((int) $therapist->id, (int) $sender->id, [
        'title' => 'You got a free month!',
        'type' => SystemNotificationType::REFERRAL_GIFT_GRANTED->value,
    ]);

    $this->actingAs($therapist);

    Livewire::test(PhysioNotifications::class)
        ->assertSeeHtml('title="Gift Admin">Gift Admin</span>')
        ->assertDontSeeHtml('title="TheraLink">TheraLink</span>');
});

it('paginates notifications at 50 per page', function (): void {
    $admin = User::factory()->admin()->create();

    for ($i = 1; $i <= 55; $i++) {
        sharedNotifCreate((int) $admin->id, (int) $admin->id, ['title' => "Notice {$i}"]);
    }

    $this->actingAs($admin);

    $component = Livewire::test(AdminNotifications::class);

    expect($component->get('currentPage'))->toBe(1)
        ->and($component->get('notifications')->count())->toBe(50)
        ->and($component->get('totalFilteredCount'))->toBe(55)
        ->and($component->get('lastPage'))->toBe(2);

    $component->call('gotoPage', 2);

    expect($component->get('currentPage'))->toBe(2)
        ->and($component->get('notifications')->count())->toBe(5);
});

it('resets to page 1 when custom notification date filters change', function (): void {
    $admin = User::factory()->admin()->create();

    for ($i = 1; $i <= 55; $i++) {
        sharedNotifCreate((int) $admin->id, (int) $admin->id, [
            'title' => "Custom range notice {$i}",
            'type' => 'system',
        ]);
    }

    $this->actingAs($admin);

    $component = Livewire::test(AdminNotifications::class)
        ->call('setDateRange', 'custom')
        ->call('gotoPage', 2)
        ->assertSet('currentPage', 2);

    $component
        ->set('customFrom', now()->subDays(7)->format('Y-m-d'))
        ->assertSet('currentPage', 1)
        ->set('customTo', now()->format('Y-m-d'))
        ->assertSet('currentPage', 1);
});

it('deleteAllFiltered deletes all matching notifications not just loaded', function (): void {
    $admin = User::factory()->admin()->create();

    for ($i = 1; $i <= 25; $i++) {
        sharedNotifCreate((int) $admin->id, (int) $admin->id, [
            'title' => "System notice {$i}",
            'type' => 'system',
        ]);
    }

    $this->actingAs($admin);

    $component = Livewire::test(AdminNotifications::class);

    $component->set('selectAll', true);
    $component->call('bulkDelete');

    expect(
        Notification::where('user_id', $admin->id)->count()
    )->toBe(0);
});
