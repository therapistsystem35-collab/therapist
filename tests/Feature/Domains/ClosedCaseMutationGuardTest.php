<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Interface\Services\IPainMapService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Models\PainPoint;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Exceptions\InvalidSessionStateException;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Actions\SaveFormEntryAnswerAction;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;

describe('Closed case domain mutation guard', function (): void {
    it('blocks session update on a closed case', function (): void {
        $case = Injury::factory()->closed()->create([
            'injury_date' => now()->subMonth(),
        ]);
        $session = WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $case->therapist_id,
            'session_date' => now()->subWeek()->format('Y-m-d'),
        ]);

        expect(fn () => app(ISessionService::class)->updateSession(
            $session,
            new UpdateSessionData(
                sessionDate: now()->format('Y-m-d'),
                durationMinutes: 45,
                painLevelBefore: 4,
                painLevelAfter: 2,
                progressionEvaluation: 'Stable',
                notes: 'Updated',
            ),
        ))->toThrow(InvalidSessionStateException::class, 'Cannot modify sessions on a closed case.');
    });

    it('blocks session delete on a closed case', function (): void {
        $case = Injury::factory()->closed()->create([
            'injury_date' => now()->subMonth(),
        ]);
        $session = WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $case->therapist_id,
            'session_date' => now()->subWeek()->format('Y-m-d'),
        ]);

        expect(fn () => app(ISessionService::class)->deleteSession($session))
            ->toThrow(InvalidSessionStateException::class, 'Cannot delete sessions on a closed case.');
    });

    it('blocks exercise mutations on a closed case', function (): void {
        $case = Injury::factory()->closed()->create([
            'injury_date' => now()->subMonth(),
        ]);
        $session = WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $case->therapist_id,
            'session_date' => now()->subWeek()->format('Y-m-d'),
        ]);
        $exercise = Exercise::query()->create([
            'name' => 'Closed-case guard squat',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'quadriceps',
            'body_area' => 'Knee',
            'difficulety_klevel' => 'beginner',
            'created_by' => $case->therapist_id,
        ]);

        expect(fn () => app(ISessionExerciseService::class)->add(new AddExerciseToSessionData(
            sessionId: (int) $session->id,
            exerciseId: (int) $exercise->id,
            sets: 3,
            reps: 10,
            weight: null,
            durationSeconds: null,
            equipment: null,
            notes: null,
        )))->toThrow(InvalidCaseStateException::class, 'Cannot modify exercises on a closed case.');

        $sessionExercise = SessionExercise::query()->create([
            'session_id' => $session->id,
            'exercise_id' => $exercise->id,
            'sets' => 3,
            'reps' => 10,
        ]);

        expect(fn () => app(ISessionExerciseService::class)->update(
            $sessionExercise,
            new AddExerciseToSessionData(
                sessionId: (int) $session->id,
                exerciseId: (int) $exercise->id,
                sets: 4,
                reps: 12,
                weight: null,
                durationSeconds: null,
                equipment: null,
                notes: null,
            ),
        ))->toThrow(InvalidCaseStateException::class);

        expect(fn () => app(ISessionExerciseService::class)->remove($sessionExercise))
            ->toThrow(InvalidCaseStateException::class);
    });

    it('blocks document upload and delete on a closed case', function (): void {
        $case = Injury::factory()->closed()->create([
            'injury_date' => now()->subMonth(),
        ]);

        expect(fn () => app(IInjuryDocumentService::class)->upload(new UploadInjuryDocumentData(
            injuryId: (int) $case->id,
            uploadedBy: (int) $case->therapist_id,
            filePath: 'cases/closed/doc.pdf',
            fileName: 'doc.pdf',
            fileType: 'application/pdf',
            category: null,
            fileSize: 512,
            formattedFileSize: '512 B',
            fileHash: hash('sha256', 'doc-content'),
        )))->toThrow(InvalidCaseStateException::class, 'Cannot modify documents on a closed case.');

        $document = InjuryDocument::query()->create([
            'injury_id' => $case->id,
            'uploaded_by' => $case->therapist_id,
            'file_path' => 'cases/closed/remove.pdf',
            'file_name' => 'remove.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 256,
            'formatted_file_size' => '256 B',
            'file_hash' => hash('sha256', 'remove-content'),
            'category' => null,
        ]);

        expect(fn () => app(IInjuryDocumentService::class)->delete($document))
            ->toThrow(InvalidCaseStateException::class, 'Cannot modify documents on a closed case.');
    });

    it('blocks a pain map save on a closed case', function (): void {
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'injury_date' => now()->subMonth(),
        ]);

        expect(fn () => app(IPainMapService::class)->save(new SavePainMapData(
            injuryId: (int) $case->id,
            therapistUserId: (int) $therapist->user_id,
            patientUserId: (int) $patient->user_id,
            points: [['x' => 0.5, 'y' => 0.5, 'severity' => 'mild']],
        )))->toThrow(PainMapCannotBeSavedException::class, 'Cannot modify the pain map on a closed case.');

        expect(PainPoint::query()->where('injury_id', $case->id)->count())->toBe(0);
    });

    it('blocks a physical exam system template answer save on a closed case', function (): void {
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'injury_date' => now()->subMonth(),
        ]);

        $template = Template::query()->create([
            'user_id' => null,
            'name' => PhysicalExamSystemTemplates::INSPECTION_PALPATION_NAME,
            'desc' => null,
            'type' => 'system',
            'applies_to_case' => true,
            'applies_to_session' => false,
            'is_default' => true,
            'is_active' => true,
        ]);
        $field = TemplateField::query()->create([
            'template_id' => $template->id,
            'label' => 'Inspection',
            'field_key' => 'inspection',
            'type' => 'textarea',
            'required' => false,
            'order_indx' => 1,
        ]);
        $entry = FormEntry::query()->create([
            'template_id' => $template->id,
            'injury_id' => $case->id,
            'patient_user_id' => $patient->user_id,
            'therapist_id' => $therapist->user_id,
            'assigned_at' => now(),
            'filled_at' => null,
        ]);

        $this->actingAs($therapist->user);

        expect(fn () => app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
            formEntryId: (int) $entry->id,
            templateFieldId: (int) $field->id,
            value: 'Swelling noted',
            therapistUserId: (int) $therapist->user_id,
        )))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'Cannot modify physical examination on a closed case.');
    });
});
