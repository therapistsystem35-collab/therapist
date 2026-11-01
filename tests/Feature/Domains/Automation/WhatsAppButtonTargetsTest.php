<?php

declare(strict_types=1);

use App\Core\Auth\Actions\SendLoginReadyMessageAction;
use App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\ActivationWhatsAppVariables;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

require_once __DIR__.'/../Appointments/Support/AppointmentReminderTestHelpers.php';

/*
 * Every URL button of every approved template, filled the way a real send fills it, opens a page
 * of this app: the approved host is swapped for the test host and the path is requested.
 */

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * The path a button opens, from its approved URL and the suffix the send fills in.
 */
function buttonPath(WhatsAppTemplate $template, int $index, string $suffix = ''): string
{
    $url = $template->buttonUrls()[$index];

    expect($url)->toStartWith(WhatsAppTemplate::BUTTON_HOST.'/');

    return substr(str_replace('{{1}}', $suffix, $url), strlen(WhatsAppTemplate::BUTTON_HOST));
}

/**
 * @return array<int, string> the button parameters a real appointment message carries
 */
function appointmentButtons(WhatsAppTemplate $template): array
{
    [$therapist, $profile] = reminderTherapist();
    $therapist->forceFill(['phone' => '+96170222222'])->save();
    $location = TherapistLocation::factory()->create([
        'therapist_profile_id' => $profile->id,
        'name' => 'Hamra',
        'address' => '123 Hamra Street, Beirut',
        'phone' => '+96170222222',
        'maps_url' => 'https://maps.app.goo.gl/abc123',
    ]);
    $appointment = reminderAppointment($therapist, reminderPatient($therapist), ['therapist_location_id' => $location->id]);

    return app(AppointmentWhatsAppMessageBuilder::class)
        ->build($appointment->fresh(), $location, 'Rana', $template)
        ->meta
        ->buttonParameters;
}

it('opens the map and contact buttons of the appointment templates', function (WhatsAppTemplate $template): void {
    $buttons = appointmentButtons($template);

    foreach ($template->buttonUrls() as $index => $url) {
        $response = $this->get(buttonPath($template, $index, $buttons[$index]));

        // Both have somewhere to go: the clinic's map link and the therapist's WhatsApp.
        str_contains($url, '/map/')
            ? $response->assertRedirect('https://maps.app.goo.gl/abc123')
            : $response->assertRedirect('https://wa.me/96170222222');
    }
})->with([
    'clinic reminder' => [WhatsAppTemplate::AppointmentReminder],
    'booking confirmed' => [WhatsAppTemplate::BookingConfirmed],
    'private reminder' => [WhatsAppTemplate::AppointmentReminderPrivate],
]);

it('opens the activation page for a token the activation message carries', function (): void {
    $user = User::factory()->patient()->create(['phone' => '+96171112233']);
    $token = app(AccountActivationService::class)->issueActivationLinkData($user)->token;
    $suffix = ActivationWhatsAppVariables::metaMessage($token)->buttonParameters[0];

    $this->get(buttonPath(WhatsAppTemplate::AccountActivation, 0, $suffix))
        ->assertOk()
        ->assertSee('Create a password to activate your account');
});

it('opens the login page from login_ready', function (): void {
    $this->get(buttonPath(WhatsAppTemplate::LoginReady, 0, SendLoginReadyMessageAction::META_LOGIN_PATH))->assertOk();
});

it('opens the forgot password page from account_locked', function (): void {
    $this->get(buttonPath(WhatsAppTemplate::AccountLocked, 0))->assertOk();
});

it('opens the subscription page from subscription expiry, for a therapist whose subscription has ended', function (): void {
    $path = buttonPath(WhatsAppTemplate::SubscriptionExpiry, 0);
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDay(),
    ]);

    $this->get($path)->assertRedirect('/login');
    $this->actingAs($therapist)->get($path)->assertOk();
});

it('gives verification_code no URL button', function (): void {
    expect(WhatsAppTemplate::VerificationCode->buttonUrls())->toBe([]);
});
