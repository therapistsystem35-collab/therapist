<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('patients table has blood_type column', function () {
    expect(Schema::getColumnListing('patients'))->toContain('blood_type');
});

it('medical_history table does not have blood_type column', function () {
    expect(Schema::getColumnListing('medical_history'))->not->toContain('blood_type');
});

it('stores blood_type as plain text in the database', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create(['blood_type' => 'A+']);

    $raw = DB::table('patients')->where('id', $patient->id)->value('blood_type');
    expect($raw)->toBe('A+');
});

it('blood_type is nullable on patients', function () {
    $patient = Patient::factory()->create(['blood_type' => null]);
    expect($patient->fresh()->blood_type)->toBeNull();
});

it('accepts valid blood type values', function (string $bt) {
    $patient = Patient::factory()->create(['blood_type' => $bt]);
    expect($patient->fresh()->blood_type)->toBe($bt);
})->with(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown']);
