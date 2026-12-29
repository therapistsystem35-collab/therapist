<?php

declare(strict_types=1);

use App\Core\Support\RequestMemo;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('memoizes findForTherapist within the same request', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $service = app(PatientService::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $first = $service->findForTherapist((int) $patient->id, (int) $therapist->user_id);
    $second = $service->findForTherapist((int) $patient->id, (int) $therapist->user_id);

    expect($first)->not->toBeNull()
        ->and($second?->id)->toBe($first?->id);

    $patientSelects = collect(DB::getQueryLog())->filter(
        fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'from "patients"')
            || str_contains(strtolower((string) $query['query']), 'from patients'),
    );

    expect($patientSelects->count())->toBe(1);
});

it('memoizes findForPatient without listing every case', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);

    Injury::factory()->forPatient($patient)->count(3)->create();
    $target = Injury::factory()->forPatient($patient)->create(['title' => 'Memo Target']);

    $this->actingAs($user);
    $service = app(InjuryService::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $first = $service->findForPatient((int) $target->id, (int) $patient->user_id);
    $second = $service->findForPatient((int) $target->id, (int) $patient->user_id);

    expect($first)->not->toBeNull()
        ->and($second?->id)->toBe($first?->id)
        ->and($first?->title)->toBe('Memo Target');

    $listHydrates = collect(DB::getQueryLog())->filter(
        fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'from "injuries"')
            || str_contains(strtolower((string) $query['query']), 'from injuries'),
    );

    // one therapist-scoped find (memoized second call) plus its eager loads — not 3+ list hydrates
    expect($listHydrates->count())->toBeLessThan(5);

    RequestMemo::forget('unused');
});
