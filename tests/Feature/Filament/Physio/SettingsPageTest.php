<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsLocationsTab;
use App\Filament\Physio\Livewire\PhysioSettingsProfileTab;
use App\Filament\Physio\Livewire\PhysioSettingsRemindersTab;
use App\Filament\Physio\Livewire\PhysioSettingsSecurityTab;
use App\Filament\Physio\Pages\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Livewire;

function physioSettingsTherapist(): User
{
    $user = User::factory()->therapist()->create([
        'password' => Hash::make('old-password'),
        'gender' => 'male',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

it('allows a physio therapist to mount the settings page shell', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    Livewire::test(Settings::class)
        ->assertSuccessful()
        ->assertSet('activeTab', 'profile');
});

it('allows a physio therapist to mount the profile tab with profile prefilled', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    Livewire::test(PhysioSettingsProfileTab::class)
        ->assertSuccessful()
        ->assertSet('formProfile.first_name', $user->first_name)
        ->assertSet('formProfile.last_name', $user->last_name)
        ->assertSet('formProfile.email', $user->email)
        ->assertSet('formProfile.phone', $user->phone)
        ->assertSet('formProfile.gender', 'male');
});

it('persists profile changes to the users table', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    Livewire::test(PhysioSettingsProfileTab::class)
        ->set('formProfile.first_name', 'Updated')
        ->set('formProfile.middle_name', 'Middle')
        ->set('formProfile.last_name', 'Therapist')
        ->set('formProfile.email', 'updated.therapist@example.com')
        ->set('formProfile.phone', '+96172222222')
        ->set('formProfile.gender', 'female')
        ->call('saveProfile')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->first_name)->toBe('Updated')
        ->and($user->middle_name)->toBe('Middle')
        ->and($user->last_name)->toBe('Therapist')
        ->and($user->email)->toBe('updated.therapist@example.com')
        ->and($user->phone)->toBe('+96172222222')
        ->and($user->gender)->toBe('female');
});

it('rejects duplicate email on profile save', function (): void {
    $user = physioSettingsTherapist();
    $other = User::factory()->therapist()->create([
        'email' => 'taken@example.com',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $this->actingAs($user);

    Livewire::test(PhysioSettingsProfileTab::class)
        ->set('formProfile.email', 'taken@example.com')
        ->call('saveProfile')
        ->assertHasErrors(['formProfile.email']);
});

it('rejects password change when current password is wrong', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    Livewire::test(PhysioSettingsSecurityTab::class)
        ->set('formSecurity.current_password', 'wrong-password')
        ->set('formSecurity.new_password', 'new-secure-password')
        ->set('formSecurity.confirm_password', 'new-secure-password')
        ->call('saveSecurity')
        ->assertHasErrors(['formSecurity.current_password']);
});

it('changes the therapist password when security form is valid', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    Livewire::test(PhysioSettingsSecurityTab::class)
        ->set('formSecurity.current_password', 'old-password')
        ->set('formSecurity.new_password', 'new-secure-password')
        ->set('formSecurity.confirm_password', 'new-secure-password')
        ->call('saveSecurity')
        ->assertHasNoErrors()
        ->assertSet('formSecurity.current_password', '')
        ->assertSet('formSecurity.new_password', '')
        ->assertSet('formSecurity.confirm_password', '');

    $user->refresh();

    expect(Hash::check('new-secure-password', $user->password))->toBeTrue();
});

it('rate limits therapist password change attempts to two per hour', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    $component = Livewire::test(PhysioSettingsSecurityTab::class);

    $component
        ->set('formSecurity.current_password', 'old-password')
        ->set('formSecurity.new_password', 'first-new-password')
        ->set('formSecurity.confirm_password', 'first-new-password')
        ->call('saveSecurity')
        ->assertHasNoErrors()
        ->assertNotified();

    $user->refresh();

    $component
        ->set('formSecurity.current_password', 'first-new-password')
        ->set('formSecurity.new_password', 'second-new-password')
        ->set('formSecurity.confirm_password', 'second-new-password')
        ->call('saveSecurity')
        ->assertHasNoErrors()
        ->assertNotified();

    $component
        ->set('formSecurity.current_password', 'second-new-password')
        ->set('formSecurity.new_password', 'third-new-password')
        ->set('formSecurity.confirm_password', 'third-new-password')
        ->call('saveSecurity')
        ->assertNotified();

    $user->refresh();

    expect(Hash::check('second-new-password', $user->password))->toBeTrue();
    expect(Hash::check('third-new-password', $user->password))->toBeFalse();
});

