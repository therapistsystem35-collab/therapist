<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Notifications as PatientNotifications;
use App\Livewire\NotificationBadge;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Livewire\Livewire;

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

    $this->actingAs($guardian);

    Livewire::test(PatientNotifications::class)
        ->assertSee('Guardian own notice')
        ->assertSee('Ward notice')
        ->assertDontSee('Hidden other notice');
});

it('allows a guardian to mark a ward notification as read', function (): void {
    ['guardian' => $guardian, 'wardUser' => $wardUser] = sidebarBadgeGuardianWithWard();
    $notice = sidebarBadgeNotification((int) $wardUser->id, [
        'title' => 'Ward mark read',
        'user_id' => null,
    ]);

    $this->actingAs($guardian);

    Livewire::test(PatientNotifications::class)
        ->call('markAsRead', $notice->id)
        ->assertOk();

    expect($notice->fresh()->read_at)->not->toBeNull()
        ->and($notice->fresh()->status)->toBe('read');
});

it('keeps non-guardian notification visibility unchanged', function (): void {
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    sidebarBadgePatientFor($patientUser);
    $otherUser = User::factory()->patient()->create(['is_active' => true]);

    sidebarBadgeNotification((int) $patientUser->id, ['title' => 'Own only']);
    sidebarBadgeNotification((int) $otherUser->id, ['title' => 'Still hidden']);

    $this->actingAs($patientUser);

    Livewire::test(PatientNotifications::class)
        ->assertSee('Own only')
        ->assertDontSee('Still hidden');

    expect(app(NotificationService::class)->unreadCount((int) $patientUser->id))->toBe(1);
});

it('isolates ward notifications between different guardians', function (): void {
    ['guardian' => $guardianA, 'wardUser' => $wardUserA] = sidebarBadgeGuardianWithWard();
    ['guardian' => $guardianB, 'wardUser' => $wardUserB] = sidebarBadgeGuardianWithWard();

    sidebarBadgeNotification((int) $wardUserA->id, ['title' => 'Guardian A ward']);
    sidebarBadgeNotification((int) $wardUserB->id, ['title' => 'Guardian B ward']);
    sidebarBadgeNotification((int) $guardianB->id, ['title' => 'Guardian B own']);

    $this->actingAs($guardianA);

    Livewire::test(PatientNotifications::class)
        ->assertSee('Guardian A ward')
        ->assertDontSee('Guardian B ward')
        ->assertDontSee('Guardian B own');

    expect(app(NotificationService::class)->unreadCount((int) $guardianA->id))->toBe(1);
});

it('renders the shared live notification badge with polling and refresh listener behavior', function (): void {
    ['guardian' => $guardian, 'wardUser' => $wardUser] = sidebarBadgeGuardianWithWard();
    $notice = sidebarBadgeNotification((int) $wardUser->id);
    sidebarBadgeNotification((int) $guardian->id);

    $this->actingAs($guardian);

    $component = Livewire::test(NotificationBadge::class)
        ->assertSet('count', 2)
        ->assertSeeHtml('wire:poll.visible.120s="refresh"')
        ->assertSeeHtml('data-sidebar="menu-badge"')
        ->assertSee('2');

    app(NotificationService::class)->markAsRead((int) $notice->id, (int) $guardian->id);

    $component
        ->dispatch('refresh-sidebar')
        ->assertSet('count', 1)
        ->assertSee('1');

    $component
        ->dispatch('notification-inbox-unread', count: 7)
        ->assertSet('count', 7);
});

it('renders the notification badge as a danger laralcn menu badge', function (): void {
    $user = User::factory()->admin()->create();
    sidebarBadgeNotification((int) $user->id);

    $this->actingAs($user);

    Livewire::test(NotificationBadge::class)
        ->assertSet('count', 1)
        ->assertSeeHtml('wire:poll.visible.120s="refresh"')
        ->assertSeeHtml('data-sidebar="menu-badge"')
        ->assertSeeHtml('var(--admin-danger, var(--physio-danger, #dc2626))')
        ->assertSeeHtml('text-white')
        ->assertSee('1');
});

