<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Filament\Admin\Pages\Therapist\Therapists;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

it('blocks login for a soft-deleted therapist using email', function () {
    $user = User::factory()->therapist()->create([
        'email' => 'deleted.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $user->delete();

    $response = $this->post('/login', [
        'email' => 'deleted.therapist@theralink.test',
        'password' => 'password',
    ]);

    $response->assertRedirect('/login');
    $this->assertGuest();
});

it('blocks login for a soft-deleted patient using phone', function () {
    $user = User::factory()->patient()->create([
        'phone' => '+96170998877',
        'email' => null,
        'password' => bcrypt('password'),
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    $user->delete();

    $response = $this->post('/login', [
        'email' => '+96170998877',
        'password' => 'password',
    ]);

    $response->assertRedirect('/login');
    $this->assertGuest();
});

it('logs out a soft-deleted user with an active session', function () {
    $user = User::factory()->admin()->create([
        'email' => 'session.admin@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->actingAs($user);
    $user->delete();

    $response = $this->get('/admin-dashboard');

    $response->assertRedirect('/login');
    $this->assertGuest();
});

it('treats soft-deleted email as reserved for new therapist validation', function () {
    $deleted = User::factory()->therapist()->create([
        'email' => 'reserved.email@theralink.test',
        'phone' => '+96170111001',
    ]);
    $deleted->delete();

    $validator = Validator::make([
        'createData' => [
            'email' => 'reserved.email@theralink.test',
            'phone' => '+96170111002',
            'password' => 'SecurePass123!',
            'first_name' => 'New',
            'middle_name' => null,
            'last_name' => 'Therapist',
            'date_of_birth' => '1990-01-01',
            'type' => TherapistType::PhysicalTherapist->value,
            'license_nb' => 'LB-1',
            'clinic_address' => 'Beirut',
            'plan_id' => '1',
            'duration_months' => '1',
            'include_discount' => '0',
            'discount_id' => '',
        ],
    ], (new Therapists)->rules());

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has('createData.email'))->toBeTrue();
});

it('treats soft-deleted phone as reserved for new therapist validation', function () {
    SubscriptionPlan::factory()->create(['id' => 1]);

    $deleted = User::factory()->therapist()->create([
        'email' => 'other.email@theralink.test',
        'phone' => '+96170222002',
    ]);
    $deleted->delete();

    $validator = Validator::make([
        'createData' => [
            'email' => 'fresh.email@theralink.test',
            'phone' => '+96170222002',
            'password' => 'SecurePass123!',
            'first_name' => 'New',
            'middle_name' => null,
            'last_name' => 'Therapist',
            'date_of_birth' => '1990-01-01',
            'type' => TherapistType::PhysicalTherapist->value,
            'license_nb' => 'LB-1',
            'clinic_address' => 'Beirut',
            'plan_id' => '1',
            'duration_months' => '1',
            'include_discount' => '0',
            'discount_id' => '',
        ],
    ], (new Therapists)->rules());

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has('createData.phone'))->toBeTrue();
});

it('reports reserved credentials through UserCredentialGuard helpers', function () {
    $user = User::factory()->create([
        'email' => 'held@theralink.test',
        'phone' => '+96170333003',
    ]);

    expect(UserCredentialGuard::emailIsReserved('held@theralink.test'))->toBeTrue()
        ->and(UserCredentialGuard::phoneIsReserved('+96170333003'))->toBeTrue();

    $user->delete();

    expect(UserCredentialGuard::emailIsReserved('held@theralink.test'))->toBeTrue()
        ->and(UserCredentialGuard::phoneIsReserved('+96170333003'))->toBeTrue()
        ->and(UserCredentialGuard::findAuthenticatableByEmail('held@theralink.test'))->toBeNull()
        ->and(UserCredentialGuard::findAuthenticatableByPhone('+96170333003'))->toBeNull();
});

it('prevents creating a patient user with a soft-deleted phone', function () {
    $deleted = User::factory()->patient()->create(['phone' => '+96170444004']);
    $deleted->delete();

    expect(fn () => app(\App\Domains\Patients\Interface\Repositories\IPatientRepository::class)->createPatientUser([
        'first_name' => 'Retry',
        'last_name' => 'Patient',
        'email' => 'retry@theralink.test',
        'phone' => '+96170444004',
        'password' => 'TempPass123!',
        'role' => 'patient',
        'is_active' => true,
    ]))->toThrow(RuntimeException::class, 'This phone number is already registered.');
});
