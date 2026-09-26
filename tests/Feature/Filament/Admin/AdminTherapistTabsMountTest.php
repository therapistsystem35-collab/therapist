<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistActivityTab;
use App\Filament\Admin\Livewire\AdminTherapistProfileTab;
use App\Filament\Admin\Livewire\AdminTherapistQuotaLimitsTab;
use App\Filament\Admin\Livewire\AdminTherapistSubscriptionTab;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('mounts each admin therapist details tab island and lazy-loads quota/activity', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('activeTab', 'profile')
        ->assertSet('loadedTabs.profile', true)
        ->assertSet('loadedTabs.subscription', true)
        ->assertSet('loadedTabs.quota', false)
        ->assertSet('loadedTabs.activity', false)
        ->call('loadTab', 'quota')
        ->assertSet('loadedTabs.quota', true)
        ->assertSet('activeTab', 'quota')
        ->call('loadTab', 'activity')
        ->assertSet('loadedTabs.activity', true)
        ->assertSet('activeTab', 'activity')
        ->call('loadTab', 'profile')
        ->assertSet('activeTab', 'profile')
        ->call('loadTab', 'subscription')
        ->assertSet('activeTab', 'subscription')
        ->call('loadTab', 'profile')
        ->assertSet('activeTab', 'profile');

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->assertSet('therapistId', (int) $profile->id)
        ->assertOk();

    Livewire::test(AdminTherapistSubscriptionTab::class, ['therapistId' => (int) $profile->id])
        ->assertSet('therapistId', (int) $profile->id)
        ->assertOk();

    Livewire::test(AdminTherapistQuotaLimitsTab::class, ['therapistId' => (int) $profile->id])
        ->assertSet('therapistId', (int) $profile->id)
        ->assertOk();

    Livewire::test(AdminTherapistActivityTab::class, ['therapistId' => (int) $profile->id])
        ->assertSet('therapistId', (int) $profile->id)
        ->assertOk();
});
