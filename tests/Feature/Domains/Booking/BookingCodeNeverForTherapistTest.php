<?php

declare(strict_types=1);

use App\Core\Pdf\PdfRenderer;
use App\Core\Render\DTO\RenderedMail;
use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\DTO\RendererHealth;
use App\Core\Render\Interface\IRenderer;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\StreamedResponse;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| HUS-90: the therapist never sees a patient's booking code
|--------------------------------------------------------------------------
|
| Only the patient (portal home, a guardian for their dependents) and the admin see it. Every GET endpoint of
| the physio API that takes nothing or only {patient}, the booking request sheet, the accept flow and the
| patient record and case report PDFs are swept for the code's value and for its key.
|
*/

/**
 * A therapist with a patient who has an appointment, a case and a waiting request from the same phone.
 *
 * @return array{0: User, 1: Patient, 2: BookingRequest}
 */
function neverSetUp(): array
{
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    Injury::factory()->forPatient($patient)->create(['title' => 'Left knee', 'status' => 'active']);
    availabilityAppointment($therapist, $location, '2026-11-05', '09:00');
    AppointmentSchedule::query()->latest('id')->firstOrFail()->forceFill(['patient_id' => $patient->id])->save();
    $request = acceptPending($therapist, $location, '71 123 456', 'Ahmad Nasser');

    expect(bookingCodeFor($patient))->not->toBe('');

    return [$therapist, $patient, $request];
}

function assertNoBookingCode(string $content, Patient $patient, string $where): void
{
    expect($content)->not->toContain(bookingCodeFor($patient), $where)
        ->and($content)->not->toContain('booking_code', $where)
        ->and($content)->not->toContain('booking_code_hash', $where)
        ->and($content)->not->toContain('booking_code_encrypted', $where)
        ->and($content)->not->toContain('bookingCode', $where);
}

/**
 * Every physio GET that takes nothing or only {patient}, as this therapist, for this patient.
 *
 * @return array<string, int>
 */
function sweepPhysioGets(TestCase $test, Patient $patient): array
{
    $id = rawurlencode(EncryptedId::encode((int) $patient->id));
    $swept = [];

    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();
        if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, 'api/physio/')) {
            continue;
        }
        if (array_diff($route->parameterNames(), ['patient']) !== []) {
            continue;
        }

        $response = $test->getJson('/'.str_replace('{patient}', $id, $uri));
        $status = $response->baseResponse->getStatusCode();
        // Downloads (CSV, PDF links) stream their body.
        $body = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
        expect($status)->toBeLessThan(500, $uri);
        assertNoBookingCode($body, $patient, $uri);
        $swept[$uri] = $status;
    }

    return $swept;
}

it('never answers the code on any physio GET endpoint, the booking request sheet included', function (): void {
    [$therapist, $patient] = neverSetUp();
    $this->actingAs($therapist);

    $swept = sweepPhysioGets($this, $patient);

    // The sheet, the profile, the list and the patient search were really answered, not refused.
    expect($swept['api/physio/booking-requests'] ?? null)->toBe(200)
        ->and($swept['api/physio/patients/{patient}/profile'] ?? null)->toBe(200)
        ->and($swept['api/physio/patients'] ?? null)->toBe(200)
        ->and(count(array_filter($swept, fn (int $status): bool => $status === 200)))->toBeGreaterThan(20);

    foreach (['/api/physio/patients/search' => ['first_name' => 'Ahmad', 'last_name' => 'Nasser', 'phone' => '+96171123456']] as $url => $body) {
        assertNoBookingCode((string) $this->postJson($url, $body)->getContent(), $patient, $url);
    }
});

it('never shows the code to a second therapist who links the same phone, and the account keeps one code', function (): void {
    [, $patient] = neverSetUp();
    $code = bookingCodeFor($patient);

    // A second therapist adds the same phone: the account is reused, so it is the same code.
    [$second] = availabilityScenario();
    $linked = Patient::factory()->create(['user_id' => $patient->user_id, 'therapist_id' => $second->id]);
    expect(bookingCodeFor($linked))->toBe($code);

    $this->actingAs($second);
    $swept = sweepPhysioGets($this, $linked);
    expect($swept['api/physio/patients/{patient}/profile'] ?? null)->toBe(200);

    foreach (['/api/physio/patients', '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $linked->id)).'/profile'] as $url) {
        $content = (string) $this->getJson($url)->assertOk()->getContent();
        expect($content)->not->toContain($code)->not->toContain('booking_code_hash')->not->toContain('booking_code_encrypted');
    }

    assertNoBookingCode((string) $this->postJson('/api/physio/patients/search', ['first_name' => 'Ahmad', 'last_name' => 'Nasser', 'phone' => '+96171123456'])->getContent(), $patient, 'search as second therapist');
});

it('never puts the code in the patient record or the case report PDF', function (): void {
    [, $patient] = neverSetUp();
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

    $sections = ['personal_info', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation', 'cases', 'notes'];
    app(ExportPatientRecordAction::class)->execute($patient, $sections, 'Dr. Test');
    $case = Injury::query()->where('user_id', $patient->user_id)->firstOrFail();
    app(ExportCaseReportAction::class)->execute($patient, $case, ['overview', 'sessions', 'notes']);

    expect(array_keys($renderer->props))->toHaveCount(2);
    foreach ($renderer->props as $template => $props) {
        assertNoBookingCode((string) json_encode($props), $patient, $template);
    }
});

it('never hands the code to a therapist through Patient serialization', function (): void {
    [, $patient] = neverSetUp();
    $loaded = Patient::query()->with('user')->findOrFail($patient->id);

    assertNoBookingCode((string) json_encode($loaded), $patient, 'toJson');
    assertNoBookingCode((string) json_encode($loaded->user), $patient, 'user toJson');
    expect($loaded->user->toArray())->not->toHaveKeys(['booking_code_hash', 'booking_code_encrypted']);
    assertNoBookingCode((string) json_encode($loaded->toArray()), $patient, 'toArray');
});

// ─── An existing patient who books as new (spec 6, HUS-90) ────────────────

it('links a request from an existing patient who booked as new to the existing file on accept, with no duplicate', function (): void {
    [$therapist, $patient, $request] = neverSetUp();
    $patients = Patient::query()->withTrashed()->count();

    // Accept with no choice is refused: the phone has a file, the therapist must pick, nothing is created.
    $this->postJson('/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/accept', [])
        ->assertUnprocessable();
    expect(Patient::query()->withTrashed()->count())->toBe($patients);

    // The sheet offers the existing file; booking it links the request to that file.
    $row = collect($this->getJson('/api/physio/booking-requests')->assertOk()->json('data.rows'))->firstWhere('id', EncryptedId::encode((int) $request->id))
        ?? $this->getJson('/api/physio/booking-requests')->json('data.rows.0');
    assertNoBookingCode((string) json_encode($row), $patient, 'sheet row');

    $this->postJson('/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/accept', [
        'choice' => 'book_file:'.EncryptedId::encode((int) $patient->id),
    ])->assertOk();

    $request->refresh();
    expect($request->status)->toBe(BookingRequestStatus::Accepted)
        ->and((int) $request->patient_id)->toBe((int) $patient->id)
        ->and((int) AppointmentSchedule::query()->findOrFail($request->appointment_schedule_id)->patient_id)->toBe((int) $patient->id)
        ->and(Patient::query()->withTrashed()->count())->toBe($patients)
        ->and(Patient::query()->where('therapist_id', $therapist->id)->where('user_id', $patient->user_id)->count())->toBe(1);
});
