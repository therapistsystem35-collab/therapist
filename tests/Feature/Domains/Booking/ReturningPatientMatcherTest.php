<?php

declare(strict_types=1);

use App\Domains\Booking\Services\ReturningPatientMatcher;
use App\Domains\Booking\Support\BookingNameMasker;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';

beforeEach(function (): void {
    config()->set('booking.phone_hash_key', 'test-booking-phone-hash-key');
    $this->matcher = app(ReturningPatientMatcher::class);
    [$this->therapist] = availabilityScenario();
});

// ─── Code match (spec 7.2 step 4, HUS-90) ──────────────────────────────────

it('matches the phone owner own file and a guardian linked dependent by booking code', function (): void {
    $parent = createRequestPatient($this->therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($this->therapist, $parent, 'Lina', 'Nasser');

    expect($this->matcher->matchCode($this->therapist->id, '71123456', (string) $parent->booking_code))->toBe($parent->id)
        ->and($this->matcher->matchCode($this->therapist->id, '71123456', (string) $child->booking_code))->toBe($child->id);
});

it('trims, ignores letter case, spaces and dashes, and reads Arabic digits', function (string $typed): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $patient->forceFill(['booking_code' => 'A7K4M9QD'])->save();

    expect($this->matcher->matchCode($this->therapist->id, '71123456', $typed))->toBe($patient->id);
})->with(['A7K4M9QD', '  a7k4m9qd ', 'A7K4 M9QD', 'a7k4-m9qd', 'A٧K٤M٩QD']);

it('never matches the file number, a part of the code or a longer string', function (): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $patient->forceFill(['file_no' => 'P-0042', 'booking_code' => 'A7K4M9QD'])->save();

    expect($this->matcher->matchCode($this->therapist->id, '71123456', 'P-0042'))->toBeNull()
        ->and($this->matcher->matchCode($this->therapist->id, '71123456', '42'))->toBeNull()
        ->and($this->matcher->matchCode($this->therapist->id, '71123456', 'A7K4M9'))->toBeNull()
        ->and($this->matcher->matchCode($this->therapist->id, '71123456', 'A7K4M9QDX'))->toBeNull()
        ->and($this->matcher->matchCode($this->therapist->id, '71123456', '%'))->toBeNull();
});

it('returns null for every reason a file does not match (edges 44, 48, 49)', function (string $case): void {
    [$other] = availabilityScenario();
    $mine = createRequestPatient($this->therapist, '71 123 456');
    $foreign = createRequestPatient($other, '71 222 222');
    $stranger = createRequestPatient($this->therapist, '71 777 777', 'Nour', 'Aziz');
    $deleted = createRequestPatient($this->therapist, '71 333 333');
    $deleted->delete();
    $child = createRequestDependent($this->therapist, $mine);
    GuardianPatient::query()->update(['revoked_at' => now()]);

    [$phone, $code] = match ($case) {
        'wrong code' => ['71123456', 'AAAA9999'],
        'the file number' => ['71123456', $mine->file_no],
        'unknown phone' => ['71999999', (string) $mine->booking_code],
        'empty phone' => ['', (string) $mine->booking_code],
        'empty code' => ['71123456', ''],
        'another therapist file' => ['71222222', (string) $foreign->booking_code],
        'file not reachable from the phone' => ['71123456', (string) $stranger->booking_code],
        'soft deleted file' => ['71333333', (string) $deleted->booking_code],
        'revoked guardian link' => ['71123456', (string) $child->booking_code],
    };

    expect($this->matcher->matchCode($this->therapist->id, $phone, $code))->toBeNull();
})->with(['wrong code', 'the file number', 'unknown phone', 'empty phone', 'empty code', 'another therapist file', 'file not reachable from the phone', 'soft deleted file', 'revoked guardian link']);

it('runs the same three queries whether the code matches or not', function (): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $count = function (Closure $match): int {
        Illuminate\Support\Facades\DB::flushQueryLog();
        Illuminate\Support\Facades\DB::enableQueryLog();
        $match();

        return count(Illuminate\Support\Facades\DB::getQueryLog());
    };

    $hit = $count(fn () => $this->matcher->matchCode($this->therapist->id, '71123456', (string) $patient->booking_code));
    $wrongCode = $count(fn () => $this->matcher->matchCode($this->therapist->id, '71123456', 'AAAA9999'));
    $unknownPhone = $count(fn () => $this->matcher->matchCode($this->therapist->id, '71999999', (string) $patient->booking_code));
    $nothing = $count(fn () => $this->matcher->matchCode($this->therapist->id, '', ''));

    expect([$hit, $wrongCode, $unknownPhone, $nothing])->toBe([3, 3, 3, 3]);
});

// ─── Re-check at confirm and accept ────────────────────────────────────────

it('accepts only patients of this therapist, reachable from the phone and not soft deleted', function (): void {
    [$other] = availabilityScenario();
    $parent = createRequestPatient($this->therapist, '71 123 456');
    $child = createRequestDependent($this->therapist, $parent);
    $foreign = createRequestPatient($other, '71 123 457');
    $stranger = createRequestPatient($this->therapist, '71 777 777', 'Nour', 'Aziz');

    expect($this->matcher->isCandidate($this->therapist->id, '71123456', $parent->id))->toBeTrue()
        ->and($this->matcher->isCandidate($this->therapist->id, '71123456', $child->id))->toBeTrue()
        ->and($this->matcher->isCandidate($this->therapist->id, '71123457', $foreign->id))->toBeFalse()
        ->and($this->matcher->isCandidate($this->therapist->id, '71123456', $stranger->id))->toBeFalse();

    GuardianPatient::query()->update(['revoked_at' => now()]);
    $parent->delete();

    expect($this->matcher->isCandidate($this->therapist->id, '71123456', $child->id))->toBeFalse()
        ->and($this->matcher->isCandidate($this->therapist->id, '71123456', $parent->id))->toBeFalse();
});

it('masks the file name for the review screen', function (): void {
    $patient = createRequestPatient($this->therapist, '71 123 456', 'Ahmad', 'Nasser');

    expect($this->matcher->maskedName($patient->id))->toBe('Ah***d N.')
        ->and($this->matcher->maskedName(999999))->toBeNull();
});

it('is a pure read and writes nothing', function (): void {
    $parent = createRequestPatient($this->therapist, '71 123 456');
    createRequestDependent($this->therapist, $parent);
    $before = [Patient::query()->withTrashed()->count(), User::query()->count(), GuardianPatient::query()->count()];

    $this->matcher->matchCode($this->therapist->id, '71123456', (string) $parent->booking_code);
    $this->matcher->isCandidate($this->therapist->id, '71123456', $parent->id);

    expect([Patient::query()->withTrashed()->count(), User::query()->count(), GuardianPatient::query()->count()])->toBe($before);
});

it('masks names without revealing short names', function (string $first, ?string $last, string $expected): void {
    expect(BookingNameMasker::mask($first, $last))->toBe($expected);
})->with([
    ['Ahmad', 'Nasser', 'Ah***d N.'],
    ['Ali', 'Haddad', 'A*** H.'],
    ['Li', null, 'L***'],
    ['', '', '***'],
    ['أحمد', 'ناصر', 'أح***د ن.'],
    ['  Sara  ', ' Aoun ', 'Sa***a A.'],
]);
