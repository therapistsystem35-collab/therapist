<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Events\CaseClosedWithReport;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\PatientPortal\Jobs\SendPatientCaseReportEmailJob;
use App\Domains\PatientPortal\Mail\PatientCaseReportMail;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

/**
 * @return array{therapist: TherapistProfile, patient_user: User, patient: Patient, injury: Injury}
 */
function caseReportEmailFixture(
    PatientReportsAccessStatus $accessStatus,
    ?string $email,
): array {
    $therapist = TherapistProfile::factory()->physicalTherapist()->create();
    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Email',
        'middle_name' => null,
        'last_name' => 'Patient',
        'phone' => '+96170123456',
        'email' => $email,
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
        'reports_access_status' => $accessStatus->value,
    ]);
    $injury = Injury::factory()->forPatient($patient)->create([
        'title' => 'Case report email verification',
        'diagnose' => 'Scoped test diagnosis',
        'injury_date' => now()->subWeek()->toDateString(),
        'status' => 'active',
        'report_generated_at' => null,
    ]);

    return [
        'therapist' => $therapist,
        'patient_user' => $patientUser,
        'patient' => $patient,
        'injury' => $injury,
    ];
}

function updateCaseReportEmailStatus(Injury $injury, string $status, ?string $endDate): Injury
{
    return app(InjuryService::class)->updateCase($injury, new UpdateCaseData(
        title: $injury->title,
        diagnose: $injury->diagnose,
        injuryType: $injury->injury_type,
        bodyArea: $injury->body_area,
        severity: $injury->severity,
        cause: $injury->cause,
        injuryDate: $injury->injury_date?->format('Y-m-d'),
        notes: $injury->notes,
        status: $status,
        endDate: $endDate,
        dischargeSummary: $injury->discharge_summary,
    ));
}

it('emails the approved patient the rendered case report PDF after first close', function (): void {
    Mail::fake();
    $fixture = caseReportEmailFixture(PatientReportsAccessStatus::Approved, 'patient@example.test');

    expect(new SendPatientCaseReportEmailJob(1, 'test-token'))
        ->toBeInstanceOf(ShouldQueue::class);

    updateCaseReportEmailStatus($fixture['injury'], 'closed', now()->toDateString());

    Mail::assertSent(PatientCaseReportMail::class, function (PatientCaseReportMail $mail): bool {
        $mail->assertHasTo('patient@example.test');

        expect($mail->patientName)->toBe('Email Patient')
            ->and($mail->filename)->toMatch('/^case-report-\d+-\d{4}-\d{2}-\d{2}\.pdf$/')
            ->and($mail->pdfData)->toStartWith('%PDF-')
            ->and(strlen($mail->pdfData))->toBeGreaterThan(1000);

        $mail->assertHasAttachment(
            Attachment::fromData(fn (): string => $mail->pdfData, $mail->filename)
                ->withMime('application/pdf'),
        );

        return true;
    });

    $sent = $fixture['injury']->fresh();

    expect($sent->report_generated_at)->not->toBeNull()
        ->and($sent->report_emailed_at)->not->toBeNull()
        ->and($sent->report_email_delivery_token)->toBeNull()
        ->and(AuditLog::query()
            ->where('action', 'patient.case_report_emailed')
            ->where('entity_id', $sent->id)
            ->exists())->toBeTrue();
});

it('skips a missing recipient email without failing and audits the reason', function (): void {
    Mail::fake();
    $fixture = caseReportEmailFixture(PatientReportsAccessStatus::Approved, null);

    updateCaseReportEmailStatus($fixture['injury'], 'closed', now()->toDateString());

    Mail::assertNothingSent();

    $skipped = $fixture['injury']->fresh();
    $audit = AuditLog::query()
        ->where('action', 'patient.case_report_email_skipped')
        ->where('entity_id', $skipped->id)
        ->latest('id')
        ->first();

    expect($skipped->report_emailed_at)->toBeNull()
        ->and($skipped->report_email_delivery_token)->toBeNull()
        ->and($audit?->new_values['reason'] ?? null)->toBe('no_email');
});

it('preserves the report marker and does not resend after reopen and reclose', function (): void {
    Mail::fake();
    $fixture = caseReportEmailFixture(PatientReportsAccessStatus::Approved, 'patient@example.test');

    updateCaseReportEmailStatus($fixture['injury'], 'closed', now()->toDateString());

    $firstClose = $fixture['injury']->fresh();
    $generatedAt = $firstClose->report_generated_at?->toISOString();
    $emailedAt = $firstClose->report_emailed_at?->toISOString();

    $reopened = updateCaseReportEmailStatus($firstClose, 'active', null);
    $reclosed = updateCaseReportEmailStatus($reopened, 'closed', now()->toDateString())->fresh();

    Mail::assertSentCount(1);
    expect($reclosed->report_generated_at?->toISOString())->toBe($generatedAt)
        ->and($reclosed->report_emailed_at?->toISOString())->toBe($emailedAt)
        ->and($reclosed->report_email_delivery_token)->toBeNull();
});

it('defers an unapproved close and sends automatically after approval', function (): void {
    Mail::fake();
    $fixture = caseReportEmailFixture(PatientReportsAccessStatus::Pending, 'patient@example.test');

    updateCaseReportEmailStatus($fixture['injury'], 'closed', now()->toDateString());

    Mail::assertNothingSent();
    expect($fixture['injury']->fresh()->report_email_delivery_token)->toBeNull()
        ->and(AuditLog::query()
            ->where('action', 'patient.case_report_email_skipped')
            ->where('entity_id', $fixture['injury']->id)
            ->where('new_values->reason', 'not_approved')
            ->exists())->toBeTrue();

    app(PatientPortalService::class)->approveReportsAccess(
        (int) $fixture['patient']->id,
        (int) $fixture['patient_user']->id,
    );

    Mail::assertSentCount(1);
    expect($fixture['injury']->fresh()->report_emailed_at)->not->toBeNull();
});

it('dispatches CaseClosedWithReport on first close with a report', function (): void {
    Event::fake([CaseClosedWithReport::class]);

    $fixture = caseReportEmailFixture(PatientReportsAccessStatus::Approved, 'patient@example.test');

    updateCaseReportEmailStatus($fixture['injury'], 'closed', now()->toDateString());

    Event::assertDispatched(CaseClosedWithReport::class, function (CaseClosedWithReport $event) use ($fixture): bool {
        return $event->injuryId === (int) $fixture['injury']->id
            && $event->trigger === 'first_close';
    });
});
