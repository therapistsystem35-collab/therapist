<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Export\ExportLogoHelper;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Exercises\DTO\ExerciseProgramDocument;
use App\Domains\Exercises\Enums\ExerciseProgramScope;
use App\Domains\Exercises\Services\ExerciseProgramService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Renders one session's exercise assignments as a patient-facing PDF
 * (resources/js/print/ExerciseProgram.tsx), in English.
 *
 * Ownership, case-of-patient and session-of-case are re-checked here from the
 * database; callers pass ids, never trusted models. Only the fields the
 * program needs reach the view: session notes, treatment notes and internal
 * ids are never sent to the template.
 */
class ExportExerciseProgramAction
{
    public const int MAX_EXERCISES = ExerciseProgramService::MAX_EXERCISES;

    public const string AUDIT_ACTION = 'physio.exercise_program_downloaded';

    public function __construct(
        private readonly PhoneDisplayFormatter $phoneFormatter,
        private readonly AuditLogService $auditLogService,
        private readonly ExerciseProgramService $programService,
        private readonly PdfRenderer $pdfRenderer,
        private readonly PhysioCaseSessionGuard $guard,
    ) {}

    public function execute(
        int $therapistUserId,
        int $patientId,
        int $caseId,
        int $sessionId,
        ExerciseProgramScope $scope = ExerciseProgramScope::All,
    ): ExerciseProgramDocument {
        // The whole chain is checked from the database, not from caller input: this therapist's patient,
        // that patient's case opened by this therapist, that case's session. Anything else is a 403.
        $this->guard->authorizePatientOwnership($patientId, $therapistUserId);
        $patient = Patient::query()->with('user')->findOrFail($patientId);
        $this->guard->authorizeCaseOwnership($caseId, (int) $patient->user_id, $therapistUserId);
        $this->guard->authorizeSessionBelongsToCase($sessionId, $caseId);
        $session = WorkoutSession::query()->findOrFail($sessionId);

        // Throws ExerciseProgramTooLargeException above the cap; the caller turns that into a message.
        $cards = $this->programService->cardsForSession($sessionId, $scope);

        $therapist = User::query()->with('therapistProfile.locations')->findOrFail($therapistUserId);
        $profile = $therapist->therapistProfile;
        $today = now($profile !== null ? TherapistTimezone::current($profile) : TherapistTimezone::DEFAULT);
        $clinic = $this->clinic($therapist);

        $therapistName = TherapistProfilePresenter::reminderDisplayName($therapist->therapistProfile, $therapist);
        $patientName = (string) $patient->fullName();
        $generatedDate = $this->formatDate($today);
        $contactLine = trim($therapistName).($clinic['phone'] !== '' ? ' · '.$clinic['phone'] : '');

        $contents = $this->pdfRenderer->render('exercise-program', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'therapistName' => $therapistName,
            'clinic' => $clinic,
            'patientName' => $patientName,
            'sessionDate' => $this->formatDate($session->session_date),
            'footer' => [
                'contact' => __('print.exercise_program.footer_contact', ['contact' => $contactLine], 'en'),
                'address' => $clinic['address'],
                'confidential' => __('print.exercise_program.footer_confidential', ['name' => $patientName, 'date' => $generatedDate], 'en'),
                'pageOf' => __('print.exercise_program.page_of', [], 'en'),
            ],
            'exercises' => array_map(static fn (array $card): array => [
                ...$card,
                'media' => $card['media'] === null ? null : [
                    'isStrip' => $card['media']->isStrip,
                    'frames' => $card['media']->frames,
                ],
            ], $cards),
        ], 'en');

        $this->auditLogService->log(
            self::AUDIT_ACTION,
            $patient,
            $therapistUserId,
            [],
            [
                'patient_id' => $patientId,
                'case_id' => $caseId,
                'session_id' => $sessionId,
                'exercise_count' => count($cards),
                'scope' => $scope->value,
            ],
        );

        return new ExerciseProgramDocument(
            $contents,
            'exercise-program-'.$patient->file_no.'-'.$today->format('Y-m-d').'.pdf',
        );
    }

    /**
     * True when the assignment carries any of sets, reps, weight, duration, times per day, days per week or side.
     */
    public static function hasDose(SessionExercise $assignment): bool
    {
        return $assignment->sets !== null
            || $assignment->reps !== null
            || ($assignment->weight !== null && (float) $assignment->weight > 0.0)
            || ($assignment->duration_seconds !== null && $assignment->duration_seconds > 0)
            || $assignment->times_per_day !== null
            || $assignment->days_per_week !== null
            || $assignment->side !== null;
    }

    private function formatDate(CarbonInterface|string|null $date): string
    {
        return $date === null ? '' : Carbon::parse($date)->format('M j, Y');
    }

    /**
     * Default clinic location (name, address, phone), then the profile clinic
     * address, then the therapist's own phone.
     *
     * @return array{name: string, phone: string, address: string}
     */
    private function clinic(User $therapist): array
    {
        $profile = $therapist->therapistProfile;
        $location = $profile === null
            ? null
            : TherapistLocation::query()
                ->where('therapist_profile_id', $profile->id)
                ->where('is_default', true)
                ->first();

        $clean = static fn (?string $part): string => trim((string) preg_replace('/\s+/', ' ', (string) $part));

        if ($location instanceof TherapistLocation) {
            return [
                'name' => $clean($location->name),
                'phone' => $clean($this->phoneFormatter->format($location->phone) ?: $this->phoneFormatter->format($therapist->phone)),
                'address' => $clean($location->address),
            ];
        }

        return [
            'name' => '',
            'phone' => $clean($this->phoneFormatter->format($therapist->phone)),
            'address' => $clean($profile?->clinic_address),
        ];
    }
}
