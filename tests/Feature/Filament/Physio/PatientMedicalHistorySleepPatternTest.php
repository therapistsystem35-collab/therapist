<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use Livewire\Livewire;

function sleepPatternPhysioUser(): User
{
    $profile = makeTherapistProfile();

    return User::query()->findOrFail($profile->user_id);
}

function sleepPatternPatient(User $therapist): Patient
{
    return makePatient((int) $therapist->id);
}

function sleepPatternLivewire(User $therapist, Patient $patient): \Livewire\Features\SupportTesting\Testable
{
    test()->actingAs($therapist);

    return Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientMedicalHistory::class);
}

it('loads sleep pattern from patient on mount', function (): void {
    $therapist = sleepPatternPhysioUser();
    $patient = sleepPatternPatient($therapist);
    $patient->forceFill(['sleep_pattern' => 'Six hours nightly, wakes at 3am'])->save();

    sleepPatternLivewire($therapist, $patient)
        ->assertSet('sleepPatternForm', 'Six hours nightly, wakes at 3am');
});

it('saves sleep pattern through the action layer', function (): void {
    $therapist = sleepPatternPhysioUser();
    $patient = sleepPatternPatient($therapist);

    sleepPatternLivewire($therapist, $patient)
        ->call('editSleepPattern')
        ->set('sleepPatternForm', 'Sleeps 7 hours with one nap on weekends')
        ->call('saveSleepPattern')
        ->assertSet('editingSleepPattern', false)
        ->assertNotified('Sleep pattern saved.');

    expect($patient->fresh()->sleep_pattern)->toBe('Sleeps 7 hours with one nap on weekends');
});

it('clears sleep pattern when saved empty', function (): void {
    $therapist = sleepPatternPhysioUser();
    $patient = sleepPatternPatient($therapist);
    $patient->forceFill(['sleep_pattern' => 'Existing pattern'])->save();

    sleepPatternLivewire($therapist, $patient)
        ->call('editSleepPattern')
        ->set('sleepPatternForm', '   ')
        ->call('saveSleepPattern')
        ->assertSet('editingSleepPattern', false)
        ->assertNotified('Sleep pattern saved.');

    expect($patient->fresh()->sleep_pattern)->toBeNull();
});

it('renders truncated notes component for chronic condition notes', function (): void {
    $therapist = sleepPatternPhysioUser();
    $patient = sleepPatternPatient($therapist);

    MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => 'Hypertension',
        'notes' => 'Well controlled with lifestyle changes.',
    ]);

    sleepPatternLivewire($therapist, $patient)
        ->assertSee('Well controlled with lifestyle changes.')
        ->assertSee('checkOverflow');
});

it('rejects sleep pattern longer than the max length', function (): void {
    $therapist = sleepPatternPhysioUser();
    $patient = sleepPatternPatient($therapist);

    sleepPatternLivewire($therapist, $patient)
        ->call('editSleepPattern')
        ->set('sleepPatternForm', str_repeat('a', PatientMedicalHistory::SLEEP_PATTERN_MAX_LENGTH + 1))
        ->call('saveSleepPattern')
        ->assertHasErrors(['sleepPatternForm' => 'max']);
});

it('renders sleep pattern tab with table footer quick-add when empty', function (): void {
    $therapist = sleepPatternPhysioUser();
    $patient = sleepPatternPatient($therapist);

    sleepPatternLivewire($therapist, $patient)
        ->assertSee('No sleep pattern recorded yet.')
        ->assertSeeHtml('mh-quick-add-footer')
        ->assertSee('+ Add sleep pattern');
});

it('opens inline edit from the sleep pattern tab', function (): void {
    $therapist = sleepPatternPhysioUser();
    $patient = sleepPatternPatient($therapist);
    $patient->forceFill(['sleep_pattern' => 'Six hours nightly'])->save();

    sleepPatternLivewire($therapist, $patient)
        ->call('editSleepPattern')
        ->assertSet('editingSleepPattern', true)
        ->assertSet('sleepPatternForm', 'Six hours nightly')
        ->assertSee('Sleep pattern')
        ->assertDontSee('+ Add sleep pattern');
});
