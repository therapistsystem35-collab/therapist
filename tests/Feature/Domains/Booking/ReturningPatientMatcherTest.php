<?php

declare(strict_types=1);

use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Support\BookingNameMasker;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';

beforeEach(function (): void {
    config()->set('booking.phone_hash_key', 'test-booking-phone-hash-key');
    $this->matcher = app(IReturningPatientMatcher::class);
    [$this->therapist] = availabilityScenario();
});

// ─── File match (spec 7.2 step 4) ──────────────────────────────────────────

it('matches the phone owner own file and a guardian linked dependent by file number', function (): void {
    $parent = createRequestPatient($this->therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($this->therapist, $parent, 'Lina', 'Nasser');

    expect($this->matcher->matchFile($this->therapist->id, '71123456', $parent->file_no))->toBe($parent->id)
        ->and($this->matcher->matchFile($this->therapist->id, '71123456', $child->file_no))->toBe($child->id);
});

it('trims, ignores letter case and makes the P- prefix optional', function (string $typed): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $patient->forceFill(['file_no' => 'P-0042'])->save();

    expect($this->matcher->matchFile($this->therapist->id, '71123456', $typed))->toBe($patient->id);
})->with(['P-0042', '  p-0042 ', '42', '0042', 'P42', 'p 42', 'P-42']);

it('matches a file number the therapist typed in another shape exactly, ignoring case', function (): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $patient->forceFill(['file_no' => 'DEMO-A007'])->save();

    expect($this->matcher->matchFile($this->therapist->id, '71123456', 'demo-a007'))->toBe($patient->id)
        ->and($this->matcher->matchFile($this->therapist->id, '71123456', 'A007'))->toBeNull()
        ->and($this->matcher->matchFile($this->therapist->id, '71123456', '7'))->toBeNull();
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

    [$phone, $file] = match ($case) {
        'wrong file number' => ['71123456', 'P-99999999'],
        'unknown phone' => ['71999999', $mine->file_no],
        'empty phone' => ['', $mine->file_no],
        'empty file number' => ['71123456', ''],
        'another therapist file' => ['71222222', $foreign->file_no],
        'file not reachable from the phone' => ['71123456', $stranger->file_no],
        'soft deleted file' => ['71333333', $deleted->file_no],
        'revoked guardian link' => ['71123456', $child->file_no],
    };

    expect($this->matcher->matchFile($this->therapist->id, $phone, $file))->toBeNull();
})->with(['wrong file number', 'unknown phone', 'empty phone', 'empty file number', 'another therapist file', 'file not reachable from the phone', 'soft deleted file', 'revoked guardian link']);

it('runs the same three queries whether the file matches or not', function (): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $count = function (Closure $match): int {
        Illuminate\Support\Facades\DB::flushQueryLog();
        Illuminate\Support\Facades\DB::enableQueryLog();
        $match();

        return count(Illuminate\Support\Facades\DB::getQueryLog());
    };

    $hit = $count(fn () => $this->matcher->matchFile($this->therapist->id, '71123456', $patient->file_no));
    $wrongNumber = $count(fn () => $this->matcher->matchFile($this->therapist->id, '71123456', 'P-1'));
    $unknownPhone = $count(fn () => $this->matcher->matchFile($this->therapist->id, '71999999', $patient->file_no));
    $nothing = $count(fn () => $this->matcher->matchFile($this->therapist->id, '', ''));

    expect([$hit, $wrongNumber, $unknownPhone, $nothing])->toBe([3, 3, 3, 3]);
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

    $this->matcher->matchFile($this->therapist->id, '71123456', $parent->file_no);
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
