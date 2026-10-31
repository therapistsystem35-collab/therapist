<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsCategoriesTab;
use App\Filament\Physio\Livewire\PhysioSettingsLocationsTab;
use App\Filament\Physio\Livewire\PhysioSettingsProfileTab;
use App\Filament\Physio\Livewire\PhysioSettingsRemindersTab;
use App\Filament\Physio\Livewire\PhysioSettingsSecurityTab;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function physioSettingsIslandsTherapist(): User
{
    $user = User::factory()->therapist()->create([
        'password' => Hash::make('old-password'),
        'gender' => 'male',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

it('mounts each physio settings tab island for a therapist', function (): void {
    $therapist = physioSettingsIslandsTherapist();
    assignTherapistPlanFeatures($therapist, SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($therapist);

    Livewire::test(PhysioSettingsProfileTab::class)
        ->assertOk()
        ->assertSet('formProfile.first_name', $therapist->first_name);

    Livewire::test(PhysioSettingsLocationsTab::class)
        ->assertOk();

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertOk()
        ->assertSet('formReminderMode', 'relative');

    Livewire::test(PhysioSettingsSecurityTab::class)
        ->assertOk();

    Livewire::test(PhysioSettingsCategoriesTab::class)
        ->assertOk();
});

it('renders reminders tab with a root tag when automation is disabled', function (): void {
    $therapist = physioSettingsIslandsTherapist();
    assignTherapistPlanFeatures($therapist, SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($therapist);

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertOk()
        ->assertSeeHtml('physio-settings-reminders-island');
});

it('opens a new location with empty text fields and maps saved values for editing', function (): void {
    $therapist = physioSettingsIslandsTherapist();
    assignTherapistPlanFeatures($therapist, SubscriptionPlanFeatureCatalog::basicFeatures());
    $location = $therapist->therapistProfile->locations()->create([
        'name' => 'Saved Clinic',
        'address' => 'Saved address',
        'phone' => '+96170123456',
        'maps_url' => 'https://maps.example/saved',
        'is_default' => true,
    ]);
    $this->actingAs($therapist);

    $component = Livewire::test(PhysioSettingsLocationsTab::class);
    $html = $component->html();

    expect($component->get('formLocation.name'))->toBe('')
        ->and($component->get('formLocation.address'))->toBe('')
        ->and($component->get('formLocation.phone'))->toBe('')
        ->and($component->get('formLocation.maps_url'))->toBe('')
        ->and($html)->toContain('this.locationDraft = this.defaultLocationDraft();')
        ->and($html)->toContain('placeholder="+961 70 123 456"')
        ->and($html)->toContain('placeholder="123 Hamra Street, Beirut"')
        ->and($html)->toContain('name: row.name || \'\'')
        ->and($html)->toContain('address: row.address || \'\'')
        ->and($html)->toContain('phone: row.phone || \'\'')
        ->and($html)->toContain('maps_url: row.maps_url || \'\'')
        ->and($html)->toContain('Saved Clinic')
        ->and($html)->toContain('Saved address')
        ->and($html)->toContain('+96170123456')
        ->and($html)->toContain('https://maps.example/saved');
});
