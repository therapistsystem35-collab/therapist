<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Actions\DeleteSessionAction;
use App\Domains\Sessions\Models\SessionDocument;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\Facades\Storage;

it('deletes session document objects before deleting the session', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $injury = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'status' => 'active',
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $path = 'sessions/'.$therapist->user_id.'/'.$session->id.'/notes.pdf';
    Storage::disk('r2')->put($path, 'session-document', 'private');

    $document = SessionDocument::query()->create([
        'session_id' => $session->id,
        'uploaded_by' => $therapist->user_id,
        'file_url' => $path,
        'file_type' => 'pdf',
    ]);

    app(DeleteSessionAction::class)->execute((int) $session->id);

    expect(WorkoutSession::query()->find($session->id))->toBeNull()
        ->and(SessionDocument::query()->find($document->id))->toBeNull();
    Storage::disk('r2')->assertMissing($path);
});
