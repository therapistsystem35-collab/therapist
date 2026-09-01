<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('issues no rehab, surgical, medication, or document list queries on mount', function (): void {
    $profile = makeTherapistProfile();
    $therapist = \App\Domains\Users\Models\User::query()->findOrFail($profile->user_id);
    $patient = makePatient((int) $therapist->id);

    MedicalHistory::factory()->chronic()->count(3)->create(['user_id' => $patient->user_id]);
    MedicalHistory::factory()->allergy()->count(2)->create(['user_id' => $patient->user_id]);
    PreviousRehabilation::factory()->count(5)->create(['user_id' => $patient->user_id]);
    SurgicalHistory::factory()->count(4)->create(['user_id' => $patient->user_id]);

    $this->actingAs($therapist);

    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientMedicalHistory::class);

    $queries = collect(DB::getQueryLog())->pluck('query');

    $rehabListQueries = $queries->filter(
        fn (string $sql): bool => str_contains(strtolower($sql), 'previous_rehabilation')
            && ! str_contains(strtolower($sql), 'count(')
    )->count();

    $surgicalListQueries = $queries->filter(
        fn (string $sql): bool => str_contains(strtolower($sql), 'surgical_history')
            && ! str_contains(strtolower($sql), 'count(')
    )->count();

    expect($rehabListQueries)->toBe(0)
        ->and($surgicalListQueries)->toBe(0);

    $medicationListQueries = $queries->filter(
        fn (string $sql): bool => str_contains(strtolower($sql), 'medication_history')
            && ! str_contains(strtolower($sql), 'count(')
    )->count();

    $documentListQueries = $queries->filter(
        fn (string $sql): bool => str_contains(strtolower($sql), 'patient_document')
            && ! str_contains(strtolower($sql), 'count(')
    )->count();

    expect($medicationListQueries)->toBe(0)
        ->and($documentListQueries)->toBe(0);
});