it('forbids admins from accessing the physio settings page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Settings::class)
        ->assertForbidden();
});

it('persists lbp rate without changing the display currency preference', function (): void {
    $user = physioSettingsTherapist();
    $user->therapistProfile->update(['currency' => 'USD', 'lbp_rate' => 90000]);
    $this->actingAs($user);

    Livewire::test(PhysioSettingsProfileTab::class)
        ->set('formCurrency', 'LBP')
        ->set('formLbpRate', '89,500')
        ->call('saveCurrency')
        ->assertHasNoErrors()
        ->assertNotified();

    $profile = $user->therapistProfile->fresh();

    expect($profile->currency)->toBe('USD')
        ->and($profile->lbp_rate)->toBe(89500.0);
});

it('shows a revoke control for a non-current device but not for the current one, even without a matching sessions row', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    $currentSessionId = Session::getId();

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'this-device'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '185.14.22.42',
        'session_id' => $currentSessionId,
        'last_seen_at' => now(),
    ]);

    $otherSessionId = Str::random(40);
    seedLiveSessionStore($otherSessionId);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'other-device'),
        'browser_name' => 'Firefox',
        'os_name' => 'Windows',
        'ip_address' => '91.108.4.10',
        'session_id' => $otherSessionId,
        'last_seen_at' => now()->subMinutes(5),
    ]);

    $html = Livewire::test(PhysioSettingsProfileTab::class)->assertSuccessful()->html();

    expect($html)->toContain('This device')
        ->and($html)->toContain('2 active devices')
        ->and($html)->toContain('Chrome on Windows')
        ->and($html)->toContain('Firefox on Windows')
        ->and($html)->not->toContain('Last seen')
        ->and($html)->not->toContain('185.xx.xx.42')
        ->and($html)->not->toContain('91.xx.xx.10')
        ->and($html)->not->toContain('dev-badge--active')
        ->and(substr_count($html, 'x-on:click="requestDeviceRevoke('))->toBe(1);
});

it('omits logged-out devices from the Devices card entirely', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'this-device'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '185.14.22.42',
        'session_id' => Session::getId(),
        'last_seen_at' => now(),
    ]);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'stale-device'),
        'browser_name' => 'Safari',
        'os_name' => 'MacOS',
        'ip_address' => '9.9.9.9',
        'session_id' => null,
        'last_seen_at' => now()->subDays(3),
    ]);

    $html = Livewire::test(PhysioSettingsProfileTab::class)->assertSuccessful()->html();

    expect($html)->toContain('This device')
        ->and($html)->toContain('1 active device')
        ->and($html)->toContain('Chrome on Windows')
        ->and($html)->not->toContain('Safari on MacOS')
        ->and($html)->not->toContain('Last seen')
        ->and($html)->not->toContain('dev-badge--active')
        ->and(substr_count($html, 'x-on:click="requestDeviceRevoke('))->toBe(0);
});

it('clears an expired session fingerprint on read and omits it from the Devices card', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'this-device'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '185.14.22.42',
        'session_id' => Session::getId(),
        'last_seen_at' => now(),
    ]);

    $expired = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'expired-other'),
        'browser_name' => 'Firefox',
        'os_name' => 'Windows',
        'ip_address' => '91.108.4.10',
        'session_id' => Str::random(40),
        'last_seen_at' => now()->subHours(2),
    ]);

    $html = Livewire::test(PhysioSettingsProfileTab::class)->assertSuccessful()->html();

    expect($expired->fresh()->session_id)->toBeNull()
        ->and($html)->toContain('This device')
        ->and($html)->toContain('1 active device')
        ->and($html)->not->toContain('Firefox on Windows')
        ->and($html)->not->toContain('Last seen')
        ->and($html)->not->toContain('dev-badge--active')
        ->and(substr_count($html, 'x-on:click="requestDeviceRevoke('))->toBe(0);
});

