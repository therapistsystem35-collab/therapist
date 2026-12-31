<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
});

it('returns the therapist settings and rejects another role', function (): void {
    $user = User::factory()->therapist()->create(['first_name' => 'Nora']);
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'currency' => 'USD',
        'lbp_rate' => 89500,
    ]);

    $this->actingAs($user)
        ->getJson('/api/physio/settings?section=exercises')
        ->assertOk()
        ->assertJsonPath('data.section', 'exercises')
        ->assertJsonPath('data.profile.first_name', 'Nora')
        ->assertJsonPath('data.currency', 'USD')
        ->assertJsonPath('data.lbp_rate', '89,500')
        ->assertJsonStructure(['data' => [
            'section',
            'tabs' => ['*' => ['key', 'label', 'hint']],
            'profile' => ['first_name', 'middle_name', 'last_name', 'email', 'phone', 'gender'],
            'photo_url', 'initials', 'currency', 'lbp_rate', 'timezone', 'timezones', 'storage',
            'locations', 'devices', 'library_enabled', 'reminders_enabled', 'reminders', 'booking_enabled', 'phone_countries',
        ]]);

    $patient = User::factory()->patient()->create();
    $this->actingAs($patient)->getJson('/api/physio/settings')->assertForbidden();
    $this->actingAs($patient)->putJson('/api/physio/settings/currency', ['lbp_rate' => '1'])->assertForbidden();
    $this->actingAs($patient)->getJson('/api/physio/settings/categories')->assertForbidden();
});

it('signs a suspended physio out of the settings API', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => false]);
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $this->actingAs($user)->getJson('/api/physio/settings')->assertUnauthorized();
});

it('rejects a bad profile, time zone and password with the form field names', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $this->actingAs($user);

    $this->putJson('/api/physio/settings/profile', ['email' => $user->email])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name', 'last_name', 'gender']);

    $this->putJson('/api/physio/settings/timezone', ['timezone' => 'Mars/Olympus'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('timezone');

    $this->putJson('/api/physio/settings/timezone', ['timezone' => 'Asia/Beirut'])
        ->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Beirut')
        ->assertJsonStructure(['data' => ['timezone', 'reminders_rearmed']]);

    $this->putJson('/api/physio/settings/password', [
        'current_password' => 'not-the-password',
        'password' => 'N3w-Passw0rd!',
        'password_confirmation' => 'something else',
    ])->assertUnprocessable()->assertJsonValidationErrors(['current_password', 'password_confirmation']);

    $this->putJson('/api/physio/settings/library', ['enabled' => false])
        ->assertOk()
        ->assertJsonPath('data.library_enabled', false);
});

it('manages own categories and keeps another therapist out', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($other)->create();

    $this->actingAs($user)->getJson('/api/physio/settings/categories?type=expense')
        ->assertOk()
        ->assertJsonPath('data.type', 'expense')
        ->assertJsonStructure(['data' => ['type', 'rows' => ['*' => ['id', 'name', 'isSystem', 'transactionCount']]]]);

    $this->postJson('/api/physio/settings/categories', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'type']);

    $id = $this->postJson('/api/physio/settings/categories', ['name' => 'Rent', 'type' => 'expense'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'expense')
        ->assertJsonPath('data.rows.0.name', 'Rent')
        ->json('data.rows.0.id');

    $this->actingAs($other)->putJson('/api/physio/settings/categories/'.$id, ['name' => 'Mine'])->assertForbidden();
    $this->actingAs($other)->deleteJson('/api/physio/settings/categories/'.$id)->assertForbidden();

    $this->actingAs($user)->putJson('/api/physio/settings/categories/'.$id, ['name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    $this->putJson('/api/physio/settings/categories/'.$id, ['name' => 'Office rent'])
        ->assertOk()
        ->assertJsonPath('data.rows.0.name', 'Office rent');

    $this->deleteJson('/api/physio/settings/categories/'.$id)
        ->assertOk()
        ->assertJsonStructure(['data' => ['type', 'rows']]);
});

it('saves the profile and rejects a rate below 1 without changing the currency', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'currency' => 'USD',
        'lbp_rate' => 89500,
    ]);

    $this->actingAs($user)->putJson('/api/physio/settings/profile', [
        'first_name' => 'Nora',
        'middle_name' => '',
        'last_name' => 'Haddad',
        'email' => $user->email,
        'phone' => $user->phone,
        'gender' => 'female',
    ])->assertOk();

    expect($user->fresh()->first_name)->toBe('Nora')
        ->and($user->fresh()->gender)->toBe('female');

    $this->actingAs($user)->putJson('/api/physio/settings/currency', ['lbp_rate' => '0'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('lbp_rate');

    expect($profile->fresh()->currency)->toBe('USD')
        ->and((float) $profile->fresh()->lbp_rate)->toBe(89500.0);

    $this->actingAs($user)->putJson('/api/physio/settings/currency', ['lbp_rate' => '90,000'])
        ->assertOk()
        ->assertJsonPath('data.lbp_rate', '90,000');
    expect((float) $profile->fresh()->lbp_rate)->toBe(90000.0);
});

it('keeps a location on this therapist and hides it from another', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($other)->create();

    $this->actingAs($user)->postJson('/api/physio/settings/locations', ['name' => 'H', 'maps_url' => 'not a url'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'maps_url']);

    $created = $this->actingAs($user)->postJson('/api/physio/settings/locations', [
        'name' => 'Hamra clinic',
        'address' => 'Hamra',
        'phone' => '',
        'maps_url' => '',
        'is_default' => true,
    ])->assertCreated()
        ->assertJsonStructure(['data' => ['locations' => ['*' => [
            'id', 'name', 'address', 'phone', 'maps_url', 'latitude', 'longitude', 'is_default', 'map_url',
        ]]]])
        ->json('data.locations.0.id');

    $this->postJson('/api/physio/settings/locations/pin', ['maps_url' => ''])
        ->assertOk()
        ->assertJsonPath('data.pin', null);

    $this->deleteJson('/api/physio/settings/locations/'.$created)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('location');

    expect(EncryptedId::decode($created))->toBe(TherapistLocation::query()->where('name', 'Hamra clinic')->value('id'));

    $this->actingAs($other)->putJson('/api/physio/settings/locations/'.$created, [
        'name' => 'Taken',
        'address' => '',
        'phone' => '',
        'maps_url' => '',
        'is_default' => false,
    ])->assertNotFound();
    $this->deleteJson('/api/physio/settings/locations/'.$created)->assertNotFound();
    $this->postJson('/api/physio/settings/locations/'.$created.'/default')->assertNotFound();

    expect(TherapistLocation::query()->where('name', 'Hamra clinic')->exists())->toBeTrue();
});

