<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('users table has blood_type column', function () {
    expect(Schema::getColumnListing('users'))->toContain('blood_type');
});

it('patients table does not have blood_type column', function () {
    expect(Schema::getColumnListing('patients'))->not->toContain('blood_type');
});

it('medical_history table does not have blood_type column', function () {
    expect(Schema::getColumnListing('medical_history'))->not->toContain('blood_type');
});

it('stores blood_type as plain text on users', function () {
    $user = User::factory()->patient()->create(['blood_type' => 'A+']);

    $raw = DB::table('users')->where('id', $user->id)->value('blood_type');
    expect($raw)->toBe('A+')
        ->and($user->fresh()->blood_type)->toBe('A+');
});

it('blood_type is nullable on users', function () {
    $user = User::factory()->patient()->create(['blood_type' => null]);
    expect($user->fresh()->blood_type)->toBeNull();
});

it('accepts valid blood type values', function (string $bt) {
    $user = User::factory()->patient()->create(['blood_type' => $bt]);
    expect($user->fresh()->blood_type)->toBe($bt);
})->with(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown']);
