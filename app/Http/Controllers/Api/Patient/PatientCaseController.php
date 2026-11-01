<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\PatientPortal\Support\PortalCaseDetailLimits;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\PainProgressionService;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Patient case detail (Filament Patient/Pages/CaseDetail).
 */
final class PatientCaseController
{
    public function show(Request $request, string $injury, PatientPortalService $portal, PatientPortalRepository $patients, TransactionService $transactions, PainProgressionService $pain): JsonResponse
    {
        $viewer = $this->viewer($request);
        [$record, $relationship] = $this->authorizedCase($portal, $patients, $viewer, EncryptedId::decode($injury));
        $loaded = $portal->findInjuryForPortalCaseDetail((int) $record->id);
        $relationship = $portal->findPatientForPortalDetail((int) $relationship->id);

        $sessions = $loaded->workoutSessions->sortBy([['session_date', 'desc'], ['id', 'desc']])->values();
        $total = (int) ($loaded->workout_sessions_count ?? $sessions->count());
        $dates = $sessions
            ->map(static fn (WorkoutSession $session): ?string => $session->session_date?->format('Y-m-d'))
            ->filter()
            ->unique()
            ->values();
        $paid = $dates->isEmpty() || (int) $relationship->therapist_id <= 0
            ? []
            : $transactions->sessionPaymentPaidFlagsByDates((int) $relationship->therapist_id, (int) $relationship->id, $dates->all());

        $therapist = $relationship->therapist;
        $therapistName = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));
        $active = $loaded->status === 'active';
        $latest = $sessions->first();

        return response()->json([
            'data' => [
                'case' => [
                    'title' => $loaded->title ?: 'Untitled case',
                    'pageTitle' => $loaded->title ?: 'Case',
                    'status' => $active ? 'active' : 'closed',
                    'subtitle' => $active
                        ? 'Active since '.($loaded->injury_date?->format('M d, Y') ?? '—')
                        : 'Closed '.($loaded->end_date?->format('M d, Y') ?? '—'),
                ],
                'therapist' => [
                    'name' => $therapistName !== '' ? $therapistName : 'Therapist',
                    'encryptedPatientId' => EncryptedId::encode((int) $relationship->id),
                ],
                'totalSessions' => $total,
                'shownSessions' => $sessions->count(),
                'capped' => $total > PortalCaseDetailLimits::MAX_SESSIONS,
                'latestSession' => $latest?->session_date?->format('M j, Y') ?? 'No sessions yet',
                'sessions' => $sessions->map(function (WorkoutSession $session, int $index) use ($paid, $total): array {
                    $dateKey = $session->session_date?->format('Y-m-d');
                    $after = $session->pain_level_after;
                    $names = $session->sessionExercises
                        ->map(static fn ($row): ?string => $row->exercise?->name)
                        ->filter()
                        ->values();

                    return [
                        'encryptedId' => EncryptedId::encode((int) $session->id),
                        'ordinal' => (int) ($session->getAttribute('case_ordinal') ?? ($total - $index)),
                        'date' => $session->session_date?->format('M d, Y') ?? '—',
                        'durationMinutes' => $session->duration_minutes,
                        'exercises' => $names->all(),
                        'paid' => $dateKey !== null && (bool) ($paid[$dateKey] ?? false),
                        'painDot' => match (true) {
                            $after === null => 'neutral',
                            $after >= 7 => 'red',
                            $after >= 4 => 'amber',
                            default => 'green',
                        },
                        'viewPath' => '/patient-dashboard/view/session/'.rawurlencode(EncryptedId::encode((int) $session->id)),
                    ];
                })->all(),
                'pain' => $pain->buildChartPayload($loaded->workoutSessions),
            ],
        ]);
    }

    public function exercises(Request $request, string $injury, string $session, PatientPortalService $portal, PatientPortalRepository $patients): JsonResponse
    {
        $viewer = $this->viewer($request);
        [$record] = $this->authorizedCase($portal, $patients, $viewer, EncryptedId::decode($injury));
        $loaded = $portal->findInjuryForPortalCaseDetail((int) $record->id);
        $sessionId = EncryptedId::decode($session);

        $belongs = $loaded->workoutSessions->contains(static fn (WorkoutSession $row): bool => (int) $row->id === $sessionId);
        abort_unless($belongs, 404);

        $found = $portal->findSessionForPortalExercisesModal($sessionId, (int) $record->id);
        abort_unless($found instanceof WorkoutSession, 404);

        return response()->json([
            'data' => [
                'date' => $found->session_date?->format('M d, Y') ?? '',
                'notes' => filled($found->notes) ? (string) $found->notes : null,
                'feedback' => filled($found->feedback) ? (string) $found->feedback : null,
                'treatment' => filled($found->treatment) ? (string) $found->treatment : null,
                'exercises' => $found->sessionExercises->map(function ($row): array {
                    $exercise = $row->exercise;
                    $video = filled($exercise?->video_url) ? trim((string) $exercise->video_url) : null;

                    return [
                        'name' => $exercise?->name ?: 'Exercise',
                        'sets' => $row->sets,
                        'reps' => $row->reps,
                        'durationSeconds' => $row->duration_seconds,
                        'weight' => $row->weight === null ? null : rtrim(rtrim(number_format((float) $row->weight, 1, '.', ''), '0'), '.'),
                        'equipment' => filled($row->eequipment) ? (string) $row->eequipment : null,
                        'notes' => filled($row->notes) ? (string) $row->notes : null,
                        'videoUrl' => $video,
                        'documents' => ($exercise?->documents ?? collect())->map(fn ($document): array => [
                            'id' => EncryptedId::encode((int) $document->id),
                            'name' => filled($document->file_name) ? (string) $document->file_name : ($document->isImage() ? 'Image' : 'Document'),
                            'isImage' => (bool) $document->isImage(),
                        ])->all(),
                    ];
                })->all(),
            ],
        ]);
    }

    public function documentUrl(Request $request, string $injury, string $document, ExerciseDocumentService $documents, PatientPortalService $portal, PatientPortalRepository $patients): JsonResponse
    {
        $viewer = $this->viewer($request);
        [$record, $relationship] = $this->authorizedCase($portal, $patients, $viewer, EncryptedId::decode($injury));
        $validated = $request->validate(['download' => ['required', 'boolean']]);

        try {
            $url = $documents->temporaryUrlForPatient(
                documentId: EncryptedId::decode($document),
                authenticatedUserId: (int) $viewer->id,
                patientId: (int) $relationship->id,
                injuryId: (int) $record->id,
                download: (bool) $validated['download'],
            );
        } catch (InvalidArgumentException $exception) {
            abort(str_contains($exception->getMessage(), 'not authorized') ? 403 : 404);
        }

        return response()->json(['data' => ['url' => $url]]);
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        return $user;
    }

    /**
     * @return array{0: Injury, 1: Patient}
     */
    private function authorizedCase(PatientPortalService $portal, PatientPortalRepository $patients, User $viewer, int $injuryId): array
    {
        $injury = $portal->findInjuryById($injuryId);
        abort_unless($injury instanceof Injury, 404);

        $patient = $portal->findPatientForInjuryRelationship((int) $injury->user_id, (int) $injury->therapist_id);
        abort_unless($patient instanceof Patient, 404);
        abort_unless($patients->userOwnsPatient((int) $viewer->id, (int) $patient->id), 403);
        abort_unless($patient->reports_access_status === PatientReportsAccessStatus::Approved, 403);

        return [$injury, $patient];
    }
}
