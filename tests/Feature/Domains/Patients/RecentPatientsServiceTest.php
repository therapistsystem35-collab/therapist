<?php

declare(strict_types=1);

use App\Domains\Patients\Repositories\RecentPatientsRepository;
use App\Domains\Patients\Services\RecentPatientsService;
use App\Domains\Users\Models\User;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;

function rpsSessionKey(int $therapistUserId): string
{
    return 'physio.recent_patients.'.$therapistUserId;
}

function rpsTherapist(): User
{
    return User::factory()->therapist()->create();
}

function rpsRecord(int $therapistUserId, int $patientId): void
{
    app(RecentPatientsService::class)->record($therapistUserId, $patientId);
}

/** @return list<int> */
function rpsListedIds(int $therapistUserId): array
{
    return array_map(
        static fn ($patient): int => $patient->id,
        app(RecentPatientsService::class)->list($therapistUserId),
    );
}

it('keeps the list newest first, deduped by patient id and trimmed to the configured limit', function (): void {
    expect(config('physio.recent_patients.limit'))->toBe(5);

    $therapist = rpsTherapist();
    $ids = collect(range(1, 6))->map(fn (): int => (int) makePatient((int) $therapist->id)->id)->all();

    foreach ($ids as $id) {
        rpsRecord((int) $therapist->id, $id);
    }

    // Six opened, limit 5: the oldest falls off.
    expect(session(rpsSessionKey((int) $therapist->id)))->toBe(array_reverse(array_slice($ids, 1)));

    // Re-opening one that is already listed moves it to the front without a duplicate.
    rpsRecord((int) $therapist->id, $ids[3]);

    expect(session(rpsSessionKey((int) $therapist->id)))->toBe([$ids[3], $ids[5], $ids[4], $ids[2], $ids[1]]);
});

it('honours a smaller configured limit', function (): void {
    config(['physio.recent_patients.limit' => 2]);
    $therapist = rpsTherapist();
    $a = makePatient((int) $therapist->id);
    $b = makePatient((int) $therapist->id);
    $c = makePatient((int) $therapist->id);

    foreach ([$a, $b, $c] as $patient) {
        rpsRecord((int) $therapist->id, (int) $patient->id);
    }

    expect(rpsListedIds((int) $therapist->id))->toBe([(int) $c->id, (int) $b->id]);
});

it('stores plain patient ids only, never encrypted tokens', function (): void {
    $therapist = rpsTherapist();
    $patient = makePatient((int) $therapist->id);

    rpsRecord((int) $therapist->id, (int) $patient->id);

    expect(session(rpsSessionKey((int) $therapist->id)))->toBe([(int) $patient->id]);
});

it('does not write the session when recording the patient already at the front', function (): void {
    $store = new class('test', new ArraySessionHandler(120)) extends Store
    {
        public int $puts = 0;

        public function put($key, $value = null)
        {
            $this->puts++;

            parent::put($key, $value);
        }
    };
    $service = new RecentPatientsService(app(RecentPatientsRepository::class), $store);

    $service->record(10, 5);
    $service->record(10, 5);
    $service->record(10, 5);

    expect($store->puts)->toBe(1)
        ->and($store->get(rpsSessionKey(10)))->toBe([5]);
});

it('scopes the session key to the therapist so lists never mix', function (): void {
    $first = rpsTherapist();
    $second = rpsTherapist();
    $firstPatient = makePatient((int) $first->id);
    $secondPatient = makePatient((int) $second->id);

    rpsRecord((int) $first->id, (int) $firstPatient->id);
    rpsRecord((int) $second->id, (int) $secondPatient->id);

    expect(rpsListedIds((int) $first->id))->toBe([(int) $firstPatient->id])
        ->and(rpsListedIds((int) $second->id))->toBe([(int) $secondPatient->id])
        ->and(session(rpsSessionKey((int) $first->id)))->toBe([(int) $firstPatient->id])
        ->and(session(rpsSessionKey((int) $second->id)))->toBe([(int) $secondPatient->id]);
});

it('returns the display data for each recent patient', function (): void {
    $therapist = rpsTherapist();
    $patient = makePatient((int) $therapist->id);
    $patient->user->forceFill(['first_name' => 'Rana', 'middle_name' => 'M', 'last_name' => 'Haddad'])->save();
    $patient->forceFill(['file_no' => 'F-0042'])->save();

    rpsRecord((int) $therapist->id, (int) $patient->id);

    $first = app(RecentPatientsService::class)->list((int) $therapist->id)[0];

    expect($first->id)->toBe((int) $patient->id)
        ->and($first->displayName)->toBe('Rana M Haddad')
        ->and($first->initials)->toBe('RH')
        ->and($first->fileNo)->toBe('F-0042');
});

it('drops soft deleted and other therapists\' patients and removes them from the session', function (): void {
    $therapist = rpsTherapist();
    $other = rpsTherapist();
    $kept = makePatient((int) $therapist->id);
    $unlinked = makePatient((int) $therapist->id);
    $foreign = makePatient((int) $other->id);
    $userDeleted = makePatient((int) $therapist->id);

    foreach ([$foreign, $userDeleted, $unlinked, $kept] as $patient) {
        rpsRecord((int) $therapist->id, (int) $patient->id);
    }

    $unlinked->delete();
    $userDeleted->user->delete();

    expect(rpsListedIds((int) $therapist->id))->toBe([(int) $kept->id])
        ->and(session(rpsSessionKey((int) $therapist->id)))->toBe([(int) $kept->id]);
});

it('keeps inactive patients the therapist can still open', function (): void {
    $therapist = rpsTherapist();
    $inactive = makePatient((int) $therapist->id);
    $inactive->forceFill(['is_active' => false])->save();

    rpsRecord((int) $therapist->id, (int) $inactive->id);

    expect(rpsListedIds((int) $therapist->id))->toBe([(int) $inactive->id]);
});

it('forgets the key when nothing in it can be opened any more', function (): void {
    $therapist = rpsTherapist();
    $patient = makePatient((int) $therapist->id);

    rpsRecord((int) $therapist->id, (int) $patient->id);
    $patient->delete();

    expect(rpsListedIds((int) $therapist->id))->toBe([])
        ->and(session()->has(rpsSessionKey((int) $therapist->id)))->toBeFalse();
});

it('ignores malformed session values', function (): void {
    $therapist = rpsTherapist();
    $patient = makePatient((int) $therapist->id);

    session([rpsSessionKey((int) $therapist->id) => ['abc', (int) $patient->id, -3, (int) $patient->id, null]]);

    expect(rpsListedIds((int) $therapist->id))->toBe([(int) $patient->id])
        ->and(session(rpsSessionKey((int) $therapist->id)))->toBe([(int) $patient->id]);

    session([rpsSessionKey((int) $therapist->id) => 'not-a-list']);

    expect(rpsListedIds((int) $therapist->id))->toBe([]);
});

it('loads the list with one query and no encrypted columns', function (): void {
    $therapist = rpsTherapist();
    foreach (range(1, 5) as $ignored) {
        rpsRecord((int) $therapist->id, (int) makePatient((int) $therapist->id)->id);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $listed = rpsListedIds((int) $therapist->id);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($listed)->toHaveCount(5)
        ->and($queries)->toHaveCount(1)
        ->and($queries[0]['query'])->not->toContain('address')
        ->and($queries[0]['query'])->not->toContain('"patients".*');
});

it('does nothing for a missing therapist or patient id', function (): void {
    rpsRecord(0, 5);
    rpsRecord(5, 0);

    expect(session()->all())->not->toHaveKey('physio')
        ->and(rpsListedIds(0))->toBe([]);
});
