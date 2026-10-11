<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Export\ExportLogoHelper;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Exercises\DTO\ExerciseProgramDocument;
use App\Domains\Exercises\Interface\Services\IExerciseProgramService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Users\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Renders one session's exercise assignments as a patient-facing PDF.
 *
 * Ownership, case-of-patient and session-of-case are re-checked here from the
 * database; callers pass ids, never trusted models. Only the fields the
 * program needs reach the view: session notes, treatment notes and internal
 * ids are never passed in.
 */
class ExportExerciseProgramAction
{
    public const int MAX_EXERCISES = IExerciseProgramService::MAX_EXERCISES;

    public const string AUDIT_ACTION = 'physio.exercise_program_downloaded';

    /** 18 mm, shared with the view's @page margin. */
    public const float SIDE_MARGIN_PT = 51.0;

    private const float PAGE_NUMBER_FROM_BOTTOM_PT = 70.0;

    public function __construct(
        private readonly PhoneDisplayFormatter $phoneFormatter,
        private readonly AuditLogService $auditLogService,
        private readonly IExerciseProgramService $programService,
    ) {}

    public function execute(int $therapistUserId, int $patientId, int $caseId, int $sessionId): ExerciseProgramDocument
    {
        // The whole chain is checked from the database, not from caller input: this therapist's patient,
        // that patient's case, that case's session. Anything else is a 403.
        $patient = Patient::query()->with('user')
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->first();
        abort_if($patient === null || $therapistUserId <= 0, 403);

        $case = Injury::query()->whereKey($caseId)->where('user_id', $patient->user_id)->first();
        abort_if($case === null, 403);

        $session = WorkoutSession::query()->whereKey($sessionId)->where('injury_id', $case->id)->first();
        abort_if($session === null, 403);

        // Throws ExerciseProgramTooLargeException above the cap; the caller turns that into a message.
        $cards = $this->programService->cardsForSession($sessionId);

        $therapist = User::query()->with('therapistProfile.locations')->findOrFail($therapistUserId);
        $profile = $therapist->therapistProfile;
        $today = now($profile !== null ? TherapistTimezone::current($profile) : TherapistTimezone::DEFAULT);
        $clinic = $this->clinic($therapist);

        $pdf = Pdf::loadView('exports.exercise-program', [
            'logoDataUri' => ExportLogoHelper::logoDataUri(),
            'patientName' => (string) $patient->fullName(),
            'therapistName' => TherapistProfilePresenter::reminderDisplayName($therapist->therapistProfile, $therapist),
            'clinic' => $clinic,
            'sessionDate' => $this->formatDate($session->session_date),
            'generatedDate' => $this->formatDate($today),
            'exercises' => $cards,
        ])->setPaper('A4', 'portrait');

        $this->drawPageNumbers($pdf);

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
            ],
        );

        return new ExerciseProgramDocument(
            $pdf,
            'exercise-program-'.$patient->file_no.'-'.$today->format('Y-m-d').'.pdf',
        );
    }

    /**
     * "Page x of y" on every page. dompdf resolves CSS counter(pages) to 0
     * while laying out, so the number is drawn on the canvas after render.
     */
    private function drawPageNumbers(DomPdf $pdf): void
    {
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('Inter') ?: $metrics->getFont('DejaVu Sans');
        $size = 9.0;
        $pages = max(1, $canvas->get_page_count());
        $sample = 'Page '.$pages.' of '.$pages;
        $x = $canvas->get_width() - self::SIDE_MARGIN_PT - $metrics->getTextWidth($sample, $font, $size);

        $canvas->page_text($x, $canvas->get_height() - self::PAGE_NUMBER_FROM_BOTTOM_PT, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, $size, [0.42, 0.45, 0.5]);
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
