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
