<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Settings;
use Livewire\Livewire;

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
        ->assertJsonPath('data.lbp_rate', '89,500');

    $patient = User::factory()->patient()->create();
    $this->actingAs($patient)->getJson('/api/physio/settings')->assertForbidden();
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

    $this->actingAs($user)->putJson('/api/physio/settings/currency', ['lbp_rate' => '90,000'])->assertOk();
    expect((float) $profile->fresh()->lbp_rate)->toBe(90000.0);
});

it('keeps a location on this therapist and hides it from another', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($other)->create();

    $created = $this->actingAs($user)->postJson('/api/physio/settings/locations', [
        'name' => 'Hamra clinic',
        'address' => 'Hamra',
        'phone' => '',
        'maps_url' => '',
        'is_default' => true,
    ])->assertCreated()->json('data.locations.0.id');

    expect(EncryptedId::decode($created))->toBe(TherapistLocation::query()->where('name', 'Hamra clinic')->value('id'));

    $this->actingAs($other)->putJson('/api/physio/settings/locations/'.$created, [
        'name' => 'Taken',
        'address' => '',
        'phone' => '',
        'maps_url' => '',
        'is_default' => false,
    ])->assertNotFound();

    expect(TherapistLocation::query()->where('name', 'Hamra clinic')->exists())->toBeTrue();
});

it('redirects the settings page to the preview and still mounts in Livewire', function (): void {
    config(['theralink.react_preview' => true]);
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $this->actingAs($user);

    $this->get('/physio-dashboard/settings?section=security')
        ->assertRedirect('/next/physio-dashboard/settings?section=security');

    Livewire::test(Settings::class)->assertSuccessful();
});
