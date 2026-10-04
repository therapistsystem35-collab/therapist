<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingRequest;
use App\Filament\Patient\Pages\BookAppointment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

function localeFlowToReview(string $slug, int $therapistId): void
{
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, $therapistId);
    test()->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury'])->assertRedirect();
}

function localeFlowSubmit(string $slug): Illuminate\Testing\TestResponse
{
    return test()->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
}

/**
 * Review decision 1: the request stores the patient's language at submit, and every later patient
 * message uses it (BookingNotificationsTest covers the messages).
 */
it('stores the page language of the public flow on the request, English by default', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(capacities: [2]);

    localeFlowToReview($slug, $therapist->id);
    localeFlowSubmit($slug)->assertRedirect();
    expect(BookingRequest::query()->sole()->locale)->toBe('en');
});

it('stores Arabic when the patient used the Arabic page (tl_locale cookie or ?lang=ar)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(capacities: [2]);

    $this->withCookie('tl_locale', 'ar');
    localeFlowToReview($slug, $therapist->id);
    localeFlowSubmit($slug)->assertRedirect();

    expect(BookingRequest::query()->sole()->locale)->toBe('ar');
});

it('stores a supported locale only: a junk cookie falls back to English', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $this->withCookie('tl_locale', 'fr');
    localeFlowToReview($slug, $therapist->id);
    localeFlowSubmit($slug)->assertRedirect();

    expect(BookingRequest::query()->sole()->locale)->toBe('en');
});

it('stores the locale of a direct confirm too', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestVerify($therapist, '71 123 456');
    $patient = createRequestPatient($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location, [
        'patientType' => App\Domains\Booking\Enums\BookingPatientType::Returning, 'patientId' => $patient->id, 'fullName' => null, 'locale' => 'ar',
    ]);

    expect($result->status)->toBe('confirmed')->and(BookingRequest::query()->sole()->locale)->toBe('ar');
});

it('stores the portal user locale (the app locale, the patient panel has no language setting)', function (): void {
    [$therapist, $location, $viewer] = (function () {
        [$therapist, [$location]] = createRequestSetUp([], [1]);
        $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
        $viewer = App\Domains\Users\Models\User::query()->findOrFail($patient->user_id);
        test()->actingAs($viewer);

        return [$therapist, $location, $viewer];
    })();

    app()->setLocale('ar');
    Livewire::test(BookAppointment::class)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book');

    expect(BookingRequest::query()->sole()->locale)->toBe('ar');
});

it('adds booking_requests.locale as varchar(5) not null default en, and the migration reverses cleanly', function (): void {
    $column = fn () => collect(DB::select("select data_type, character_maximum_length, is_nullable, column_default from information_schema.columns where table_name = 'booking_requests' and column_name = 'locale'"))->first();

    expect($column()->data_type)->toBe('character varying')
        ->and((int) $column()->character_maximum_length)->toBe(5)
        ->and($column()->is_nullable)->toBe('NO')
        ->and($column()->column_default)->toContain('en');

    $migration = require base_path('database/migrations/2026_10_04_000002_add_locale_to_booking_requests_table.php');
    $migration->down();
    expect(Schema::hasColumn('booking_requests', 'locale'))->toBeFalse();
    $migration->up();
    expect(Schema::hasColumn('booking_requests', 'locale'))->toBeTrue();
});

it('makes phone_e164 nullable and reverses by filling the purged rows', function (): void {
    $nullable = fn () => DB::selectOne("select is_nullable from information_schema.columns where table_name = 'booking_requests' and column_name = 'phone_e164'")->is_nullable;
    expect($nullable())->toBe('YES');

    $migration = require base_path('database/migrations/2026_10_04_000003_make_booking_requests_phone_e164_nullable.php');
    $migration->down();
    expect($nullable())->toBe('NO');
    $migration->up();
    expect($nullable())->toBe('YES');
});

it('removed the name script guess from the code', function (): void {
    expect(file_get_contents(base_path('app/Domains/Booking/Services/BookingPatientMessageService.php')))
        ->not->toContain('localeForName')->not->toContain('p{Arabic}');
});
