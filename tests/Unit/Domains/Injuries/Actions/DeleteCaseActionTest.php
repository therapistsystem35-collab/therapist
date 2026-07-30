<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Sessions\Models\SessionDocument;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\Facades\Storage;

it('deletes injury and session document objects before deleting a case', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $injury = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $injuryPath = 'injuries/'.$therapist->user_id.'/'.$injury->id.'/case.pdf';
    $sessionPath = 'sessions/'.$therapist->user_id.'/'.$session->id.'/case.pdf';
    Storage::disk('r2')->put($injuryPath, 'injury-object', 'private');
    Storage::disk('r2')->put($sessionPath, 'session-object', 'private');

    $injuryDocument = InjuryDocument::query()->create([
        'injury_id' => $injury->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $injuryPath,
        'file_name' => 'case.pdf',
        'file_type' => 'pdf',
    ]);
    $sessionDocument = SessionDocument::query()->create([
        'session_id' => $session->id,
        'uploaded_by' => $therapist->user_id,
        'file_url' => $sessionPath,
        'file_type' => 'pdf',
    ]);

    app(DeleteCaseAction::class)->execute((int) $injury->id);

    expect(Injury::query()->find($injury->id))->toBeNull()
        ->and(InjuryDocument::query()->find($injuryDocument->id))->toBeNull()
        ->and(SessionDocument::query()->find($sessionDocument->id))->toBeNull();
    Storage::disk('r2')->assertMissing($injuryPath);
    Storage::disk('r2')->assertMissing($sessionPath);
});
