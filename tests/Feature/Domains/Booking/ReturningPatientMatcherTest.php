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

it('matches by phone first, then the account code: own file and active dependents, first names only', function (): void {
    $parent = createRequestPatient($this->therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($this->therapist, $parent, 'Lina', 'Nasser');
    $code = bookingCodeFor($parent);

    $match = $this->matcher->matchAccount($this->therapist->id, '71123456', $code);

    expect($match['accountId'])->toBe((int) $parent->user_id)
        ->and($match['files'])->toBe([['id' => $parent->id, 'firstName' => 'Ahmad'], ['id' => $child->id, 'firstName' => 'Lina']])
        ->and(json_encode($match))->not->toContain('Nasser')->not->toContain($code)
        ->and($match['fingerprint'])->toBe(app(App\Domains\Patients\Services\AccountBookingCodeService::class)->fingerprint($parent->user->booking_code_hash));
});

it('trims, ignores letter case, spaces and dashes, and reads Arabic digits', function (string $typed): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $service = app(App\Domains\Patients\Services\AccountBookingCodeService::class);
    $patient->user->forceFill(['booking_code_hash' => $service->hash('A7K4M9QD'), 'booking_code_encrypted' => 'A7K4M9QD'])->save();

    expect($this->matcher->matchAccount($this->therapist->id, '71123456', $typed)['accountId'] ?? null)->toBe((int) $patient->user_id);
})->with(['A7K4M9QD', '  a7k4m9qd ', 'A7K4 M9QD', 'a7k4-m9qd', 'A٧K٤M٩QD']);

it('never matches the file number, a part of the code or a longer string', function (): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $patient->forceFill(['file_no' => 'P-0042'])->save();
    $service = app(App\Domains\Patients\Services\AccountBookingCodeService::class);
    $patient->user->forceFill(['booking_code_hash' => $service->hash('A7K4M9QD'), 'booking_code_encrypted' => 'A7K4M9QD'])->save();

    expect($this->matcher->matchAccount($this->therapist->id, '71123456', 'P-0042'))->toBeNull()
        ->and($this->matcher->matchAccount($this->therapist->id, '71123456', '42'))->toBeNull()
        ->and($this->matcher->matchAccount($this->therapist->id, '71123456', 'A7K4M9'))->toBeNull()
        ->and($this->matcher->matchAccount($this->therapist->id, '71123456', 'A7K4M9QDX'))->toBeNull()
        ->and($this->matcher->matchAccount($this->therapist->id, '71123456', '%'))->toBeNull();
});

it('returns null for every reason a file does not match (edges 44, 48, 49)', function (string $case): void {
    [$other] = availabilityScenario();
    $mine = createRequestPatient($this->therapist, '71 123 456');
    $foreign = createRequestPatient($other, '71 222 222');
    $stranger = createRequestPatient($this->therapist, '71 777 777', 'Nour', 'Aziz');
    $deleted = createRequestPatient($this->therapist, '71 333 333');
    $deleted->delete();
    $inactive = createRequestPatient($this->therapist, '71 444 444');
    $child = createRequestDependent($this->therapist, $mine);
    GuardianPatient::query()->update(['revoked_at' => now()]);
    $own = bookingCodeFor($mine);
    $strangerCode = bookingCodeFor($stranger);
    $foreignCode = bookingCodeFor($foreign);
    $deletedCode = bookingCodeFor($deleted);

    // A patient account that was never activated has no code, so nothing can match it.
    expect($inactive->user->fresh()->booking_code_hash)->toBeNull();

    [$phone, $code] = match ($case) {
        'wrong code' => ['71123456', 'AAAA9999'],
        'the file number' => ['71123456', $mine->file_no],
        'unknown phone' => ['71999999', $own],
        'empty phone' => ['', $own],
        'empty code' => ['71123456', ''],
        'another therapist file' => ['71222222', $foreignCode],
        'code of another account on this phone' => ['71123456', $strangerCode],
        'not activated, no code' => ['71444444', 'AAAA9999'],
        'soft deleted file' => ['71333333', $deletedCode],
        'revoked guardian link only' => ['71123456', $own],
    };

    // The revoked dependent is no longer reachable, but the own file is: the last case matches only the own file.
    $result = $this->matcher->matchAccount($this->therapist->id, $phone, $code);

    if ($case === 'revoked guardian link only') {
        expect(array_column($result['files'], 'id'))->toBe([$mine->id])->not->toContain($child->id);

        return;
    }

    expect($result)->toBeNull();
})->with(['wrong code', 'the file number', 'unknown phone', 'empty phone', 'empty code', 'another therapist file', 'code of another account on this phone', 'not activated, no code', 'soft deleted file', 'revoked guardian link only']);

