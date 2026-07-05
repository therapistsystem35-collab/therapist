<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('deactivates therapist and updates isActive state', function () {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create();
    $profile->user->update(['is_active' => true]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('isActive', true)
        ->call('setTherapistActive', $profile->id, false)
        ->assertSet('isActive', false)
        ->assertSet('accountStatus', 'Suspended');

    expect($profile->user->fresh()->is_active)->toBeFalse();
});

it('reactivates therapist and updates isActive state', function () {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create();
    $profile->user->update(['is_active' => false]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('isActive', false)
        ->call('setTherapistActive', $profile->id, true)
        ->assertSet('isActive', true)
        ->assertSet('accountStatus', 'Active');

    expect($profile->user->fresh()->is_active)->toBeTrue();
});

it('toggles therapist active state via toggleTherapistActive', function () {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create();
    $profile->user->update(['is_active' => true]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('isActive', true)
        ->call('toggleTherapistActive')
        ->assertSet('isActive', false)
        ->call('toggleTherapistActive')
        ->assertSet('isActive', true);

    expect($profile->user->fresh()->is_active)->toBeTrue();
});
