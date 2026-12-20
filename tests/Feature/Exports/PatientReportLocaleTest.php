<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use App\Core\Support\EncryptedId;
use App\Domains\Exports\Actions\RequestPatientExportAction;
use App\Domains\Exports\DTO\RequestPatientExportData;
use App\Domains\Exports\Enums\PatientExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GeneratePatientExportJob;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Queue;

/** @return array{user: User, case: Injury, session: WorkoutSession} */
function localeReportSeed(): array
{
    $therapist = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $user = User::factory()->patient()->create(['is_active' => true, 'date_of_birth' => '1990-03-04']);
    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);
    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'report_generated_at' => '2026-10-15',
        'injury_date' => '2026-07-01',
    ]);
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'session_date' => '2026-07-20']);

    return compact('user', 'case', 'session');
}

function lastPdfCall(string $template): array
{
    $renderer = app(IRenderer::class);
    expect($renderer)->toBeInstanceOf(FakeRenderer::class);
    $calls = array_values(array_filter($renderer->rendered(), static fn (array $call): bool => $call['kind'] === 'pdf' && $call['template'] === $template));
    expect($calls)->not->toBeEmpty();

    return end($calls);
}

it('renders the inline session report in the tl_locale locale with raw dates', function (string $cookie, string $locale): void {
    ['user' => $user, 'session' => $session] = localeReportSeed();

    $request = $this->actingAs($user);
    if ($cookie !== '') {
        $request = $request->withCookie('tl_locale', $cookie);
    }
    $request->get(route('patient.report.session.view', EncryptedId::encode($session->id)))->assertOk();

    $call = lastPdfCall('patient-session-report');
    expect($call['locale'])->toBe($locale)
        ->and($call['props']['date'])->toBe('2026-07-20')
        ->and($call['props']['dateOfBirth'])->toBe('1990-03-04');
})->with([['ar', 'ar'], ['', 'en']]);

it('renders the inline case report in the tl_locale locale with raw dates and the status code', function (string $cookie, string $locale): void {
    ['user' => $user, 'case' => $case] = localeReportSeed();

    $request = $this->actingAs($user);
    if ($cookie !== '') {
        $request = $request->withCookie('tl_locale', $cookie);
    }
    $request->get(route('patient.report.case.view', EncryptedId::encode($case->id)))->assertOk();

    $call = lastPdfCall('patient-case-report');
    expect($call['locale'])->toBe($locale)
        ->and($call['props']['generatedAt'])->toBe('2026-10-15')
        ->and($call['props']['casePeriod']['start'])->toBe('2026-07-01')
        ->and($call['props']['facts']['status'])->toBe('closed')
        ->and($call['props']['sessions'][0]['date'])->toBe('2026-07-20');
})->with([['ar', 'ar'], ['', 'en']]);

it('captures the request locale on the export job', function (string $locale): void {
    Queue::fake();
    ['user' => $user, 'session' => $session] = localeReportSeed();

    App::setLocale($locale);
    app(RequestPatientExportAction::class)->execute(new RequestPatientExportData(
        PatientExportType::SessionReportPdf,
        (int) $user->id,
        (int) $user->id,
        ['session_id' => $session->id],
    ));

    Queue::assertPushed(GeneratePatientExportJob::class, static fn (GeneratePatientExportJob $job): bool => $job->locale === $locale);
})->with(['ar', 'en']);

it('prints the queued export in the locale it was requested in', function (string $locale): void {
    ['user' => $user, 'session' => $session, 'case' => $case] = localeReportSeed();

    foreach ([
        [PatientExportType::SessionReportPdf, ['session_id' => $session->id], 'patient-session-report'],
        [PatientExportType::CaseReportPdf, ['injury_id' => $case->id], 'patient-case-report'],
    ] as [$type, $payload, $template]) {
        $request = PatientExportRequest::query()->create([
            'patient_user_id' => $user->id,
            'requested_by' => $user->id,
            'export_type' => $type,
            'payload' => $payload,
            'status' => TherapistExportStatus::Pending,
            'requested_at' => now(),
        ]);

        // The worker's own locale stays the default.
        App::setLocale('en');
        app()->call([new GeneratePatientExportJob((int) $request->id, $locale), 'handle']);

        expect(lastPdfCall($template)['locale'])->toBe($locale)
            ->and($request->fresh()->status->value)->toBe('ready');
    }
})->with(['ar', 'en']);
