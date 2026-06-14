<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('renders storage section with stats from storage service', function () {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'storage_quota_mb' => 5120,
        'storage_used_bytes' => 1503238554,
    ]);

    cache()->forget('therapist:'.$profile->id.':storage_used_bytes');

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSuccessful()
        ->assertSee('Storage')
        ->assertSee('Adjust quota')
        ->assertSee('1.4 GB / 5.0 GB')
        ->assertSee('NORMAL');
});

it('updates storage quota via adjust quota modal', function () {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'storage_quota_mb' => 5120,
        'storage_used_bytes' => 0,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('openAdjustQuotaModal')
        ->assertSet('showAdjustQuotaModal', true)
        ->assertSet('adjustQuotaInput', '5120')
        ->set('adjustQuotaInput', '10240')
        ->call('saveStorageQuota')
        ->assertSet('showAdjustQuotaModal', false);

    expect($profile->fresh()->storage_quota_mb)->toBe(10240);
});

it('shows validation error for invalid storage quota', function () {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'storage_quota_mb' => 5120,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('openAdjustQuotaModal')
        ->set('adjustQuotaInput', '500')
        ->call('saveStorageQuota')
        ->assertSet('showAdjustQuotaModal', true)
        ->assertSet('adjustQuotaError', 'Storage quota must be between 1 GB (1024 MB) and 100 GB (102400 MB).');
});
