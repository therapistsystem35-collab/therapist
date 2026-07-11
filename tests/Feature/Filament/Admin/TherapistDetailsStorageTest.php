<?php

declare(strict_types=1);

use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('renders storage section with stats from storage service', function () {
    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_storage' => 5120,
        'storage_used_bytes' => 0,
    ]);

    FileUsage::query()->create([
        'user_id' => User::factory()->patient()->create()->id,
        'uploaded_by' => $profile->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'large.bin',
        'file_size' => 1503238554,
        'file_path' => 'patients/1/large.bin',
    ]);

    cache()->forget('therapist:'.$profile->id.':storage_used_bytes');

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSuccessful()
        ->assertSee('Storage')
        ->assertSee('Adjust quota')
        ->assertSet('storageStats.used_label', '1.4 GB / 5.0 GB')
        ->assertSet('storageStats.status', 'normal');
});

it('does not open adjust quota modal when feature is locked', function () {
    if (TherapistDetails::ADJUST_STORAGE_QUOTA_ENABLED) {
        test()->markTestSkipped('Adjust quota is enabled.');
    }

    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_storage' => 5120,
        'storage_used_bytes' => 0,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSee('Available in a later phase')
        ->call('openAdjustQuotaModal')
        ->assertSet('showAdjustQuotaModal', false)
        ->set('adjustQuotaInput', '10240')
        ->call('saveStorageQuota')
        ->assertSet('showAdjustQuotaModal', false);

    expect($profile->fresh()->max_storage)->toBe(5120);
});

it('updates storage quota via adjust quota modal', function () {
    if (! TherapistDetails::ADJUST_STORAGE_QUOTA_ENABLED) {
        test()->markTestSkipped('Adjust quota is locked until a later phase.');
    }

    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_storage' => 5120,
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
        ->assertSet('showAdjustQuotaModal', false)
        ->assertSet('storageStats.quota_mb', 10240)
        ->assertSet('storageStats.used_label', '0 B / 10.0 GB')
        ->assertSet('storageStats.remaining_label', '10.0 GB')
        ->assertSet('storageStatsVersion', 2);

    expect($profile->fresh()->max_storage)->toBe(10240);
});

it('shows validation error for invalid storage quota', function () {
    if (! TherapistDetails::ADJUST_STORAGE_QUOTA_ENABLED) {
        test()->markTestSkipped('Adjust quota is locked until a later phase.');
    }

    $admin = User::factory()->admin()->create();

    $profile = TherapistProfile::factory()->create([
        'max_storage' => 5120,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('openAdjustQuotaModal')
        ->set('adjustQuotaInput', '500')
        ->call('saveStorageQuota')
        ->assertSet('showAdjustQuotaModal', false)
        ->assertNotified();
});
