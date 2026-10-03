<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

it('applies throttle:pdf-exports to every patient PDF view and download route', function (): void {
    $names = [
        'filament.patient.report.case.view',
        'filament.patient.report.session.view',
        'filament.patient.exports.case',
        'filament.patient.exports.session',
    ];

    foreach ($names as $name) {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull("Missing route [{$name}]");
        expect($route->gatherMiddleware())->toContain('throttle:pdf-exports');
    }
});

it('returns 429 when the pdf-exports per-user budget is exhausted', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'report_generated_at' => now()->subDay(),
    ]);

    // ThrottleRequests hashes named-limiter keys: md5(limiterName + Limit::by()).
    $limiterKey = md5('pdf-exports'.(string) $patientUser->id);
    RateLimiter::clear($limiterKey);

    foreach (range(1, 10) as $_) {
        RateLimiter::hit($limiterKey, 60);
    }

    $this->actingAs($patientUser)
        ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});
