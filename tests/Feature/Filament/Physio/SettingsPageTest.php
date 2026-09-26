<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Events\TherapistReminderTimingChanged;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsLocationsTab;
use App\Filament\Physio\Livewire\PhysioSettingsProfileTab;
use App\Filament\Physio\Livewire\PhysioSettingsRemindersTab;
use App\Filament\Physio\Livewire\PhysioSettingsSecurityTab;
use App\Filament\Physio\Pages\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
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

it('forbids starter-plan therapists from selecting a reminder mode', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->call('selectReminderMode', 'fixed_time')
        ->assertForbidden();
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

it('re-renders the clinic locations list immediately after add and delete', function (): void {
    $user = physioSettingsTherapist();
    assignTherapistPlanFeatures($user, SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    $component = Livewire::test(PhysioSettingsLocationsTab::class)
        ->assertSee('No clinic locations yet')
        ->call('saveLocationFromClient', null, [
            'name' => 'Badaro Clinic',
            'address' => 'Badaro Main St',
            'phone' => '+96170333333',
            'maps_url' => 'https://maps.google.com/?q=Badaro',
            'is_default' => true,
        ])
        ->assertHasNoErrors()
        ->assertSee('Badaro Clinic')
        ->assertDontSee('No clinic locations yet');

    $component->call('saveLocationFromClient', null, [
        'name' => 'Verdun Clinic',
        'address' => 'Verdun St',
        'phone' => '+96170555555',
        'maps_url' => 'https://maps.google.com/?q=Verdun',
        'is_default' => false,
    ])
        ->assertHasNoErrors()
        ->assertSee('Verdun Clinic');

    $verdun = TherapistLocation::query()->where('name', 'Verdun Clinic')->firstOrFail();

    $component->call('deleteLocation', (int) $verdun->id)
        ->assertDontSee('Verdun Clinic')
        ->assertSee('Badaro Clinic');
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

it('saves practice timezone on the profile, leaves appointment rows untouched and re-arms their reminders', function (): void {
    Queue::fake();
    $user = physioSettingsTherapist();
    assignTherapistBasicAutomationPlan($user);
    $user->therapistProfile->update(['timezone' => 'Asia/Beirut']);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $user->id,
    ]);
    $date = now()->addDays(3)->toDateString();
    $oldJobId = (string) Str::uuid();
    $appointment = AppointmentSchedule::query()->create([
        'therapist_id' => $user->id,
        'patient_id' => $patient->id,
        'date' => $date,
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
        'reminder_job_id' => $oldJobId,
    ]);
    $this->actingAs($user);

    Livewire::test(PhysioSettingsProfileTab::class)
        ->assertSet('formTimezone', 'Asia/Beirut')
        ->assertSee('Changing it never changes appointment times. Reminders for all scheduled appointments will be sent according to the new time zone.')
        ->assertSee('Reminders not yet sent will follow the new time zone.')
        ->assertDontSee('nothing already scheduled will move')
        ->set('formTimezone', 'America/Toronto')
        ->call('saveTimezone')
        ->assertHasNoErrors()
        ->assertNotified('Practice time zone saved')
        ->assertDispatched('physio-settings-timezone-updated');

    $fresh = $appointment->fresh();

    expect($user->therapistProfile->fresh()->timezone)->toBe('America/Toronto')
        ->and($fresh->timezone)->toBe('Asia/Beirut')
        ->and($fresh->date->toDateString())->toBe($date)
        ->and(substr((string) $fresh->time, 0, 8))->toBe('10:00:00')
        ->and($fresh->reminder_job_id)->not->toBeNull()
        ->and($fresh->reminder_job_id)->not->toBe($oldJobId);

    Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $appointment->id
        && $job->jobId === $fresh->reminder_job_id);

    $audit = AuditLog::query()->where('action', 'therapist.timezone_updated')->sole();

    expect($audit->old_values)->toMatchArray(['timezone' => 'Asia/Beirut'])
        ->and($audit->new_values)->toMatchArray(['timezone' => 'America/Toronto'])
        ->and(AuditLog::query()->where('action', 'reminder.timezone_change_rearmed')->sole()->new_values['reminders_rearmed'])->toBe(1);
});

it('counts, before saving, the appointments a zone change would mark completed', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 10, 20, 10, 0, 0, 'Africa/Freetown'));
    $user = physioSettingsTherapist();
    $user->therapistProfile->update(['timezone' => 'Africa/Freetown']);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $user->id,
    ]);
    // 11:00 today: 11:00Z in Freetown, 08:00Z in Beirut, so over once Beirut applies.
    AppointmentSchedule::query()->create([
        'therapist_id' => $user->id,
        'patient_id' => $patient->id,
        'date' => '2026-10-20',
        'time' => '11:00:00',
        'timezone' => 'Africa/Freetown',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ]);
    $this->actingAs($user);

    Livewire::test(PhysioSettingsProfileTab::class)
        ->assertSee('will be marked completed, because')
        ->assertSee('already ended in the new time zone.')
        ->set('formTimezone', 'Asia/Beirut')
        ->call('timezoneChangeCompletionCount')
        ->assertReturned(1)
        ->set('formTimezone', 'Africa/Freetown')
        ->call('timezoneChangeCompletionCount')
        ->assertReturned(0);

    expect($user->therapistProfile->fresh()->timezone)->toBe('Africa/Freetown');
    Carbon::setTestNow();
});

