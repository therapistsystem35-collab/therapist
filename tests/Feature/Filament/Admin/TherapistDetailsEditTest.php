<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistProfileTab;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('preloads the edit form data from the user and profile', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create([
        'first_name' => 'Carrie',
        'last_name' => 'Wisoky',
        'email' => 'carrie@example.test',
        'phone' => '+96180850438',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'license_nb' => 'LIC-2389',
        'clinic_address' => '47 Kayli Orchard',
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->assertSet('editData.first_name', 'Carrie')
        ->assertSet('editData.last_name', 'Wisoky')
        ->assertSet('editData.email', 'carrie@example.test')
        ->assertSet('phone', '+96180850438')
        ->assertSet('editData.phone', '+96180850438')
        ->assertSet('editData.license_nb', 'LIC-2389')
        ->assertSet('editData.clinic_address', '47 Kayli Orchard')
        ->assertSee('Phone number')
        ->assertSee('+961 80 850 438')
        // Server-rendered values must be present in the HTML so the inputs are populated.
        ->assertSee('value="Carrie"', false)
        ->assertSee('value="LIC-2389"', false);
});

it('routes edited attributes to the users and therapist_profiles tables', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create([
        'first_name' => 'Old',
        'last_name' => 'Name',
        'email' => 'old@example.test',
        'phone' => '+10000000000',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'license_nb' => 'OLD-LIC',
        'clinic_address' => 'Old Clinic',
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->set('editData.first_name', 'New')
        ->set('editData.middle_name', '')
        ->set('editData.last_name', 'Therapist')
        ->set('editData.email', 'new@example.test')
        ->set('editData.phone', '+19998887777')
        ->set('editData.date_of_birth', '1990-01-15')
        ->set('editData.license_nb', 'NEW-LIC')
        ->set('editData.clinic_address', 'New Clinic Address')
        ->call('updateTherapistData')
        ->assertHasNoErrors()
        // The page reloads so the info sections show the freshly saved data.
        ->assertRedirect();

    $user->refresh();
    $profile->refresh();

    // A fresh load of the page reflects the new data in the info sections.
    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('therapistName', 'New Therapist')
        ->assertSet('therapistEmail', 'new@example.test')
        ->assertSet('therapistAvatarInitials', 'NT')
        ->assertSee('New Therapist')
        ->assertSee('new@example.test');

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->assertSet('phone', '+19998887777')
        ->assertSee('+19998887777');

    // users table
    expect($user->first_name)->toBe('New')
        ->and($user->last_name)->toBe('Therapist')
        ->and($user->email)->toBe('new@example.test')
        ->and($user->phone)->toBe('+19998887777')
        ->and($user->date_of_birth?->format('Y-m-d'))->toBe('1990-01-15');

    // therapist_profiles table
    expect($profile->license_nb)->toBe('NEW-LIC')
        ->and($profile->clinic_address)->toBe('New Clinic Address');
});

it('persists changes pushed straight from the form payload', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create([
        'first_name' => 'Before',
        'last_name' => 'Edit',
        'email' => 'before@example.test',
        'phone' => '+10000000000',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'license_nb' => 'BEFORE-LIC',
    ]);

    $this->actingAs($admin);

    // Simulate the browser: editData still holds the loaded values, the new values
    // arrive only through the explicit payload (as the form sends them).
    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->call('updateTherapistData', [
            'therapist_id' => (string) $profile->id,
            'first_name' => 'After',
            'middle_name' => '',
            'last_name' => 'Saved',
            'email' => 'after@example.test',
            'phone' => '+19998887777',
            'date_of_birth' => '1992-03-04',
            'type' => 'Physical Therapist',
            'license_nb' => 'AFTER-LIC',
            'clinic_address' => 'After Clinic',
        ])
        ->assertHasNoErrors()
        ->assertRedirect();

    $user->refresh();
    $profile->refresh();

    expect($user->first_name)->toBe('After')
        ->and($user->email)->toBe('after@example.test')
        ->and($user->phone)->toBe('+19998887777')
        ->and($profile->license_nb)->toBe('AFTER-LIC')
        ->and($profile->clinic_address)->toBe('After Clinic');

    // Reloaded page shows the new data in the info sections.
    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('therapistName', 'After Saved')
        ->assertSee('After Saved');
});
