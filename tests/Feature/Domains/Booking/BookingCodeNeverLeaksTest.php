<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Core\Audit\Presentation\ActivityPresenterRegistry;
use App\Core\Audit\Presentation\ActivityResolutionContext;
use App\Core\Pdf\PdfRenderer;
use App\Core\Render\DTO\RenderedMail;
use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\DTO\RendererHealth;
use App\Core\Render\Interface\IRenderer;
use App\Core\Support\EncryptedId;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Exports\Actions\GenerateTherapistExportAction;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| HUS-90: the plain booking code appears nowhere but where the patient and the admin read it
|--------------------------------------------------------------------------
|
| Logs, audit rows (raw and as the System Activity page shows them), WhatsApp and email payloads, redirects,
| the session, the patient record and case PDFs, and the therapist data export. The session may keep only
| the match result (code_match: account id and a fingerprint of the stored hash), never the code.
|
*/

/**
 * @param  list<string>  $codes
 */
function leakAssertClean(string $haystack, array $codes, string $where): void
{
    foreach ($codes as $code) {
        expect(stripos($haystack, $code))->toBeFalse("The booking code is in {$where}");
    }
}

it('keeps the code out of logs, audit rows, WhatsApp, mail, redirects and the session through activation, a match, a miss, a submit, an accept and a regenerate', function (): void {
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$logs): void {
        $logs[] = $log->message.' '.json_encode($log->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
    });
    Log::info('leak probe: the listener is attached');
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    Mail::fake();

    [$therapist, [$location], $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $user = $patient->user;
    $headers = [];
    $sessions = [];
    $track = function (TestResponse $response) use (&$headers, &$sessions) {
        $headers[] = json_encode($response->headers->all());
        $sessions[] = json_encode(session()->all(), JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $response;
    };

    // Activation makes the code.
    $activation = app(AccountActivationService::class);
    $activation->activateAccountWithPassword($activation->issueActivationLinkData($user)->token, 'SecurePass1!');
    $first = (string) $user->refresh()->booking_code_encrypted;
    expect($first)->not->toBe('');

    // A miss, then the match, then the submit.
    publicFlowPickSlot($slug, 'returning');
    $track(publicFlowReturningDetails($slug, 'WRONGCODE'));
    $track($this->get("/book/{$slug}/details"));
    $track(publicFlowReturningDetails($slug, $first))->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $track($this->get("/book/{$slug}/review"));
    $track($this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']))
        ->assertRedirect(route('booking.public.done', ['slug' => $slug]));
    $track($this->get("/book/{$slug}/done"));

    // A new patient request from another phone, accepted by the therapist.
    $request = acceptPending($therapist, $location, '71 555 666', 'Sara Aoun', ['startTime' => '14:00']);
    $this->actingAs($therapist);
    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));

    // The admin regenerates; the response is the one place the new code is answered.
    $admin = User::factory()->admin()->create();
    $response = $this->actingAs($admin)
        ->postJson('/api/admin/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/booking-code')
        ->assertOk();
    $second = (string) $user->refresh()->booking_code_encrypted;
    expect($second)->not->toBe($first)->and((string) $response->getContent())->toContain($second);

    $codes = [$first, $second];

    // Logs.
    expect($logs[0] ?? '')->toContain('leak probe');
    leakAssertClean(implode("\n", $logs), $codes, 'the logs');

    // Audit rows, raw and presented.
    $rows = AuditLog::query()->get();
    expect($rows->pluck('action')->all())->toContain('patient.booking_code_regenerated');
    leakAssertClean($rows->toJson(), $codes, 'audit rows');
    $registry = app(ActivityPresenterRegistry::class);
    foreach ($rows as $row) {
        $presented = $registry->present($row, ActivityResolutionContext::forPage(collect([$row]), app(ActivityEntityResolverRegistry::class)));
        leakAssertClean((string) json_encode($presented, JSON_PARTIAL_OUTPUT_ON_ERROR), $codes, 'the presented audit row '.$row->action);
    }

    // WhatsApp and mail payloads.
    leakAssertClean((string) json_encode($channel->sent, JSON_PARTIAL_OUTPUT_ON_ERROR), $codes, 'a WhatsApp message');
    $mails = Mail::queued(BookingConfirmedMail::class)->merge(Mail::queued(BookingRequestMail::class))->merge(Mail::sent(BookingConfirmedMail::class));
    expect($mails)->not->toBeEmpty();
    foreach ($mails as $mail) {
        leakAssertClean((string) json_encode($mail, JSON_PARTIAL_OUTPUT_ON_ERROR).serialize($mail->viewData ?? []), $codes, 'a mail');
    }

    // Redirects, URLs and the session hold the match only, never the code.
    leakAssertClean(implode("\n", $headers), $codes, 'a response header or redirect');
    leakAssertClean(implode("\n", $sessions), $codes, 'the session');
    expect(implode("\n", $sessions))->toContain('code_match');
});