it('attaches the laralcn badge to the notifications nav item instead of settings', function (): void {
    $user = User::factory()->admin()->create();
    sidebarBadgeNotification((int) $user->id);

    $this->actingAs($user);

    $html = view('filament.shared.laralcn.sidebar-nav-groups', [
        'panelId' => 'admin',
        'navGroups' => [
            NavigationGroup::make('System')->items([
                NavigationItem::make('Notifications')->url('/admin/notifications'),
                NavigationItem::make('Settings')->url('/admin/settings'),
            ]),
        ],
    ])->render();

    $notificationsPosition = strpos($html, 'href="/admin/notifications"');
    $badgePosition = strpos($html, 'data-sidebar="menu-badge"');
    $settingsPosition = strpos($html, 'href="/admin/settings"');

    expect($notificationsPosition)->not->toBeFalse()
        ->and($badgePosition)->not->toBeFalse()
        ->and($settingsPosition)->not->toBeFalse()
        ->and($badgePosition)->toBeGreaterThan($notificationsPosition)
        ->and($badgePosition)->toBeLessThan($settingsPosition)
        ->and(substr_count($html, 'data-sidebar="menu-badge"'))->toBe(1);
});

it('renders the admin sidebar badge beside notifications and not settings', function (): void {
    $admin = User::factory()->admin()->create();
    sidebarBadgeNotification((int) $admin->id);

    $html = $this->actingAs($admin)
        ->get('/admin-dashboard/notifications')
        ->assertOk()
        ->getContent();

    $notificationsPosition = strpos($html, '/admin-dashboard/notifications');
    $badgePosition = strpos($html, 'data-sidebar="menu-badge"', $notificationsPosition ?: 0);
    $settingsPosition = strpos($html, '/admin-dashboard/settings', $notificationsPosition ?: 0);

    expect($notificationsPosition)->not->toBeFalse()
        ->and($badgePosition)->not->toBeFalse()
        ->and($settingsPosition)->not->toBeFalse()
        ->and($badgePosition)->toBeGreaterThan($notificationsPosition)
        ->and($badgePosition)->toBeLessThan($settingsPosition)
        ->and($html)->toContain('var(--admin-danger, var(--physio-danger, #dc2626))');
});

it('renders the physio sidebar badge beside notifications and not settings', function (): void {
    $physio = sidebarBadgeTherapistUser();
    sidebarBadgeNotification((int) $physio->id);

    $html = $this->actingAs($physio)
        ->get('/physio-dashboard/notifications')
        ->assertOk()
        ->getContent();

    $notificationsPosition = strpos($html, '/physio-dashboard/notifications');
    $badgePosition = strpos($html, 'data-sidebar="menu-badge"', $notificationsPosition ?: 0);
    $settingsPosition = strpos($html, '/physio-dashboard/settings', $notificationsPosition ?: 0);

    expect($notificationsPosition)->not->toBeFalse()
        ->and($badgePosition)->not->toBeFalse()
        ->and($settingsPosition)->not->toBeFalse()
        ->and($badgePosition)->toBeGreaterThan($notificationsPosition)
        ->and($badgePosition)->toBeLessThan($settingsPosition)
        ->and($html)->toContain('var(--admin-danger, var(--physio-danger, #dc2626))');
});

it('renders the patient sidebar badge on notifications with the danger badge variant', function (): void {
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    sidebarBadgePatientFor($patientUser);
    sidebarBadgeNotification((int) $patientUser->id);

    $html = $this->actingAs($patientUser)
        ->get('/patient-dashboard/notifications')
        ->assertOk()
        ->getContent();

    $notificationsPosition = strpos($html, '/patient-dashboard/notifications');
    $badgePosition = strpos($html, 'data-sidebar="menu-badge"', $notificationsPosition ?: 0);
    $profilePosition = strpos($html, '/patient-dashboard/profile', $notificationsPosition ?: 0);

    expect($notificationsPosition)->not->toBeFalse()
        ->and($badgePosition)->not->toBeFalse()
        ->and($profilePosition)->not->toBeFalse()
        ->and($badgePosition)->toBeGreaterThan($notificationsPosition)
        ->and($badgePosition)->toBeLessThan($profilePosition)
        ->and($html)->toContain('var(--admin-danger, var(--physio-danger, #dc2626))')
        ->and($html)->toContain('data-patient-laralcn-shell');
});

it('styles unread notification rows with attention styling and a trailing icon', function (): void {
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    sidebarBadgePatientFor($patientUser);
    sidebarBadgeNotification((int) $patientUser->id, ['title' => 'Unread row styling']);

    $html = $this->actingAs($patientUser)
        ->get('/patient-dashboard/notifications')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('notif-item unread')
        ->and($html)->toContain('notif-item__trail')
        ->and($html)->toContain('css/filament/shared/notifications.css');
});