function physioSettingsTherapistWithPlanAndLocation(array $features): User
{
    $user = physioSettingsTherapist();
    assignTherapistPlanFeatures($user, $features);

    $user->therapistProfile?->locations()->create([
        'name' => 'Main Clinic',
        'address' => 'Hamra Street',
        'phone' => '+96170111111',
        'is_default' => true,
    ]);

    return $user;
}

it('hides the appointment reminder preview for starter-plan therapists', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($user);

    $pageHtml = Livewire::test(Settings::class)
        ->assertSuccessful()
        ->html();

    $locationsHtml = Livewire::test(PhysioSettingsLocationsTab::class)
        ->assertSuccessful()
        ->html();

    expect($pageHtml)->not->toContain('physio-settings-reminders')
        ->and($locationsHtml)->toContain('Clinic locations')
        ->and($locationsHtml)->not->toContain('WhatsApp reminders')
        ->and($locationsHtml)->not->toContain('appt-preview-card')
        ->and($locationsHtml)->not->toContain('Appointment Reminder')
        ->and($locationsHtml)->not->toContain('id="save-reminder-settings"');
});

it('shows the appointment reminder preview for basic-plan therapists', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    $locationsHtml = Livewire::test(PhysioSettingsLocationsTab::class)
        ->assertSuccessful()
        ->html();

    $remindersHtml = Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertSuccessful()
        ->html();

    expect($locationsHtml)->toContain('Clinic locations')
        ->and($remindersHtml)->toContain('Preview')
        ->and($remindersHtml)->toContain('WhatsApp reminders')
        ->and($remindersHtml)->toContain('id="save-reminder-settings"')
        ->and($remindersHtml)->not->toContain('Save preview location');
});

it('formats the appointment reminder preview sample date like sent reminder variables', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
    config(['app.timezone' => 'Asia/Beirut']);

    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    $component = Livewire::test(PhysioSettingsRemindersTab::class)->assertSuccessful();

    $viewData = (new ReflectionMethod(PhysioSettingsRemindersTab::class, 'getRemindersViewData'))
        ->invoke($component->instance());

    $sampleStart = now('Asia/Beirut')->addDay()->setTime(14, 30);

    expect($viewData['previewSampleAppointmentDate'])->toBe($sampleStart->format('M j, Y'))
        ->and($viewData['previewSampleAppointmentTime'])->toBe($sampleStart->format('g:i A'));

    Carbon::setTestNow();
});

function settingsReminderModeButtonHtml(string $html, string $mode): string
{
    preg_match_all('/<button\b[^>]*>/i', $html, $matches);

    foreach ($matches[0] as $button) {
        if (str_contains($button, 'data-reminder-mode="'.$mode.'"')) {
            return $button;
        }
    }

    return '';
}

function settingsReminderModeButtonIsSelected(string $html, string $mode): bool
{
    $button = settingsReminderModeButtonHtml($html, $mode);

    if ($button === '') {
        return false;
    }

    return (bool) preg_match('/(?:^|[\s])class="[^"]*\bis-selected\b[^"]*"/', $button);
}

it('marks the current when-to-send reminder option as selected', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    $html = Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertSuccessful()
        ->assertSet('formReminderMode', 'relative')
        ->html();

    expect($html)
        ->toContain('Change reminder timing?')
        ->and($html)->toContain('This applies to all patients with upcoming appointments.')
        ->and($html)->toContain('each patient gets a reminder 24 hours before their appointment')
        ->and($html)->toContain("every day at this time, for that day's appointments")
        ->and($html)->toContain('This only updates the form. Click Save to apply it to unsent reminders.')
        ->and(settingsReminderModeButtonIsSelected($html, 'relative'))->toBeTrue()
        ->and(settingsReminderModeButtonIsSelected($html, 'fixed_time'))->toBeFalse();
});

it('selects fixed daily time after confirming a reminder mode change', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    $html = Livewire::test(PhysioSettingsRemindersTab::class)
        ->call('selectReminderMode', 'fixed_time')
        ->assertSet('formReminderMode', 'fixed_time')
        ->html();

    expect(settingsReminderModeButtonIsSelected($html, 'fixed_time'))->toBeTrue()
        ->and(settingsReminderModeButtonIsSelected($html, 'relative'))->toBeFalse();
});

