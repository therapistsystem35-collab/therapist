<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Billing;
use Livewire\Livewire;

it('formats unlimited patient and storage limits when max is -1', function (): void {
    $patients = TherapistUsageFormatter::formatPatientsMetric(12, -1);
    $storage = TherapistUsageFormatter::formatStorageMetric(1024 * 1024, -1);

    expect($patients['is_unlimited'])->toBeTrue()
        ->and($patients['summary_label'])->toBe('12 / Unlimited')
        ->and($patients['percent'])->toBeNull()
        ->and($storage['is_unlimited'])->toBeTrue()
        ->and($storage['summary_label'])->toBe('1.0 MB / Unlimited')
        ->and($storage['percent'])->toBeNull();
});

it('calculates patient and storage usage percentages from profile limits', function (): void {
    $patients = TherapistUsageFormatter::formatPatientsMetric(25, 100);
    $storage = TherapistUsageFormatter::formatStorageMetric(512 * 1024 * 1024, 1024);

    expect($patients['percent'])->toBe(25.0)
        ->and($patients['summary_label'])->toBe('25 / 100')
        ->and($storage['percent'])->toBe(50.0)
        ->and($storage['summary_label'])->toBe('512.0 MB / 1.0 GB');
});

it('renders account usage on the billing and usage page', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'max_patients' => 100,
        'max_storage' => 1024,
    ]);

    Patient::factory()->count(3)->create([
        'therapist_id' => $user->id,
    ]);

    FileUsage::query()->create([
        'user_id' => $user->id,
        'uploaded_by' => $user->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'scan.pdf',
        'file_size' => 256 * 1024 * 1024,
        'file_path' => 'patients/1/scan.pdf',
    ]);

    $this->actingAs($user);

    Livewire::test(Billing::class)
        ->assertSuccessful()
        ->assertSee('Billing & Usage')
        ->assertSee('Account usage')
        ->assertSee('Patients')
        ->assertSee('Storage')
        ->assertSee('3 / 100')
        ->assertSee('256.0 MB / 1.0 GB')
        ->assertSee('3% of your patient limit')
        ->assertSee('25% of your storage limit');
});

it('shows unlimited labels when therapist profile limits are -1', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'max_patients' => -1,
        'max_storage' => -1,
    ]);

    $this->actingAs($user);

    Livewire::test(Billing::class)
        ->assertSuccessful()
        ->assertSee('0 / Unlimited')
        ->assertSee('No patient limit on your account.')
        ->assertSee('No storage limit on your account.');
});
