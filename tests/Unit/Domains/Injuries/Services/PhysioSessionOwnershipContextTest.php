<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\PhysioSessionOwnershipContext;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('resolves session ownership once per request for nested island mounts', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
    ]);

    $this->actingAs($user);
    $context = app(PhysioSessionOwnershipContext::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $first = $context->resolve((int) $patient->id, (int) $case->id, (int) $session->id, (int) $user->id);
    $queriesAfterFirst = count(DB::getQueryLog());

    $second = $context->resolve((int) $patient->id, (int) $case->id, (int) $session->id, (int) $user->id);
    $queriesAfterSecond = count(DB::getQueryLog());

    expect($first->sessionId())->toBe((int) $session->id)
        ->and($second->sessionId())->toBe((int) $first->sessionId())
        ->and($second)->toBe($first)
        ->and($queriesAfterFirst)->toBeGreaterThan(0)
        // Second resolve must be a pure RequestMemo hit — no extra SQL.
        ->and($queriesAfterSecond)->toBe($queriesAfterFirst);
});
