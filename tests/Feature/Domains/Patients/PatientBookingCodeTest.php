<?php

declare(strict_types=1);

use App\Domains\Booking\Support\BookingCodeInput;
use App\Domains\Patients\Actions\BackfillPatientBookingCodesAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientBookingCode;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

// HUS-90: the booking code a returning patient types on the public booking page, in place of the file number.

it('gives every new patient a booking code of the configured length from unambiguous characters', function (): void {
    config()->set('booking.patient_code_length', 9);

    $patient = Patient::factory()->create();

    expect($patient->booking_code)->toBeString()
        ->and(strlen((string) $patient->booking_code))->toBe(9)
        ->and($patient->booking_code)->toMatch('/^['.PatientBookingCode::ALPHABET.']+$/')
        ->and((string) $patient->fresh()?->booking_code)->toBe($patient->booking_code);

    foreach (['0', 'O', '1', 'I', 'L'] as $ambiguous) {
        expect(PatientBookingCode::ALPHABET)->not->toContain($ambiguous);
    }
});

it('never makes a code shorter than six characters, whatever the config says', function (int $configured, int $expected): void {
    config()->set('booking.patient_code_length', $configured);

    expect(PatientBookingCode::length())->toBe($expected)
        ->and(strlen((string) Patient::factory()->create()->booking_code))->toBe($expected);
})->with([[3, 6], [0, 6], [6, 6], [10, 10]]);

it('gives a patient added by the therapist a code through the repository', function (): void {
    $therapist = TherapistProfile::factory()->create()->user_id;
    $user = App\Domains\Users\Models\User::factory()->patient()->create();

    $patient = app(App\Domains\Patients\Repositories\PatientRepository::class)->createPatientRecord([
        'user_id' => $user->id,
        'therapist_id' => $therapist,
        'file_no' => 'P-77777777',
    ]);

    expect($patient->booking_code)->toMatch('/^['.PatientBookingCode::ALPHABET.']{8}$/');
});

it('keeps a code unique per therapist and allows the same code at another therapist', function (): void {
    $first = Patient::factory()->create();
    $sameTherapist = Patient::factory()->create(['therapist_id' => $first->therapist_id]);
    $otherTherapist = Patient::factory()->create();

    DB::table('patients')->where('id', $otherTherapist->id)->update(['booking_code' => $first->booking_code]);

    expect(fn () => DB::table('patients')->where('id', $sameTherapist->id)->update(['booking_code' => $first->booking_code]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('normalises what a patient types: letter case, spaces, dashes and Arabic digits', function (string $typed, string $expected): void {
    expect(BookingCodeInput::normalize($typed))->toBe($expected);
})->with([
    ['a7k4m9qd', 'A7K4M9QD'],
    ['  A7K4 M9QD ', 'A7K4M9QD'],
    ['a7k4-m9qd', 'A7K4M9QD'],
    ['A٧K٤M٩QD', 'A7K4M9QD'],
    ['', ''],
    [str_repeat('A', 33), ''],
]);

it('hides the code from array and JSON output of the model', function (): void {
    $patient = Patient::factory()->create();

    expect($patient->toArray())->not->toHaveKey('booking_code')
        ->and($patient->toJson())->not->toContain((string) $patient->booking_code);
});

it('backfills only empty codes, live and removed files, without touching anything else, and twice is the same as once', function (): void {
    $kept = Patient::factory()->create();
    $empty = Patient::factory()->create(['therapist_id' => $kept->therapist_id]);
    $removed = Patient::factory()->create(['therapist_id' => $kept->therapist_id]);
    $removed->delete();
    DB::table('patients')->whereIn('id', [$empty->id, $removed->id])->update(['booking_code' => null, 'updated_at' => '2026-01-01 00:00:00']);
    $before = DB::table('patients')->orderBy('id')->get(['id', 'file_no', 'updated_at', 'deleted_at'])->toArray();
    $keptCode = $kept->booking_code;

    $first = app(BackfillPatientBookingCodesAction::class)->execute();
    $codes = DB::table('patients')->orderBy('id')->pluck('booking_code', 'id')->all();
    $second = app(BackfillPatientBookingCodesAction::class)->execute();

    expect($first)->toBe(2)
        ->and($second)->toBe(0)
        ->and(DB::table('patients')->orderBy('id')->pluck('booking_code', 'id')->all())->toBe($codes)
        ->and($codes[$kept->id])->toBe($keptCode)
        ->and($codes[$empty->id])->toMatch('/^['.PatientBookingCode::ALPHABET.']{8}$/')
        ->and($codes[$removed->id])->toMatch('/^['.PatientBookingCode::ALPHABET.']{8}$/')
        ->and(DB::table('patients')->orderBy('id')->get(['id', 'file_no', 'updated_at', 'deleted_at'])->toArray())->toEqual($before);
});

it('runs the backfill from artisan and says how many it filled', function (): void {
    $patient = Patient::factory()->create();
    DB::table('patients')->where('id', $patient->id)->update(['booking_code' => null]);

    $this->artisan('patients:backfill-booking-codes')->expectsOutputToContain('1 patient')->assertSuccessful();
    $this->artisan('patients:backfill-booking-codes')->expectsOutputToContain('0 patient')->assertSuccessful();

    expect(DB::table('patients')->where('id', $patient->id)->value('booking_code'))->toMatch('/^['.PatientBookingCode::ALPHABET.']{8}$/');
});

it('treats an empty string like a missing code', function (): void {
    $patient = Patient::factory()->create();
    DB::table('patients')->where('id', $patient->id)->update(['booking_code' => '']);

    expect(app(BackfillPatientBookingCodesAction::class)->execute())->toBe(1)
        ->and(DB::table('patients')->where('id', $patient->id)->value('booking_code'))->toMatch('/^['.PatientBookingCode::ALPHABET.']{8}$/');
});
