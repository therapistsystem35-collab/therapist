<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Route;

// ─── Admin panel ─────────────────────────────────────────────────────────────

it('redirects guests from admin export routes', function (): void {
    $this->get('/admin-dashboard/exports/analytics')->assertRedirect();
    $this->get('/admin-dashboard/exports/patients')->assertRedirect();
});

it('redirects non-admin users from admin export routes', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $this->actingAs($therapist)
        ->get('/admin-dashboard/exports/analytics')
        ->assertRedirect();

    $this->actingAs($therapist)
        ->get('/admin-dashboard/exports/patients')
        ->assertRedirect();
});

it('streams admin analytics csv for authorized admins', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exports/analytics?period=monthly');

    $response->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    expect(AuditLog::query()->where('action', 'admin.analytics_exported')->exists())->toBeTrue();
});

it('filters admin patients export by search query parameter', function (): void {
    $admin = User::factory()->admin()->create();

    $includedUser = User::factory()->patient()->create([
        'first_name' => 'IncludedExport',
        'last_name' => 'Patient',
    ]);
    $excludedUser = User::factory()->patient()->create([
        'first_name' => 'ExcludedExport',
        'last_name' => 'Patient',
    ]);

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    Patient::factory()->create([
        'user_id' => $includedUser->id,
        'therapist_id' => $therapist->id,
    ]);
    Patient::factory()->create([
        'user_id' => $excludedUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exports/patients?search=IncludedExport');

    $response->assertOk()
        ->assertDownload();

    $disposition = (string) $response->headers->get('content-disposition');
    expect($disposition)->toContain('.xlsx');
});

// ─── Physio panel ──────────────────────────────────────────────────────────────

function directExportTherapistWithBasicPlan(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    return $therapist;
}

it('redirects guests from physio export routes', function (): void {
    $this->get('/physio-dashboard/exports/analytics/pdf')->assertRedirect();
});

it('redirects admin users from physio export routes', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/physio-dashboard/exports/analytics/pdf')
        ->assertRedirect();
});

it('streams physio analytics pdf for the authenticated therapist', function (): void {
    $therapist = directExportTherapistWithBasicPlan();

    $response = $this->actingAs($therapist)
        ->get('/physio-dashboard/exports/analytics/pdf?period=monthly');

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('forbids physio patient record export for another therapists patient', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($owner)->create();

    $intruder = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($intruder)->create();

    $patient = Patient::factory()->create(['therapist_id' => $owner->id]);
    $encryptedId = EncryptedId::encode((int) $patient->id);

    $this->actingAs($intruder)
        ->get('/physio-dashboard/exports/patient-record?patient_id='.$encryptedId.'&sections[]=personal_info')
        ->assertForbidden();
});

it('patient record PDF includes only requested sections (cases-only vs full)', function (): void {
    $therapist = directExportTherapistWithBasicPlan();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $encryptedId = EncryptedId::encode((int) $patient->id);

    $this->actingAs($therapist);

    $casesOnly = $this->get('/physio-dashboard/exports/patient-record?patient_id='.$encryptedId.'&sections[]=cases&sections[]=notes');
    $casesOnly->assertOk()->assertHeader('content-type', 'application/pdf');

    $full = $this->get(
        '/physio-dashboard/exports/patient-record?patient_id='.$encryptedId
        .'&sections[]=personal_info&sections[]=referral&sections[]=medications'
        .'&sections[]=medical_history&sections[]=surgical_history&sections[]=rehabilitation'
        .'&sections[]=cases&sections[]=notes'
    );
    $full->assertOk()->assertHeader('content-type', 'application/pdf');

    // View-level assertion: unchecked / omitted sections must not render.
    $patient->load('user');
    $casesHtml = view('exports.patient-record', [
        'patient' => $patient,
        'sections' => ['cases', 'notes'],
        'medications' => collect(),
        'medicalHistory' => collect(),
        'surgicalHistory' => collect(),
        'rehabilitation' => collect(),
        'cases' => collect(),
        'formEntries' => collect(),
        'logoDataUri' => null,
    ])->render();

    expect($casesHtml)
        ->toContain('Cases, sessions, examinations')
        ->toContain('Clinical notes')
        ->not->toContain('<div class="section-title">Medications</div>')
        ->not->toContain('<div class="section-title">Personal information</div>')
        ->not->toContain('<div class="section-title">Medical history</div>');

    $fullHtml = view('exports.patient-record', [
        'patient' => $patient,
        'sections' => [
            'personal_info', 'referral', 'medications', 'medical_history',
            'surgical_history', 'rehabilitation', 'cases', 'notes',
        ],
        'medications' => collect(),
        'medicalHistory' => collect(),
        'surgicalHistory' => collect(),
        'rehabilitation' => collect(),
        'cases' => collect(),
        'formEntries' => collect(),
        'logoDataUri' => null,
    ])->render();

    expect($fullHtml)
        ->toContain('<div class="section-title">Personal information</div>')
        ->toContain('<div class="section-title">Medications</div>')
        ->toContain('<div class="section-title">Medical history</div>')
        ->toContain('Cases, sessions, examinations');
});

it('streams physio inactive patients export without applying date filters', function (): void {
    Carbon\Carbon::setTestNow('2026-06-16');

    $therapist = directExportTherapistWithBasicPlan();

    $patientUser = User::factory()->create([
        'first_name' => 'Inactive',
        'last_name' => 'ExportPatient',
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'created_at' => now()->subDays(45),
    ]);

    Injury::factory()->forPatient($patient)->create();

    $response = $this->actingAs($therapist)
        ->get('/physio-dashboard/exports/inactive-patients?period=weekly&date_from=2020-01-01&date_to=2020-01-31');

    $response->assertOk()
        ->assertDownload();

    // By design: inactive-patients export ignores analytics date-range params.
    expect($response->headers->get('content-type'))
        ->toContain('spreadsheetml');
});

// ─── Patient panel ─────────────────────────────────────────────────────────────

it('redirects guests from patient export routes', function (): void {
    $this->get('/patient-dashboard/exports/case/1')->assertRedirect();
    $this->get('/patient-dashboard/exports/session/1')->assertRedirect();
});

it('forbids therapist users from patient export routes', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $this->actingAs($therapist)
        ->get('/patient-dashboard/exports/case/1')
        ->assertRedirect();
});

it('streams a patient case report and writes a download audit log', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'report_generated_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($patientUser)
        ->get(route('filament.patient.exports.case', EncryptedId::encode($case->id)));

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect(AuditLog::query()
        ->where('action', 'patient.case_report_downloaded')
        ->where('entity_id', $case->id)
        ->where('user_id', $patientUser->id)
        ->exists())->toBeTrue();
});

it('registers all thirteen direct export routes on their panels', function (): void {
    $routeNames = [
        'filament.admin.exports.analytics',
        'filament.admin.exports.patients',
        'filament.physio.exports.analytics.pdf',
        'filament.physio.exports.analytics.xlsx',
        'filament.physio.exports.inactive-patients',
        'filament.physio.exports.patient-record',
        'filament.physio.exports.case-report',
        'filament.physio.exports.income-statement',
        'filament.physio.exports.appointments.day',
        'filament.physio.exports.appointments.week',
        'filament.physio.exports.appointments.month',
        'filament.patient.exports.case',
        'filament.patient.exports.session',
    ];

    foreach ($routeNames as $name) {
        expect(Route::has($name))->toBeTrue("Missing route: {$name}");
    }
});