it('redirects the settings page to the preview and still mounts in Livewire', function (): void {
    config(['theralink.react_preview' => true]);
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $this->actingAs($user);

    $this->get('/physio-dashboard/settings?section=security')
        ->assertOk()->assertSee('id="root"', false);
});

it('returns the WhatsApp reminder preview data with the settings', function (): void {
    $user = User::factory()->therapist()->create(['phone' => '+96170222333']);
    assignTherapistBasicAutomationPlan($user);
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create(['reminder_display_name' => 'Dr. Maya']);
    $withDetails = TherapistLocation::factory()->create([
        'therapist_profile_id' => $profile->id,
        'name' => 'Hamra clinic', 'address' => '123 Hamra Street, Beirut', 'phone' => '+96170111111', 'is_default' => true,
    ]);
    TherapistLocation::factory()->create([
        'therapist_profile_id' => $profile->id,
        'name' => 'Home visits', 'address' => null, 'phone' => null, 'is_default' => false,
    ]);

    $response = $this->actingAs($user)->getJson('/api/physio/settings?section=reminders')->assertOk();

    $response->assertJsonStructure(['data' => ['reminders' => ['preview' => [
        'sample_date', 'sample_time', 'sample_date_ar', 'sample_time_ar', 'therapist_name',
        'locations' => ['*' => ['id', 'name', 'location_line', 'phone_line']],
    ]]]])
        ->assertJsonPath('data.reminders.preview.sample_time', '2:30 PM')
        ->assertJsonPath('data.reminders.preview.therapist_name', 'Dr. Maya')
        ->assertJsonPath('data.reminders.preview.locations.0.location_line', '123 Hamra Street, Beirut')
        ->assertJsonPath('data.reminders.preview.locations.0.phone_line', '+961 70 111 111')
        ->assertJsonPath('data.reminders.preview.locations.1.location_line', 'Not set')
        ->assertJsonPath('data.reminders.preview.locations.1.phone_line', '+961 70 222 333');
    expect(EncryptedId::decode((string) $response->json('data.reminders.preview.locations.0.id')))->toBe((int) $withDetails->id);
});

it('saves the reminder timing and name on a plan with automation, and validates the fixed time', function (): void {
    $user = User::factory()->therapist()->create();
    assignTherapistBasicAutomationPlan($user);
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $this->actingAs($user)->putJson('/api/physio/settings/reminders', ['reminder_mode' => 'weekly'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reminder_mode']);

    $this->putJson('/api/physio/settings/reminders', ['reminder_mode' => 'fixed_time'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reminder_time']);

    $this->putJson('/api/physio/settings/reminders', ['reminder_mode' => 'fixed_time', 'reminder_time' => '25:00'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reminder_time']);

    $this->putJson('/api/physio/settings/reminders', [
        'reminder_mode' => 'fixed_time',
        'reminder_time' => '18:30',
        'reminder_display_name' => 'Dr. Maya',
    ])->assertOk()->assertExactJson(['data' => ['saved' => true]]);

    $profile->refresh();
    expect($profile->reminder_mode)->toBe(ReminderMode::FixedTime)
        ->and(substr((string) $profile->reminder_time, 0, 5))->toBe('18:30')
        ->and($profile->reminder_display_name)->toBe('Dr. Maya');

    $this->putJson('/api/physio/settings/reminders', ['reminder_mode' => 'relative', 'reminder_time' => '09:00'])
        ->assertOk();

    expect($profile->refresh()->reminder_mode)->toBe(ReminderMode::Relative)
        ->and($profile->reminder_time)->toBeNull();
});

it('refuses reminder settings on a plan without automation', function (): void {
    $user = User::factory()->therapist()->create();
    assignTherapistStarterPlan($user);
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create(['reminder_display_name' => 'Before']);

    $this->actingAs($user)
        ->putJson('/api/physio/settings/reminders', ['reminder_mode' => 'relative', 'reminder_display_name' => 'After'])
        ->assertForbidden();

    expect($profile->refresh()->reminder_display_name)->toBe('Before');
});