it('re-arms from a reminder settings save only when timing is part of it, including an unchanged re-save', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $user->therapistProfile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '08:00:00',
    ])->save();
    $this->actingAs($user);
    Event::fake([TherapistReminderTimingChanged::class]);

    $tab = Livewire::test(PhysioSettingsRemindersTab::class)
        ->set('formReminderDisplayName', 'Dr. Charbel Clinic')
        ->call('saveReminderSettings')
        ->assertHasNoErrors();

    expect($user->therapistProfile->fresh()->reminder_display_name)->toBe('Dr. Charbel Clinic');
    Event::assertNotDispatched(TherapistReminderTimingChanged::class);

    $tab->call('saveReminderSettings')->assertHasNoErrors();
    Event::assertDispatched(TherapistReminderTimingChanged::class, 1);

    $tab->set('formReminderDisplayName', 'Dr. Charbel')
        ->set('formReminderTime', '09:30')
        ->call('saveReminderSettings')
        ->assertHasNoErrors();
    Event::assertDispatched(TherapistReminderTimingChanged::class, 2);
    expect($user->therapistProfile->fresh()->reminder_time)->toBe('09:30:00');
});

it('labels the fixed daily send time with the practice zone and refreshes it after a zone change', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $user->therapistProfile->forceFill([
        'timezone' => 'Asia/Beirut',
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '08:00:00',
    ])->save();
    $this->actingAs($user);

    $tab = Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertSee('In your practice time zone: Beirut Time');

    $user->therapistProfile->update(['timezone' => 'Africa/Freetown']);

    $tab->dispatch('physio-settings-timezone-updated')
        ->assertSee('In your practice time zone: Freetown')
        ->assertDontSee('In your practice time zone: Beirut Time');
});

it('persists a captured map pin sent with the location draft', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioSettingsLocationsTab::class)
        ->call('saveLocationFromClient', null, [
            'name' => 'Hamra Clinic',
            'address' => '',
            'phone' => '',
            'maps_url' => '',
            'latitude' => '33.8959203',
            'longitude' => '35.4784300',
            'is_default' => false,
        ])
        ->assertHasNoErrors()
        ->assertNotified();

    $location = TherapistLocation::query()
        ->where('therapist_profile_id', $user->therapistProfile->id)
        ->where('name', 'Hamra Clinic')
        ->firstOrFail();

    // decimal:7 casts to string, so compare as strings on purpose.
    expect((string) $location->latitude)->toBe('33.8959203')
        ->and((string) $location->longitude)->toBe('35.4784300')
        ->and($location->maps_url)->toBeNull();
});

it('reads the pin out of a pasted Maps link before saving', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    $url = 'https://www.google.com/maps/place/Clinic/@33.8900000,35.4700000,17z/data=!3m1!4b1!4m6!3m5!1s0x0:0x0!8m2!3d33.8961234!4d35.4812345';

    Livewire::test(PhysioSettingsLocationsTab::class)
        ->call('pinFromMapsUrl', $url)
        ->assertReturned(['latitude' => '33.8961234', 'longitude' => '35.4812345'])
        ->call('pinFromMapsUrl', 'https://example.com/not-a-map')
        ->assertReturned(null);
});

it('rejects a map pin with only one coordinate', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioSettingsLocationsTab::class)
        ->call('saveLocationFromClient', null, [
            'name' => 'Half Pin Clinic',
            'latitude' => '33.8959203',
            'longitude' => '',
        ])
        ->assertHasErrors(['formLocation.longitude']);

    expect(TherapistLocation::query()->where('name', 'Half Pin Clinic')->exists())->toBeFalse();
});

it('keeps the saved map pin when the reminder preview location is saved', function (): void {
    $user = physioSettingsTherapistWithPlanAndLocation(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    $location = $user->therapistProfile->locations()->firstOrFail();
    $location->forceFill(['latitude' => '33.8959203', 'longitude' => '35.4784300'])->save();

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->set('previewLocationId', (int) $location->id)
        ->set('formPreviewLocation.address', 'Hamra Street, Building 7')
        ->call('savePreviewLocationDetails')
        ->assertHasNoErrors();

    $fresh = $location->fresh();

    expect($fresh->address)->toBe('Hamra Street, Building 7')
        ->and((string) $fresh->latitude)->toBe('33.8959203')
        ->and((string) $fresh->longitude)->toBe('35.4784300');
});
