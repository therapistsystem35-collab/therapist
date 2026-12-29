<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Exports\Enums\AdminExportType;
use App\Domains\Exports\Jobs\GenerateAdminExportJob;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/Support/PdfContractCases.php';

// ─── Admin panel ─────────────────────────────────────────────────────────────

it('redirects guests from admin export routes', function (): void {
    $this->post('/admin-dashboard/exports/analytics')->assertRedirect();
    $this->post('/admin-dashboard/exports/patients')->assertRedirect();
});

it('redirects non-admin users from admin export routes', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $this->actingAs($therapist)
        ->post('/admin-dashboard/exports/analytics')
        ->assertRedirect();

    $this->actingAs($therapist)
        ->post('/admin-dashboard/exports/patients')
        ->assertRedirect();
});

it('queues admin analytics csv export for authorized admins', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->post('/admin-dashboard/exports/analytics', ['period' => '30_days']);

    $response->assertRedirect();
    Queue::assertPushed(GenerateAdminExportJob::class);
    expect(AuditLog::query()->where('action', 'admin.export_requested')->exists())->toBeTrue();
});

it('queues admin patients export with search filters in the payload', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->from('/admin-dashboard/patients')
        ->post('/admin-dashboard/exports/patients', ['search' => 'IncludedExport']);

    $response->assertRedirect('/admin-dashboard/patients');
    Queue::assertPushed(GenerateAdminExportJob::class);

    $request = AdminExportRequest::query()->sole();
    expect($request->export_type)->toBe(AdminExportType::PatientsXlsx)
        ->and($request->payload['search'] ?? null)->toBe('IncludedExport');
});

it('rejects GET requests to admin export routes', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/exports/analytics?period=monthly')
        ->assertMethodNotAllowed();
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
    $this->post('/physio-dashboard/exports/analytics/pdf')->assertRedirect();
});

it('redirects admin users from physio export routes', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/physio-dashboard/exports/analytics/pdf')
        ->assertRedirect();
});

it('queues physio analytics pdf export for the authenticated therapist', function (): void {
    Queue::fake();

    $therapist = directExportTherapistWithBasicPlan();

    $response = $this->actingAs($therapist)
        ->post('/physio-dashboard/exports/analytics/pdf', ['period' => '30_days']);

    $response->assertRedirect();
    Queue::assertPushed(GeneratePhysioExportJob::class);
});

it('forbids physio patient record export for another therapists patient', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($owner)->create();

    $intruder = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($intruder)->create();

    $patient = Patient::factory()->create(['therapist_id' => $owner->id]);
    $encryptedId = EncryptedId::encode((int) $patient->id);

    $this->actingAs($intruder)
        ->post('/physio-dashboard/exports/patient-record', [
            'patient_id' => $encryptedId,
            'sections' => ['personal_info'],
        ])
        ->assertForbidden();
});

it('patient record PDF includes only requested sections (cases-only vs full)', function (): void {
    $therapist = directExportTherapistWithBasicPlan();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    $this->actingAs($therapist);

    // An unchecked section is sent as null and left out of the PDF (print-patient-record.test.ts).
    app(ExportPatientRecordAction::class)->execute($patient, ['cases', 'notes'], 'Tester');
    $casesOnly = pdfLastRender()['props'];

    expect($casesOnly['cases'])->toBeArray()
        ->and($casesOnly['notes'])->toBeArray()
        ->and($casesOnly['medications'])->toBeNull()
        ->and($casesOnly['personal'])->toBeNull()
        ->and($casesOnly['medicalHistory'])->toBeNull();

    app(ExportPatientRecordAction::class)->execute($patient, [
        'personal_info', 'referral', 'medications', 'medical_history',
        'surgical_history', 'rehabilitation', 'cases', 'notes',
    ], 'Tester');
    $full = pdfLastRender()['props'];

    expect($full['personal'])->toBeArray()
        ->and($full['medications'])->toBeArray()
        ->and($full['medicalHistory'])->toBeArray()
        ->and($full['cases'])->toBeArray();
});

it('queues the mid-treatment patients export without applying date filters', function (): void {
    Queue::fake();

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
        ->post('/physio-dashboard/exports/unbooked-patients', [
            'period' => 'weekly',
            'date_from' => '2020-01-01',
            'date_to' => '2020-01-31',
        ]);

    $response->assertRedirect();
    Queue::assertPushed(GeneratePhysioExportJob::class);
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

it('queues a patient case report export request', function (): void {
    Queue::fake();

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
        ->get(route('patient.exports.case', EncryptedId::encode($case->id)));

    $response->assertRedirect();

    expect(AuditLog::query()
        ->where('action', 'patient.export_requested')
        ->where('user_id', $patientUser->id)
        ->exists())->toBeTrue()
        ->and(PatientExportRequest::query()
            ->where('patient_user_id', $patientUser->id)
            ->exists())->toBeTrue();
});

it('registers all admin, physio, and patient export routes on their panels', function (): void {
    $routeNames = [
        'admin.exports.analytics',
        'admin.exports.patients',
        'admin.exports.contact-submissions',
        'admin.exports.download',
        'physio.exports.analytics.pdf',
        'physio.exports.analytics.xlsx',
        'physio.exports.unbooked-patients',
        'physio.exports.patient-record',
        'physio.exports.case-report',
        'physio.exports.income-statement',
        'physio.exports.download',
        'patient.exports.case',
        'patient.exports.session',
        'patient.exports.download',
    ];

    foreach ($routeNames as $name) {
        expect(Route::has($name))->toBeTrue("Missing route: {$name}");
    }
});