it('does not match a phone with no file at this therapist even with the right code', function (): void {
    [$other] = availabilityScenario();
    $foreign = createRequestPatient($other, '71 222 222');

    expect($this->matcher->matchAccount($this->therapist->id, '71222222', bookingCodeFor($foreign)))->toBeNull();
});

it('does the same work whether the code matches or not', function (): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $code = bookingCodeFor($patient);
    $count = function (Closure $match): int {
        Illuminate\Support\Facades\DB::flushQueryLog();
        Illuminate\Support\Facades\DB::enableQueryLog();
        $match();

        return count(Illuminate\Support\Facades\DB::getQueryLog());
    };

    $hit = $count(fn () => $this->matcher->matchAccount($this->therapist->id, '71123456', $code));
    $wrongCode = $count(fn () => $this->matcher->matchAccount($this->therapist->id, '71123456', 'AAAA9999'));
    $unknownPhone = $count(fn () => $this->matcher->matchAccount($this->therapist->id, '71999999', $code));
    $nothing = $count(fn () => $this->matcher->matchAccount($this->therapist->id, '', ''));

    expect($hit)->toBeGreaterThan(0)
        ->and([$wrongCode, $unknownPhone, $nothing])->toBe([$hit, $hit, $hit]);
});

// ─── Re-check at the choice screen and at submit ───────────────────────────

it('verifies at submit: own or dependent id, never a foreign id, a revoked link or a changed code', function (): void {
    [$other] = availabilityScenario();
    $parent = createRequestPatient($this->therapist, '71 123 456');
    $child = createRequestDependent($this->therapist, $parent);
    $foreign = createRequestPatient($other, '71 222 222');
    $stranger = createRequestPatient($this->therapist, '71 777 777', 'Nour', 'Aziz');
    $service = app(App\Domains\Patients\Services\AccountBookingCodeService::class);
    bookingCodeFor($parent);
    $fp = $service->fingerprint($parent->user->fresh()->booking_code_hash);
    $verify = fn (?int $id) => $this->matcher->verifyAtSubmit($this->therapist->id, '71123456', $fp, $id);

    expect($verify($parent->id))->toBe($parent->id)
        ->and($verify($child->id))->toBe($child->id)
        ->and($verify($foreign->id))->toBeNull()
        ->and($verify($stranger->id))->toBeNull()
        ->and($verify(null))->toBeNull(); // two reachable files: an id is required

    GuardianPatient::query()->update(['revoked_at' => now()]);

    expect($verify($child->id))->toBeNull()
        ->and($verify(null))->toBe($parent->id); // one reachable file left

    app(App\Domains\Patients\Services\AccountBookingCodeService::class)->regenerate($parent->user->fresh());

    expect($verify($parent->id))->toBeNull()
        ->and($this->matcher->verifyAtSubmit($this->therapist->id, '71999999', $fp, $parent->id))->toBeNull();
});

it('lists the reachable first names: own file first, soft deleted and revoked excluded', function (): void {
    $parent = createRequestPatient($this->therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($this->therapist, $parent, 'Lina', 'Nasser');
    $gone = createRequestDependent($this->therapist, $parent, 'Omar', 'Nasser');
    $gone->delete();

    expect($this->matcher->reachableFirstNames($this->therapist->id, '71123456'))
        ->toBe([['id' => $parent->id, 'firstName' => 'Ahmad'], ['id' => $child->id, 'firstName' => 'Lina']])
        ->and($this->matcher->reachableFirstNames($this->therapist->id, '71999999'))->toBe([]);

    GuardianPatient::query()->update(['revoked_at' => now()]);

    expect(array_column($this->matcher->reachableFirstNames($this->therapist->id, '71123456'), 'id'))->toBe([$parent->id]);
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

    $this->matcher->matchAccount($this->therapist->id, '71123456', bookingCodeFor($parent));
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
