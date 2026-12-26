<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->withoutVite();
});

function panelLocaleTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

function panelLocalePatient(): User
{
    $therapist = panelLocaleTherapist();
    $user = User::factory()->patient()->create(['is_active' => true]);
    Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved,
    ]);

    return $user;
}

function panelLocaleStateful(): array
{
    return ['Referer' => rtrim((string) config('app.url'), '/').'/physio-dashboard'];
}

it('serves the physio panel in Arabic and RTL with the tl_locale cookie', function (): void {
    $response = $this->actingAs(panelLocaleTherapist())
        ->withCookie('tl_locale', 'ar')
        ->get('/physio-dashboard')
        ->assertOk()
        ->assertSee('<html lang="ar" dir="rtl" data-portal="physio"', false);

    $bootstrap = spaDocumentBootstrap($response);

    expect($bootstrap['spa']['locale'])->toBe('ar')->and($bootstrap['spa']['dir'])->toBe('rtl');
});

it('serves the physio panel in English and LTR without the cookie or with an invalid value', function (): void {
    $therapist = panelLocaleTherapist();

    $this->actingAs($therapist)->get('/physio-dashboard')
        ->assertOk()->assertSee('<html lang="en" dir="ltr" data-portal="physio"', false);

    $this->actingAs($therapist)->withCookie('tl_locale', 'fr')->get('/physio-dashboard')
        ->assertOk()->assertSee('<html lang="en" dir="ltr" data-portal="physio"', false);
});

it('serves the patient panel in the cookie locale and keeps the admin panel in English and LTR', function (): void {
    $patient = panelLocalePatient();

    $this->actingAs($patient)->get('/patient-dashboard/profile')
        ->assertOk()->assertSee('<html lang="en" dir="ltr"', false);

    $this->actingAs($patient)->withCookie('tl_locale', 'ar')->get('/patient-dashboard/profile')
        ->assertOk()->assertSee('<html lang="ar" dir="rtl"', false);

    $this->actingAs(User::factory()->admin()->create())->withCookie('tl_locale', 'ar')->get('/admin-dashboard')
        ->assertOk()->assertSee('<html lang="en" dir="ltr"', false);
});

it('answers /api in the cookie locale for a therapist and in English without it', function (): void {
    $query = '/api/physio/calendar?start=2026-11-04T00:00:00&end=2026-11-05T00:00:00';
    $therapist = panelLocaleTherapist();

    expect(trans('booking.physio_calendar.online_badge', [], 'ar'))->not->toBe(trans('booking.physio_calendar.online_badge', [], 'en'));

    $this->actingAs($therapist)->withHeaders(panelLocaleStateful())->getJson($query)
        ->assertOk()->assertJsonPath('data.labels.onlineBooked', trans('booking.physio_calendar.online_badge', [], 'en'));

    $this->actingAs($therapist)->withHeaders(panelLocaleStateful())->withCredentials()->withCookie('tl_locale', 'ar')->getJson($query)
        ->assertOk()->assertJsonPath('data.labels.onlineBooked', trans('booking.physio_calendar.online_badge', [], 'ar'));
});

it('answers /api in the cookie locale for a signed-in patient and in English for an admin', function (): void {
    foreach ([[panelLocalePatient(), 'ar'], [User::factory()->admin()->create(), 'en']] as [$user, $expected]) {
        $this->actingAs($user)->withHeaders(panelLocaleStateful())->withCredentials()->withCookie('tl_locale', 'ar')
            ->getJson('/api/me')->assertOk();

        expect(app()->getLocale())->toBe($expected);
    }
});

it('returns a patient-visible server message in Arabic with the cookie', function (): void {
    Queue::fake();

    $user = panelLocalePatient();
    $patient = Patient::query()->where('user_id', $user->id)->firstOrFail();
    $case = Injury::factory()->forPatient($patient)->closed()->create();
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $patient->therapist_id,
        'session_date' => now()->toDateString(),
    ]);

    expect(trans('patient.messages.export_preparing_title', [], 'ar'))->not->toBe(trans('patient.messages.export_preparing_title', [], 'en'));

    $this->actingAs($user)->withHeaders(panelLocaleStateful())->withCredentials()->withCookie('tl_locale', 'ar')
        ->postJson('/api/patient/exports/session/'.rawurlencode(EncryptedId::encode((int) $session->id)))
        ->assertStatus(202)
        ->assertJsonPath('data.title', trans('patient.messages.export_preparing_title', [], 'ar'));
});

it('applies the cookie locale to a guest on /api', function (): void {
    // Every real /api route is behind auth:sanctum, so a bare route in the api group stands in for one.
    Route::middleware('api')->get('/api/panel-locale-probe', fn () => response()->json(['locale' => app()->getLocale()]));

    $this->withHeaders(panelLocaleStateful())->withCredentials()->withCookie('tl_locale', 'ar')
        ->getJson('/api/panel-locale-probe')->assertOk()->assertJsonPath('locale', 'ar');
});

it('serves the login document in the cookie locale', function (): void {
    config(['theralink.react_preview' => true]);

    $this->get('/login')
        ->assertOk()->assertSee('<html lang="en" dir="ltr" data-portal="auth"', false);

    $this->withCookie('tl_locale', 'ar')->get('/login')
        ->assertOk()->assertSee('<html lang="ar" dir="rtl" data-portal="auth"', false);
});

it('answers patient password validation in Arabic with the tl_locale cookie and in English with the en cookie', function (): void {
    $patient = panelLocalePatient();

    $arabic = $this->actingAs($patient)
        ->withHeaders(panelLocaleStateful())
        ->withCredentials()
        ->withCookie('tl_locale', 'ar')
        ->putJson('/api/me/password', [])
        ->assertUnprocessable();

    expect($arabic->json('errors.current_password.0'))->toBe('حقل كلمة المرور الحالية مطلوب.');

    $wrong = $this->actingAs($patient)
        ->withHeaders(panelLocaleStateful())
        ->withCredentials()
        ->withCookie('tl_locale', 'ar')
        ->putJson('/api/me/password', [
            'current_password' => 'not-the-password',
            'password' => 'NewPassw0rd!',
            'password_confirmation' => 'NewPassw0rd!',
        ])
        ->assertUnprocessable();

    expect($wrong->json('errors.current_password.0'))->toBe('كلمة المرور الحالية غير صحيحة.');

    $english = $this->actingAs($patient)
        ->withHeaders(panelLocaleStateful())
        ->withCredentials()
        ->withCookie('tl_locale', 'en')
        ->putJson('/api/me/password', [])
        ->assertUnprocessable();

    expect($english->json('errors.current_password.0'))->toBe('The current password field is required.');
});

it('answers patient profile validation in Arabic with the tl_locale cookie', function (): void {
    $user = panelLocalePatient();
    $patient = Patient::query()->where('user_id', $user->id)->firstOrFail();

    $response = $this->actingAs($user)
        ->withHeaders(panelLocaleStateful())
        ->withCredentials()
        ->withCookie('tl_locale', 'ar')
        ->putJson('/api/patient/profile/'.rawurlencode(EncryptedId::encode((int) $patient->id)), ['email' => 'not-an-email'])
        ->assertUnprocessable();

    $message = (string) $response->json('errors.email.0');

    expect($message)->toContain('البريد الإلكتروني')->not->toBe('The email field must be a valid email address.');
});
