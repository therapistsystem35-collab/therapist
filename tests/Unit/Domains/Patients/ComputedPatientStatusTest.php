<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;

it('patient is active when they have at least one open case', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->create(['user_id' => $patient->user_id, 'status' => 'active']);

    expect($patient->fresh()->is_active)->toBeTrue();
});

it('patient is inactive when all cases are closed', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->create(['user_id' => $patient->user_id, 'status' => 'closed']);

    expect($patient->fresh()->is_active)->toBeFalse();
});

it('patient is inactive when all cases are on hold', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->create(['user_id' => $patient->user_id, 'status' => 'on_hold']);

    expect($patient->fresh()->is_active)->toBeFalse();
});

it('patient is inactive when they have no cases at all', function (): void {
    $patient = Patient::factory()->create();

    expect($patient->fresh()->is_active)->toBeFalse();
});

it('patient becomes active when a new case is opened', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->create(['user_id' => $patient->user_id, 'status' => 'closed']);

    expect($patient->fresh()->is_active)->toBeFalse();

    Injury::factory()->create(['user_id' => $patient->user_id, 'status' => 'active']);

    expect($patient->fresh()->is_active)->toBeTrue();
});

it('patient becomes inactive when last open case is closed', function (): void {
    $patient = Patient::factory()->create();
    $injury = Injury::factory()->create(['user_id' => $patient->user_id, 'status' => 'active']);

    expect($patient->fresh()->is_active)->toBeTrue();

    $injury->update(['status' => 'closed']);

    expect($patient->fresh()->is_active)->toBeFalse();
});

it('patient with mixed open and closed cases is still active', function (): void {
    $patient = Patient::factory()->create();
    Injury::factory()->create(['user_id' => $patient->user_id, 'status' => 'closed']);
    Injury::factory()->create(['user_id' => $patient->user_id, 'status' => 'active']);

    expect($patient->fresh()->is_active)->toBeTrue();
});

it('is_active column on patients table is not used by computed accessor', function (): void {
    $patient = Patient::factory()->create();
    DB::table('patients')->where('id', $patient->id)->update(['is_active' => true]);

    expect($patient->fresh()->is_active)->toBeFalse();
});
