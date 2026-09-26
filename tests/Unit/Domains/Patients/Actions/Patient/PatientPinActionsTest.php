<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\PinPatientAction;
use App\Domains\Patients\Actions\Patient\ReorderPinnedPatientsAction;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Actions\Patient\UnpinPatientAction;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\DTO\Patient\PinPatientData;
use App\Domains\Patients\DTO\Patient\ReorderPinnedPatientsData;
use App\Domains\Patients\DTO\Patient\UnpinPatientData;
use App\Domains\Patients\Exceptions\InvalidPinnedPatientOrderException;
use App\Domains\Patients\Exceptions\PatientPinLimitExceededException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Support\PatientPinOrder;
use App\Domains\Users\Models\User;

it('pins a patient and assigns the next position', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $result = app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $patient->id,
        therapistUserId: (int) $therapist->user_id,
    ));

    expect($result->is_pinned)->toBeTrue()
        ->and($result->pinned_position)->toBe(1);
});

it('rejects pinning beyond the max of 10', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    for ($i = 1; $i <= PatientPinOrder::MAX_PINNED; $i++) {
        $patient = makePatient($therapistUserId);
        app(PinPatientAction::class)->execute(new PinPatientData(
            patientId: (int) $patient->id,
            therapistUserId: $therapistUserId,
        ));
    }

    $extra = makePatient($therapistUserId);

    expect(fn () => app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $extra->id,
        therapistUserId: $therapistUserId,
    )))->toThrow(PatientPinLimitExceededException::class);
});

it('unpins and recompacts remaining positions', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    $first = makePatient($therapistUserId);
    $second = makePatient($therapistUserId);
    $third = makePatient($therapistUserId);

    foreach ([$first, $second, $third] as $patient) {
        app(PinPatientAction::class)->execute(new PinPatientData(
            patientId: (int) $patient->id,
            therapistUserId: $therapistUserId,
        ));
    }

    app(UnpinPatientAction::class)->execute(new UnpinPatientData(
        patientId: (int) $first->id,
        therapistUserId: $therapistUserId,
    ));

    expect($first->fresh()->is_pinned)->toBeFalse()
        ->and($first->fresh()->pinned_position)->toBeNull()
        ->and($second->fresh()->pinned_position)->toBe(1)
        ->and($third->fresh()->pinned_position)->toBe(2);
});

it('reorders pinned patients', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    $a = makePatient($therapistUserId);
    $b = makePatient($therapistUserId);
    $c = makePatient($therapistUserId);

    foreach ([$a, $b, $c] as $patient) {
        app(PinPatientAction::class)->execute(new PinPatientData(
            patientId: (int) $patient->id,
            therapistUserId: $therapistUserId,
        ));
    }

    app(ReorderPinnedPatientsAction::class)->execute(new ReorderPinnedPatientsData(
        therapistUserId: $therapistUserId,
        orderedPatientIds: [(int) $c->id, (int) $a->id, (int) $b->id],
    ));

    expect($c->fresh()->pinned_position)->toBe(1)
        ->and($a->fresh()->pinned_position)->toBe(2)
        ->and($b->fresh()->pinned_position)->toBe(3);
});

it('rejects reorder when ids do not match the pinned set', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    $a = makePatient($therapistUserId);
    $b = makePatient($therapistUserId);
    app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $a->id,
        therapistUserId: $therapistUserId,
    ));
    app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $b->id,
        therapistUserId: $therapistUserId,
    ));

    $other = makePatient($therapistUserId);

    expect(fn () => app(ReorderPinnedPatientsAction::class)->execute(new ReorderPinnedPatientsData(
        therapistUserId: $therapistUserId,
        orderedPatientIds: [(int) $a->id, (int) $other->id],
    )))->toThrow(InvalidPinnedPatientOrderException::class);
});

it('orders pinned patients first on the default list and ignores pin order when filtered', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    $unpinned = makePatient($therapistUserId);
    $pinnedLater = makePatient($therapistUserId);
    $pinnedFirst = makePatient($therapistUserId);

    app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $pinnedLater->id,
        therapistUserId: $therapistUserId,
    ));
    app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $pinnedFirst->id,
        therapistUserId: $therapistUserId,
    ));
    app(ReorderPinnedPatientsAction::class)->execute(new ReorderPinnedPatientsData(
        therapistUserId: $therapistUserId,
        orderedPatientIds: [(int) $pinnedFirst->id, (int) $pinnedLater->id],
    ));

    $repo = app(PhysioPatientListRepository::class);

    $defaultPage = $repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData, 20);
    $defaultIds = collect($defaultPage->items())->pluck('id')->all();

    expect($defaultIds[0])->toBe((int) $pinnedFirst->id)
        ->and($defaultIds[1])->toBe((int) $pinnedLater->id)
        ->and($defaultIds)->toContain((int) $unpinned->id);

    $filteredPage = $repo->listForTherapist(
        $therapistUserId,
        new PhysioPatientListFilterData(practiceTypeFilter: 'clinic'),
        20,
    );
    $filteredIds = collect($filteredPage->items())->pluck('id')->all();

    expect($filteredIds)->toBe(collect($filteredIds)->sort()->values()->all());
});

it('clears pin on deactivate and recompacts siblings', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    $keep = makePatient($therapistUserId);
    $drop = makePatient($therapistUserId);

    app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $keep->id,
        therapistUserId: $therapistUserId,
    ));
    app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $drop->id,
        therapistUserId: $therapistUserId,
    ));

    app(PatientService::class)->deactivatePatient((int) $drop->id, $therapistUserId);

    $drop->refresh();
    $keep->refresh();

    expect((bool) $drop->is_pinned)->toBeFalse()
        ->and($drop->pinned_position)->toBeNull()
        ->and((bool) $keep->is_pinned)->toBeTrue()
        ->and($keep->pinned_position)->toBe(1);
});

it('recompacts pins after unlinking a pinned patient', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;
    $actor = User::query()->findOrFail($therapistUserId);

    $keep = makePatient($therapistUserId);
    $drop = makePatient($therapistUserId);

    app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $keep->id,
        therapistUserId: $therapistUserId,
    ));
    app(PinPatientAction::class)->execute(new PinPatientData(
        patientId: (int) $drop->id,
        therapistUserId: $therapistUserId,
    ));

    app(UnlinkPatientFromTherapistAction::class)->execute((int) $drop->id, (int) $actor->id);

    expect(Patient::withTrashed()->find($drop->id)?->trashed())->toBeTrue()
        ->and($keep->fresh()->pinned_position)->toBe(1)
        ->and(PatientPinOrder::countForTherapist($therapistUserId))->toBe(1);
});