it('forbids starter-plan therapists from selecting a reminder mode', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->call('selectReminderMode', 'fixed_time')
        ->assertForbidden();
});

it('forbids starter-plan therapists from saving reminder preview location details', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->set('formPreviewLocation.address', 'Forged address')
        ->set('formPreviewLocation.phone', '+96170999999')
        ->call('savePreviewLocationDetails')
        ->assertForbidden();

    $location = $user->therapistProfile?->locations()->first();

    expect($location?->address)->toBe('Hamra Street')
        ->and($location?->phone)->toBe('+96170111111');
});

it('adds and updates clinic locations via saveLocationFromClient and saveLocation', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    $component = Livewire::test(PhysioSettingsLocationsTab::class)
        ->call('saveLocationFromClient', null, [
            'name' => 'Badaro Clinic',
            'address' => 'Badaro Main St',
            'phone' => '+96170333333',
            'maps_url' => 'https://maps.google.com/?q=Badaro',
            'is_default' => false,
        ])
        ->assertHasNoErrors()
        ->assertNotified();

    $location = TherapistLocation::query()
        ->where('therapist_profile_id', $user->therapistProfile->id)
        ->where('name', 'Badaro Clinic')
        ->first();

    expect($location)->not->toBeNull()
        ->and($location->address)->toBe('Badaro Main St')
        ->and($location->phone)->toBe('+96170333333')
        ->and($location->is_default)->toBeFalse();

    $component->call('saveLocationFromClient', (int) $location->id, [
        'name' => 'Badaro Clinic Updated',
        'address' => 'Badaro Main St Bldg 4',
        'phone' => '+96170444444',
        'maps_url' => 'https://maps.google.com/?q=BadaroUpdated',
        'is_default' => true,
    ])
        ->assertHasNoErrors()
        ->assertNotified();

    $fresh = $location->fresh();
    expect($fresh->name)->toBe('Badaro Clinic Updated')
        ->and($fresh->address)->toBe('Badaro Main St Bldg 4')
        ->and($fresh->phone)->toBe('+96170444444')
        ->and($fresh->is_default)->toBeTrue();
});

it('saves combined reminder settings atomically via saveReminderSettings', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->set('formReminderDisplayName', 'Dr. Charbel Clinic')
        ->set('formReminderMode', 'fixed_time')
        ->set('formReminderTime', '11:00')
        ->call('saveReminderSettings')
        ->assertHasNoErrors()
        ->assertNotified();

    $profile = $user->therapistProfile->fresh();
    expect($profile->reminder_display_name)->toBe('Dr. Charbel Clinic')
        ->and($profile->reminder_mode)->toBe(ReminderMode::FixedTime)
        ->and($profile->reminder_time)->toBe('11:00:00');
});

it('saves practice timezone on the therapist profile only', function (): void {
    $user = physioSettingsTherapist();
    $user->therapistProfile->update(['timezone' => 'Asia/Beirut']);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $user->id,
    ]);
    $appointment = AppointmentSchedule::query()->create([
        'therapist_id' => $user->id,
        'patient_id' => $patient->id,
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ]);
    $this->actingAs($user);

    Livewire::test(PhysioSettingsProfileTab::class)
        ->assertSet('formTimezone', 'Asia/Beirut')
        ->assertSee('Practice time zone')
        ->assertSee('Changing this only affects appointments you book after this change')
        ->assertSee('Beirut, Lebanon')
        ->assertSee('Search country or city')
        ->assertSeeHtml('practiceTimezoneInput')
        ->assertSeeHtml('timezoneSearchableSelect')
        ->set('formTimezone', 'America/Toronto')
        ->call('saveTimezone')
        ->assertHasNoErrors()
        ->assertNotified();

    expect($user->therapistProfile->fresh()->timezone)->toBe('America/Toronto')
        ->and($appointment->fresh()->timezone)->toBe('Asia/Beirut');

    $audit = AuditLog::query()->where('action', 'therapist.timezone_updated')->sole();

    expect($audit->old_values)->toMatchArray(['timezone' => 'Asia/Beirut'])
        ->and($audit->new_values)->toMatchArray(['timezone' => 'America/Toronto']);
});