it('keeps the code out of the patient record PDF, the case report PDF and the therapist data export', function (): void {
    Storage::fake('r2');
    [$therapist, $patient] = (function (): array {
        $therapist = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
        $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
        Injury::factory()->forPatient($patient)->create(['title' => 'Left knee', 'status' => 'active']);

        return [$therapist, $patient];
    })();
    $first = bookingCodeFor($patient);
    $second = app(AccountBookingCodeService::class)->regenerate($patient->user->fresh());
    $codes = [$first, $second];

    // The PDFs: the props handed to the renderer.
    $renderer = new class implements IRenderer
    {
        /** @var array<string, array<string, mixed>> */
        public array $props = [];

        public function page(string $template, array $props, string $locale): RenderedPage
        {
            throw new LogicException('not used');
        }

        public function mail(string $template, array $props, string $locale): RenderedMail
        {
            throw new LogicException('not used');
        }

        public function pdf(string $template, array $props, string $locale): string
        {
            $this->props[$template] = $props;

            return '%PDF-fake';
        }

        public function fixture(string $kind, string $template): array
        {
            return [];
        }

        public function health(): RendererHealth
        {
            throw new LogicException('not used');
        }
    };
    app()->instance(IRenderer::class, $renderer);
    app()->forgetInstance(PdfRenderer::class);

    app(ExportPatientRecordAction::class)->execute($patient, ['personal_info', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation', 'cases', 'notes'], 'Dr. Test');
    $case = Injury::query()->where('user_id', $patient->user_id)->firstOrFail();
    app(ExportCaseReportAction::class)->execute($patient, $case, ['overview', 'sessions', 'notes']);

    expect(array_keys($renderer->props))->toHaveCount(2);
    foreach ($renderer->props as $template => $props) {
        leakAssertClean((string) json_encode($props), $codes, "the {$template} PDF");
        expect((string) json_encode($props))->not->toContain('booking_code');
    }

    // The therapist data export: every file of the ZIP, the CSV datasets included.
    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => User::factory()->admin()->create()->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);
    app(GenerateTherapistExportAction::class)->execute($request);
    $request->refresh();
    expect($request->status)->toBe(TherapistExportStatus::Ready);

    $copy = tempnam(sys_get_temp_dir(), 'zip_leak_');
    file_put_contents($copy, Storage::disk('r2')->get($request->r2_path));
    $zip = new ZipArchive;
    expect($zip->open($copy))->toBeTrue();

    $csvs = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $body = (string) $zip->getFromIndex($i);
        // Binary PDFs are the renderer's output; the text datasets are what could carry the field.
        if (str_ends_with($name, '.csv') || str_ends_with($name, '.json')) {
            leakAssertClean($body, $codes, "the export file {$name}");
            expect($body)->not->toContain('booking_code');
            $csvs += str_ends_with($name, '.csv') ? 1 : 0;
        }
    }
    $zip->close();
    @unlink($copy);

    expect($csvs)->toBeGreaterThan(0);
});
