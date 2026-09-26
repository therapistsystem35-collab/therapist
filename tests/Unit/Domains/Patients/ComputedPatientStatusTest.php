<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRelationshipGuardRepository;
use Illuminate\Support\Facades\DB;

it('patient has active case when they have at least one open case', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeTrue();
});

it('patient is inactive when all cases are closed', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->forPatient($patient)->create(['status' => 'closed']);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeFalse();
});

it('patient is inactive when all cases are on hold', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->forPatient($patient)->create(['status' => 'on_hold']);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeFalse();
});

it('patient is inactive when they have no cases at all', function (): void {
    $patient = Patient::factory()->create();

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeFalse();
});

it('patient becomes active when a new case is opened', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->forPatient($patient)->create(['status' => 'closed']);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeFalse();

    Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeTrue();
});

it('patient becomes inactive when last open case is closed', function (): void {
    $patient = Patient::factory()->create();
    $injury = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeTrue();

    $injury->update(['status' => 'closed']);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeFalse();
});

it('patient with mixed open and closed cases is still active', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->forPatient($patient)->create(['status' => 'closed']);
    Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeTrue();
});

it('is_active column on patients table does not influence hasActiveInjury check', function (): void {
    $patient = Patient::factory()->create();
    DB::table('patients')->where('id', $patient->id)->update(['is_active' => true]);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patient->id))->toBeFalse();
});
