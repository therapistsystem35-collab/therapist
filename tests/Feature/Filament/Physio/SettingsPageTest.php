<?php

declare(strict_types=1);

use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Settings;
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

it('allows a physio therapist to mount the settings page with profile prefilled', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    Livewire::test(Settings::class)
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

    Livewire::test(Settings::class)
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

    Livewire::test(Settings::class)
        ->set('formProfile.email', 'taken@example.com')
        ->call('saveProfile')
        ->assertHasErrors(['formProfile.email']);
});

it('rejects password change when current password is wrong', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    Livewire::test(Settings::class)
        ->set('formSecurity.current_password', 'wrong-password')
        ->set('formSecurity.new_password', 'new-secure-password')
        ->set('formSecurity.confirm_password', 'new-secure-password')
        ->call('saveSecurity')
        ->assertHasErrors(['formSecurity.current_password']);
});

it('changes the therapist password when security form is valid', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    Livewire::test(Settings::class)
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

    $component = Livewire::test(Settings::class);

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

it('persists currency and lbp rate to therapist profile', function (): void {
    $user = physioSettingsTherapist();
    $user->therapistProfile->update(['currency' => 'USD', 'lbp_rate' => 90000]);
    $this->actingAs($user);

    Livewire::test(Settings::class)
        ->set('formCurrency', 'LBP')
        ->set('formLbpRate', '89,500')
        ->call('saveCurrency')
        ->assertHasNoErrors()
        ->assertNotified();

    $profile = $user->therapistProfile->fresh();

    expect($profile->currency)->toBe('LBP')
        ->and($profile->lbp_rate)->toBe(89500.0);
});

it('shows a revoke control for a non-current device but not for the current one, even without a matching sessions row', function (): void {
    $user = physioSettingsTherapist();
    $this->actingAs($user);

    $currentSessionId = Session::getId();

    // "This device" — session_id matches the live request's own session id.
    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'this-device'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '185.14.22.42',
        'session_id' => $currentSessionId,
        'last_seen_at' => now(),
    ]);

    // The other, genuinely-live device. Deliberately no matching "sessions"
    // table row — this is exactly the shadow-index staleness scenario
    // (SESSION_DRIVER=redis populates that table via a side listener, not
    // as the source of truth) that previously hid a working Revoke button
    // for a real, live, non-current device.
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

    $html = Livewire::test(Settings::class)->assertSuccessful()->html();

    expect($html)->toContain('This device')
        ->and(substr_count($html, 'x-on:click="requestDeviceRevoke('))->toBe(1);
});

it('shows an Active badge for a live non-current device, not for the current device', function (): void {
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
        'fingerprint_hash' => hash('sha256', 'other-live'),
        'browser_name' => 'Firefox',
        'os_name' => 'Windows',
        'ip_address' => '91.108.4.10',
        'session_id' => $otherSessionId = Str::random(40),
        'last_seen_at' => now()->subMinutes(5),
    ]);
    seedLiveSessionStore($otherSessionId);

    $html = Livewire::test(Settings::class)->assertSuccessful()->html();

    expect($html)->toContain('This device')
        ->and($html)->toContain('dev-badge--active')
        ->and(substr_count($html, '>Active</span>'))->toBe(1)
        // Current row must not also show Active — "This device" is enough.
        ->and($html)->not->toMatch('/This device<\/span>\s*<span class="dev-badge dev-badge--active">/')
        // Live rows hide Last seen entirely (mutually exclusive with Active / This device).
        ->and($html)->not->toContain('Last seen');
});

it('never shows an Active badge or revoke control for a logged-out device', function (): void {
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

    $html = Livewire::test(Settings::class)->assertSuccessful()->html();

    expect(substr_count($html, 'x-on:click="requestDeviceRevoke('))->toBe(0)
        ->and($html)->not->toContain('dev-badge--active')
        ->and(substr_count($html, 'Last seen'))->toBe(1)
        ->and($html)->toContain('This device');
});

it('clears an expired session fingerprint on read and shows Last seen instead of Active', function (): void {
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

    // session_id set but never written to the session store — models Redis TTL expiry.
    $expired = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'expired-other'),
        'browser_name' => 'Firefox',
        'os_name' => 'Windows',
        'ip_address' => '91.108.4.10',
        'session_id' => Str::random(40),
        'last_seen_at' => now()->subHours(2),
    ]);

    $html = Livewire::test(Settings::class)->assertSuccessful()->html();

    expect($expired->fresh()->session_id)->toBeNull()
        ->and($html)->not->toContain('dev-badge--active')
        ->and(substr_count($html, 'x-on:click="requestDeviceRevoke('))->toBe(0)
        ->and(substr_count($html, 'Last seen'))->toBe(1)
        ->and($html)->toContain('This device');
});
