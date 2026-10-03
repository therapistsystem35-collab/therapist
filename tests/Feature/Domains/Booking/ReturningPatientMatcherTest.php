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

it('returns the phone owner file and guardian linked dependents with masked names', function (): void {
    $parent = createRequestPatient($this->therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($this->therapist, $parent, 'Lina', 'Nasser');

    $candidates = $this->matcher->candidatesFor($this->therapist->id, '71123456');

    expect($candidates)->toHaveCount(2)
        ->and($candidates[0]->patientId)->toBe($parent->id)
        ->and($candidates[0]->maskedName)->toBe('Ah***d N.')
        ->and($candidates[0]->isOwnFile)->toBeTrue()
        ->and($candidates[1]->patientId)->toBe($child->id)
        ->and($candidates[1]->maskedName)->toBe('Li***a N.')
        ->and($candidates[1]->isOwnFile)->toBeFalse();
});

it('returns nothing for a phone nobody owns', function (): void {
    createRequestPatient($this->therapist, '71 123 456');

    expect($this->matcher->candidatesFor($this->therapist->id, '71999999'))->toBe([])
        ->and($this->matcher->candidatesFor($this->therapist->id, ''))->toBe([]);
});

it('never returns or accepts patients of another therapist (edge 44)', function (): void {
    [$other] = availabilityScenario();
    $foreign = createRequestPatient($other, '71 123 456');

    expect($this->matcher->candidatesFor($this->therapist->id, '71123456'))->toBe([])
        ->and($this->matcher->isCandidate($this->therapist->id, '71123456', $foreign->id))->toBeFalse()
        ->and($this->matcher->isPlausible($this->therapist->id, '71123456', $foreign->id))->toBeFalse();
});

it('excludes soft deleted files from candidates but keeps them plausible', function (): void {
    $patient = createRequestPatient($this->therapist, '71 123 456');
    $patient->delete();

    expect($this->matcher->candidatesFor($this->therapist->id, '71123456'))->toBe([])
        ->and($this->matcher->isCandidate($this->therapist->id, '71123456', $patient->id))->toBeFalse()
        ->and($this->matcher->isPlausible($this->therapist->id, '71123456', $patient->id))->toBeTrue();
});

it('drops a dependent once the guardian link is revoked, for candidate and plausible alike', function (): void {
    $parent = createRequestPatient($this->therapist, '71 123 456');
    $child = createRequestDependent($this->therapist, $parent);
    GuardianPatient::query()->update(['revoked_at' => now()]);

    expect($this->matcher->isCandidate($this->therapist->id, '71123456', $child->id))->toBeFalse()
        ->and($this->matcher->isPlausible($this->therapist->id, '71123456', $child->id))->toBeFalse()
        ->and(array_map(fn ($c) => $c->patientId, $this->matcher->candidatesFor($this->therapist->id, '71123456')))->toBe([$parent->id]);
});

it('does not reach another phone owner file', function (): void {
    createRequestPatient($this->therapist, '71 123 456');
    $stranger = createRequestPatient($this->therapist, '71 777 777', 'Nour', 'Aziz');

    expect($this->matcher->isCandidate($this->therapist->id, '71123456', $stranger->id))->toBeFalse();
});

it('is a pure read and writes nothing', function (): void {
    $parent = createRequestPatient($this->therapist, '71 123 456');
    createRequestDependent($this->therapist, $parent);
    $before = [Patient::query()->withTrashed()->count(), User::query()->count(), GuardianPatient::query()->count()];

    $this->matcher->candidatesFor($this->therapist->id, '71123456');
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
