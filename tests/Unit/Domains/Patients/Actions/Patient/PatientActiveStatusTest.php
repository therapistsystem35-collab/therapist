<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\Patient\DeactivatePatientAction;
use App\Domains\Patients\Actions\Patient\ReactivatePatientAction;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('patients table has is_active column', function (): void {
    expect(Schema::getColumnListing('patients'))->toContain('is_active');
});

it('is_active defaults to true for new patients', function (): void {
    $patient = Patient::factory()->create();
    expect($patient->fresh()->is_active)->toBeTrue();
});

it('isEffectivelyActive is true when patient has an active case', function (): void {
    $patient = Patient::factory()->create(['is_active' => true]);

    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'status' => 'active',
    ]);

    expect($patient->fresh()->isEffectivelyActive)->toBeTrue();
});

it('isEffectivelyActive is false when patient has no active cases', function (): void {
    $patient = Patient::factory()->create(['is_active' => true]);

    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'status' => 'closed',
    ]);

    expect($patient->fresh()->isEffectivelyActive)->toBeFalse();
});

it('isEffectivelyActive is false when patient has no cases at all', function (): void {
    $patient = Patient::factory()->create(['is_active' => true]);

    expect($patient->fresh()->isEffectivelyActive)->toBeFalse();
});

it('isEffectivelyActive is false when is_active is false even with an open case', function (): void {
    $patient = Patient::factory()->create(['is_active' => false]);

    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'status' => 'active',
    ]);

    expect($patient->fresh()->isEffectivelyActive)->toBeFalse();
});

it('deactivates a patient', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->id,
        'is_active' => true,
    ]);

    app(DeactivatePatientAction::class)->execute($patient->id, $therapist->id);

    expect($patient->fresh()->is_active)->toBeFalse();
});

it('reactivates a patient', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patient = Patient::factory()->inactive()->create([
        'therapist_id' => $therapist->id,
    ]);

    app(ReactivatePatientAction::class)->execute($patient->id, $therapist->id);

    expect($patient->fresh()->is_active)->toBeTrue();
});

it('deactivate action aborts 403 if patient belongs to another therapist', function (): void {
    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create(['therapist_id' => $therapistA->id]);

    expect(fn () => app(DeactivatePatientAction::class)->execute($patient->id, $therapistB->id))
        ->toThrow(HttpException::class);

    expect($patient->fresh()->is_active)->toBeTrue();
});

it('reactivate action aborts 403 if patient belongs to another therapist', function (): void {
    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();
    $patient = Patient::factory()->inactive()->create(['therapist_id' => $therapistA->id]);

    expect(fn () => app(ReactivatePatientAction::class)->execute($patient->id, $therapistB->id))
        ->toThrow(HttpException::class);

    expect($patient->fresh()->is_active)->toBeFalse();
});

it('countActiveForTherapist returns only active patients for that therapist', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $otherTherapist = TherapistProfile::factory()->create();

    Patient::factory()->count(3)->create([
        'therapist_id' => $therapist->id,
        'is_active' => true,
    ]);
    Patient::factory()->count(2)->create([
        'therapist_id' => $therapist->id,
        'is_active' => false,
    ]);
    Patient::factory()->count(4)->create([
        'therapist_id' => $otherTherapist->id,
        'is_active' => true,
    ]);

    $count = app(IPatientRepository::class)->countActiveForTherapist($therapist->id);

    expect($count)->toBe(3);
});

it('is_active is NOT encrypted in the database', function (): void {
    $patient = Patient::factory()->create(['is_active' => true]);

    $raw = \Illuminate\Support\Facades\DB::table('patients')
        ->where('id', $patient->id)
        ->value('is_active');

    // PostgreSQL boolean comes back as bool/true (or "t"/1 depending on driver);
    // the only thing this test guarantees is that it is NOT an encrypted payload.
    expect((bool) $raw)->toBeTrue();
    expect(is_string($raw) ? $raw : '')->not->toStartWith('eyJ');
});
