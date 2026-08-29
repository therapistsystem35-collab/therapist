<?php

declare(strict_types=1);

use App\Console\Commands\EncryptExistingPatientData;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;

it('stores session notes encrypted in the database', function (): void {
    $plaintext = 'Patient tolerated exercises well with mild discomfort.';
    $session = WorkoutSession::factory()->create(['notes' => $plaintext]);

    expect($session->fresh()->notes)->toBe($plaintext);

    assertRawColumnEncrypted('workout_sessions', (int) $session->id, 'notes', $plaintext);
});

it('stores progression_evaluation encrypted in the database', function (): void {
    $plaintext = 'Steady improvement in shoulder mobility.';
    $session = WorkoutSession::factory()->create(['progression_evaluation' => $plaintext]);

    expect($session->fresh()->progression_evaluation)->toBe($plaintext);

    assertRawColumnEncrypted('workout_sessions', (int) $session->id, 'progression_evaluation', $plaintext);
});

it('stores feedback encrypted in the database', function (): void {
    $plaintext = 'Patient reported less stiffness after the session.';
    $session = WorkoutSession::factory()->create(['feedback' => $plaintext]);

    expect($session->fresh()->feedback)->toBe($plaintext);

    assertRawColumnEncrypted('workout_sessions', (int) $session->id, 'feedback', $plaintext);
});

it('stores treatment encrypted in the database', function (): void {
    $plaintext = 'Soft tissue mobilization and isometric strengthening.';
    $session = WorkoutSession::factory()->create(['treatment' => $plaintext]);

    expect($session->fresh()->treatment)->toBe($plaintext);

    assertRawColumnEncrypted('workout_sessions', (int) $session->id, 'treatment', $plaintext);
});

it('leaves pain_level_before and pain_level_after as plaintext integers', function (): void {
    $session = WorkoutSession::factory()->create([
        'pain_level_before' => 7,
        'pain_level_after' => 4,
    ]);

    expect($session->fresh()->pain_level_before)->toBe(7)
        ->and($session->fresh()->pain_level_after)->toBe(4);

    $raw = DB::table('workout_sessions')->where('id', $session->id)->first();

    expect($raw->pain_level_before)->toBe(7)
        ->and($raw->pain_level_after)->toBe(4);
});

it('encrypts existing plaintext progression_evaluation without double-encrypting', function (): void {
    $session = WorkoutSession::factory()->create();
    $sessionId = (int) $session->id;
    $plaintext = 'Shoulder abduction improved by 15 degrees.';

    DB::table('workout_sessions')->where('id', $sessionId)->update(['progression_evaluation' => $plaintext]);

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    expect(WorkoutSession::query()->findOrFail($sessionId)->progression_evaluation)->toBe($plaintext);
    assertRawColumnEncrypted('workout_sessions', $sessionId, 'progression_evaluation', $plaintext);

    $alreadyEncryptedRaw = DB::table('workout_sessions')->where('id', $sessionId)->value('progression_evaluation');

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    expect(WorkoutSession::query()->findOrFail($sessionId)->progression_evaluation)->toBe($plaintext)
        ->and(DB::table('workout_sessions')->where('id', $sessionId)->value('progression_evaluation'))->toBe($alreadyEncryptedRaw);
});

it('encrypts existing plaintext session notes without double-encrypting', function (): void {
    $session = WorkoutSession::factory()->create();
    $sessionId = (int) $session->id;
    $plaintext = 'Increased resistance on final set.';

    DB::table('workout_sessions')->where('id', $sessionId)->update(['notes' => $plaintext]);

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    expect(WorkoutSession::query()->findOrFail($sessionId)->notes)->toBe($plaintext);
    assertRawColumnEncrypted('workout_sessions', $sessionId, 'notes', $plaintext);

    $alreadyEncryptedRaw = DB::table('workout_sessions')->where('id', $sessionId)->value('notes');

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    expect(WorkoutSession::query()->findOrFail($sessionId)->notes)->toBe($plaintext)
        ->and(DB::table('workout_sessions')->where('id', $sessionId)->value('notes'))->toBe($alreadyEncryptedRaw);
});
