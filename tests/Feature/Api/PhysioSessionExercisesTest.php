<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function exerciseTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

/** @return array{0: User, 1: Injury, 2: WorkoutSession, 3: string, 4: SessionExercise} */
function exerciseFixture(): array
{
    $owner = exerciseTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create(['injury_date' => now()->subMonth()->toDateString()]);
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $owner->id]);
    $logged = SessionExercise::factory()->create(['session_id' => $session->id, 'sets' => 3, 'reps' => 10]);
    $url = '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id))
        .'/cases/'.rawurlencode(EncryptedId::encode((int) $case->id))
        .'/sessions/'.rawurlencode(EncryptedId::encode((int) $session->id));

    return [$owner, $case, $session, $url, $logged];
}

function exerciseRowUrl(string $sessionUrl, SessionExercise $logged): string
{
    return $sessionUrl.'/exercises/'.rawurlencode(EncryptedId::encode((int) $logged->id));
}

it('lists every dose field of a session exercise with its encrypted id', function (): void {
    [$owner, , , $url, $logged] = exerciseFixture();
    $logged->forceFill([
        'weight' => 12.5, 'duration_seconds' => 45, 'times_per_day' => 2, 'days_per_week' => 5,
        'side' => 'left', 'eequipment' => 'Band', 'notes' => 'Slow',
    ])->save();

    $response = $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.exercises.0.body_area', 'Lower Back')
        ->assertJsonPath('data.exercises.0.sets', 3)
        ->assertJsonPath('data.exercises.0.reps', 10)
        ->assertJsonPath('data.exercises.0.weight', 12.5)
        ->assertJsonPath('data.exercises.0.duration_seconds', 45)
        ->assertJsonPath('data.exercises.0.times_per_day', 2)
        ->assertJsonPath('data.exercises.0.days_per_week', 5)
        ->assertJsonPath('data.exercises.0.side', 'left')
        ->assertJsonPath('data.exercises.0.equipment', 'Band')
        ->assertJsonPath('data.exercises.0.notes', 'Slow');
    expect(EncryptedId::decode((string) $response->json('data.exercises.0.id')))->toBe((int) $logged->id);
    expect(EncryptedId::decode((string) $response->json('data.exercises.0.exercise_id')))->toBe((int) $logged->exercise_id);
});

it('updates a session exercise with the full dose', function (): void {
    [$owner, , , $url, $logged] = exerciseFixture();
    $this->actingAs($owner);

    $this->putJson(exerciseRowUrl($url, $logged), [
        'sets' => 4,
        'reps' => 12,
        'weight' => 7.5,
        'duration_seconds' => 30,
        'times_per_day' => 3,
        'days_per_week' => 6,
        'side' => 'each_side',
        'equipment' => 'Dumbbell',
        'notes' => 'Controlled tempo',
        'session_id' => 999999,
    ])->assertOk()->assertJsonPath('data.updated', true);

    $fresh = $logged->fresh();
    expect($fresh->sets)->toBe(4)
        ->and($fresh->reps)->toBe(12)
        ->and($fresh->weight)->toBe(7.5)
        ->and($fresh->duration_seconds)->toBe(30)
        ->and($fresh->times_per_day)->toBe(3)
        ->and($fresh->days_per_week)->toBe(6)
        ->and($fresh->side->value)->toBe('each_side')
        ->and($fresh->eequipment)->toBe('Dumbbell')
        ->and($fresh->notes)->toBe('Controlled tempo')
        ->and($fresh->session_id)->toBe($logged->session_id)
        ->and($fresh->exercise_id)->toBe($logged->exercise_id);
});

