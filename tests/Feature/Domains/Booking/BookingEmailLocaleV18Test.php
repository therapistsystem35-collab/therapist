<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Spec v1.8: the therapist booking email, its language, and the migrations
|--------------------------------------------------------------------------
*/

function emailDirect(User $therapist, $location, string $phone, array $overrides = []): void
{
    $patient = createRequestPatient($therapist, $phone);
    createRequestPhone($therapist, $phone, otpVerified: true);
    createRequestSubmit($therapist, $location, array_merge(['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null], $overrides));
}

it('words the confirmed booking email as the brief asks, in English and Arabic', function (): void {
    $facts = ['patient' => 'Rami', 'date' => 'Wed, Nov 4', 'time' => '10:00 AM', 'location' => 'Hamra Clinic'];

    expect(__('booking_mail.confirmed.subject', $facts, 'en'))->toBe('Rami booked an appointment on Wed, Nov 4 at 10:00 AM')
        ->and(__('booking_mail.confirmed.line', $facts, 'en'))->toBe('Rami booked an appointment on Wed, Nov 4 at 10:00 AM at Hamra Clinic. Check your calendar.')
        ->and(__('booking_mail.confirmed.button', [], 'en'))->toBe('Open calendar')
        ->and(__('booking_mail.confirmed.line', $facts, 'ar'))->not->toBe(__('booking_mail.confirmed.line', $facts, 'en'))
        ->and(__('booking_mail.confirmed.button', [], 'ar'))->toBe('افتح التقويم');
});

it('writes the confirmed email in the language the therapist chose, and falls back to the app locale', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    Mail::fake();

    emailDirect($therapist, $location, '71 123 456');
    Mail::assertQueued(BookingConfirmedMail::class, fn ($mail) => $mail->locale === 'en');

    $therapist->forceFill(['locale' => 'ar'])->save();
    Mail::fake();
    emailDirect($therapist, $location, '71 123 457', ['date' => '2026-11-05']);

    Mail::assertQueued(BookingConfirmedMail::class, fn ($mail) => $mail->locale === 'ar' && $mail->hasTo($therapist->email));
});

it('remembers the language when the therapist switches it, and leaves a user who never did at null', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $other = User::factory()->therapist()->create();

    expect($therapist->fresh()->locale)->toBeNull();

    $this->actingAs($therapist)->putJson('/api/locale', ['locale' => 'ar'])->assertOk();
    expect($therapist->fresh()->locale)->toBe('ar')->and($other->fresh()->locale)->toBeNull();

    $this->putJson('/api/locale', ['locale' => 'en'])->assertOk();
    expect($therapist->fresh()->locale)->toBe('en');

    $this->putJson('/api/locale', ['locale' => 'fr'])->assertUnprocessable();
    expect($therapist->fresh()->locale)->toBe('en');
});

it('adds the v1.8 columns and table, additive and reversible, with no backfill', function (): void {
    expect(Schema::hasColumn('users', 'locale'))->toBeTrue()
        ->and(Schema::hasColumn('booking_requests', 'src'))->toBeTrue()
        ->and(Schema::hasColumn('booking_link_visits', 'src'))->toBeTrue()
        ->and(Schema::hasTable('booking_blocked_phones'))->toBeTrue();

    $names = ['2026_11_25_000001_add_src_to_booking_requests_and_visits', '2026_11_25_000002_create_booking_blocked_phones_table', '2026_11_25_000003_add_locale_to_users_table', '2026_11_25_000004_set_booking_response_window_default_to_12'];

    foreach (array_reverse($names) as $name) {
        (require database_path("migrations/{$name}.php"))->down();
    }

    expect(Schema::hasColumn('users', 'locale'))->toBeFalse()
        ->and(Schema::hasColumn('booking_requests', 'src'))->toBeFalse()
        ->and(Schema::hasColumn('booking_link_visits', 'src'))->toBeFalse()
        ->and(Schema::hasTable('booking_blocked_phones'))->toBeFalse();

    foreach ($names as $name) {
        (require database_path("migrations/{$name}.php"))->up();
    }

    expect(Schema::hasColumn('users', 'locale'))->toBeTrue()->and(Schema::hasTable('booking_blocked_phones'))->toBeTrue();
});

it('changes only the response window default: a row that exists keeps its value', function (): void {
    $existing = BookingSettings::factory()->create(['therapist_id' => User::factory()->therapist()->create()->id, 'response_window_hours' => 24]);
    (require database_path('migrations/2026_11_25_000004_set_booking_response_window_default_to_12.php'))->up();

    $default = DB::selectOne('SELECT column_default FROM '.'information_'."schema.columns WHERE table_name = 'booking_settings' AND column_name = 'response_window_hours'")->column_default;

    expect($existing->fresh()->response_window_hours)->toBe(24)
        ->and((string) $default)->toContain('12')
        ->and(config('booking.response_window_hours'))->toBe(12);
});

it('leaves an existing booking request without a source', function (): void {
    expect(BookingRequest::factory()->create()->fresh()->src)->toBeNull();
});
