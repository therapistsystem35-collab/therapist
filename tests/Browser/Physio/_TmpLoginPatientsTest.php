<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\PhysioPatientsBrowser;

test('tmp patients list shows seeded names', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-tmp-names@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $match = makePatient((int) $therapist->id);
    $match->user->update([
        'first_name' => 'E2eMatch',
        'middle_name' => null,
        'last_name' => 'Alpha',
    ]);

    PhysioPatientsBrowser::loginAndOpenPatientsList($therapist)
        ->resize(1280, 900)
        ->assertSee('E2eMatch Alpha');
})->group('e2e-tmp');

test('tmp create patient modal flow', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-tmp-create@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $localPhone = '71'.substr((string) random_int(1000000, 9999999), 0, 6);
    $firstName = 'Spine';
    $lastName = 'Create'.random_int(100, 999);
    $fullName = "{$firstName} {$lastName}";

    PhysioPatientsBrowser::loginAndOpenPatientsList($therapist)
        ->resize(1280, 900)
        ->click('.physio-patients-page button:has-text("Add patient"), button.pcd-btn--primary:has-text("Add patient")')
        ->assertSee('Patient information')
        ->fill('#ap-phone-local', $localPhone)
        ->fill('#ap-first-name', $firstName)
        ->fill('#ap-last-name', $lastName)
        ->click('button:has-text("+ Create patient")')
        ->assertSee($fullName);
})->group('e2e-tmp');