it('can switch the exercise on update and refuses a duplicate', function (): void {
    [$owner, , $session, $url, $logged] = exerciseFixture();
    $ownedExerciseId = static fn (): int => (int) Exercise::query()->create([
        'user_id' => $owner->id, 'name' => fake()->unique()->words(3, true), 'desc' => null, 'instructions' => null,
        'target_munscle' => 'glutes', 'body_area' => 'lower_back', 'difficulety_klevel' => 'beginner',
        'equipment_needed' => null, 'is_active' => true, 'is_default' => false,
    ])->id;
    $other = SessionExercise::factory()->create(['session_id' => $session->id, 'exercise_id' => $ownedExerciseId()]);
    $this->actingAs($owner);

    $this->putJson(exerciseRowUrl($url, $logged), ['exercise_id' => EncryptedId::encode((int) $other->exercise_id)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['exercise_id']);

    $free = $ownedExerciseId();
    $this->putJson(exerciseRowUrl($url, $logged), ['exercise_id' => EncryptedId::encode($free)])->assertOk();
    expect($logged->fresh()->exercise_id)->toBe($free);
});

it('validates the dose on update', function (): void {
    [$owner, , , $url, $logged] = exerciseFixture();

    $this->actingAs($owner)->putJson(exerciseRowUrl($url, $logged), [
        'sets' => 21,
        'reps' => 0,
        'weight' => 1001,
        'duration_seconds' => 86401,
        'times_per_day' => 11,
        'days_per_week' => 8,
        'side' => 'upside',
        'equipment' => str_repeat('a', 256),
        'notes' => str_repeat('a', 1001),
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'sets', 'reps', 'weight', 'duration_seconds',
        'times_per_day', 'days_per_week', 'side',
        'equipment', 'notes',
    ]);
});

it('deletes a session exercise', function (): void {
    [$owner, , , $url, $logged] = exerciseFixture();

    $this->deleteJson(exerciseRowUrl($url, $logged))->assertUnauthorized();
    $this->actingAs($owner)->deleteJson(exerciseRowUrl($url, $logged))
        ->assertOk()->assertJsonPath('data.deleted', true);

    expect(SessionExercise::query()->find($logged->id))->toBeNull();
});

it('refuses another therapist and an exercise of another session', function (): void {
    [$owner, $case, , $url, $logged] = exerciseFixture();
    $otherSession = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $owner->id]);
    $foreign = SessionExercise::factory()->create(['session_id' => $otherSession->id]);

    $this->actingAs(exerciseTherapist());
    $this->putJson(exerciseRowUrl($url, $logged), ['sets' => 9])->assertForbidden();
    $this->deleteJson(exerciseRowUrl($url, $logged))->assertForbidden();

    $this->actingAs($owner);
    $this->putJson(exerciseRowUrl($url, $foreign), ['sets' => 9])->assertNotFound();
    $this->deleteJson(exerciseRowUrl($url, $foreign))->assertNotFound();
    $this->deleteJson($url.'/exercises/not-an-id')->assertNotFound();

    expect($logged->fresh()->sets)->toBe(3)
        ->and(SessionExercise::query()->find($foreign->id))->not->toBeNull();
});

it('refuses exercise writes on a closed case', function (): void {
    [$owner, $case, , $url, $logged] = exerciseFixture();
    $case->forceFill(['status' => 'closed', 'end_date' => now()->toDateString()])->save();
    $this->actingAs($owner);

    $this->putJson(exerciseRowUrl($url, $logged), ['sets' => 9])
        ->assertUnprocessable()->assertJsonValidationErrors(['case']);
    $this->deleteJson(exerciseRowUrl($url, $logged))
        ->assertUnprocessable()->assertJsonValidationErrors(['case']);

    expect($logged->fresh()->sets)->toBe(3);
});

it('only accepts exercises the therapist may assign', function (): void {
    [$owner, , , $url] = exerciseFixture();
    $other = exerciseTherapist();
    $foreign = Exercise::factory()->create(['is_default' => false, 'user_id' => $other->id, 'is_active' => true]);
    $inactive = Exercise::factory()->create(['is_default' => true, 'user_id' => null, 'is_active' => false]);
    $default = Exercise::factory()->create(['is_default' => true, 'user_id' => null, 'is_active' => true]);
    $own = Exercise::factory()->create(['is_default' => false, 'user_id' => $owner->id, 'is_active' => true]);
    $this->actingAs($owner);
    $payload = static fn (Exercise $exercise): array => ['exercise_id' => EncryptedId::encode((int) $exercise->id), 'sets' => 3];

    foreach ([$foreign, $inactive] as $bad) {
        $this->postJson($url.'/exercises', $payload($bad))->assertUnprocessable()->assertJsonValidationErrors(['exercise_id']);
    }
    $this->postJson($url.'/exercises', ['exercise_id' => (string) $foreign->id, 'sets' => 3])
        ->assertUnprocessable()->assertJsonValidationErrors(['exercise_id']);

    $logged = SessionExercise::factory()->create(['session_id' => WorkoutSession::query()->latest('id')->value('id')]);
    foreach ([$foreign, $inactive] as $bad) {
        $this->putJson(exerciseRowUrl($url, $logged), $payload($bad))->assertUnprocessable()->assertJsonValidationErrors(['exercise_id']);
    }

    $this->postJson($url.'/exercises', $payload($default))->assertCreated();
    $this->postJson($url.'/exercises', $payload($own))->assertCreated();
});
