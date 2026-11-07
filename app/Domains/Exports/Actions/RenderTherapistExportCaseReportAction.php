<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Core\Export\PrintText;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Users\Enums\Gender;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Renders a single case report PDF (case details + all of that case's sessions and per-session
 * exercises) for the bulk therapist export job, as bytes (resources/js/print/TherapistExportCaseReport.tsx),
 * in English.
 *
 * Runs inside a queued job with no request/session context, so $generatedBy
 * must always be supplied by the caller — this action never calls auth().
 * Assumes $case is already eager-loaded with workoutSessions.sessionExercises.exercise,
 * formEntries.template, formEntries.answers.templateField, lifestyles, psychologicalRecords.
 */
final class RenderTherapistExportCaseReportAction
{
    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
        private readonly PhoneDisplayFormatter $phoneFormatter,
    ) {}

    public function execute(Injury $case, string $generatedBy): string
    {
        $patient = $case->patient;
        $user = $patient?->user;
        $phone = $this->phoneFormatter->format($user?->phone);
        $physical = PhysicalExamSystemTemplates::summarize($case->formEntries);
        $text = static fn (mixed $value): ?string => PrintText::text($value);

        return $this->pdfRenderer->render('therapist-export-case-report', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'generatedAt' => now()->format('M d, Y'),
            'generatedBy' => $generatedBy,
            'footerGeneratedAt' => now()->format('M d, Y \a\t H:i'),
            'patient' => [
                'name' => trim(implode(' ', array_filter([$user?->first_name, $user?->middle_name, $user?->last_name]))),
                'fileNo' => $text($patient?->file_no),
                'age' => $user?->date_of_birth ? Carbon::parse($user->date_of_birth)->age : null,
                'gender' => Gender::tryFromLoose($user?->gender)?->value,
                'phone' => $phone !== '' ? $phone : null,
            ],
            'case' => [
                'title' => $text($case->title),
                'status' => ucfirst(str_replace('_', ' ', (string) $case->status)),
                'statusTone' => match ($case->status) {
                    'active' => 'success',
                    'on_hold' => 'warning',
                    default => 'neutral',
                },
                'bodyArea' => $text($case->body_area),
                'severity' => CaseSeverity::tryFromLoose($case->severity)?->label(),
                'start' => PrintText::date($case->injury_date),
                'closed' => PrintText::date($case->end_date),
                'type' => $text($case->injury_type),
                'cause' => $text($case->cause),
                'diagnosis' => $text($case->diagnose),
                'referral' => [
                    'by' => $text($patient?->reffered_by),
                    'date' => PrintText::date($patient?->referred_date),
                    'complaint' => $text($patient?->note),
                    'medicalHistory' => $text($patient?->pmh),
                    'healthStatus' => $text($patient?->general_health_status),
                    'medication' => $text($patient?->referral_medication),
                ],
                'activities' => [
                    'personal' => $text($case->activities_personal),
                    'work' => $text($case->activities_work),
                    'devices' => $text($case->activities_devices),
                ],
                'notes' => $text($case->notes),
                'discharge' => $case->status === 'closed' ? $text($case->discharge_summary) : null,
            ],
            'sessions' => $case->workoutSessions->sortBy('session_date')->values()->map(static fn ($session): array => [
                'date' => PrintText::date($session->session_date),
                'durationMinutes' => $session->duration_minutes ? (int) $session->duration_minutes : null,
                'progression' => $text($session->progression_evaluation),
                'notes' => $text($session->notes !== null ? Str::limit($session->notes, 120) : null),
                'exercises' => $session->sessionExercises->map(static fn ($row): array => [
                    'name' => $text($row->exercise?->name),
                    'sets' => $row->sets !== null ? (string) $row->sets : null,
                    'reps' => $row->reps !== null ? (string) $row->reps : null,
                    'notes' => $text($row->notes),
                ])->values()->all(),
            ])->all(),
            'painPoints' => $case->painPoints->map(static fn ($point): array => [
                'x' => number_format((float) $point->x * 100, 1).'%',
                'y' => number_format((float) $point->y * 100, 1).'%',
                'severity' => ucfirst((string) $point->severity),
            ])->values()->all(),
            'physical' => $physical['has_any_data'] ? [
                'painLevel' => isset($physical['pain_level']) ? $text($physical['pain_level']) : null,
                'inspection' => $text($physical['inspection'] ?? null),
                'palpation' => $text($physical['palpation'] ?? null),
                'medications' => $text($physical['medications_for_problem'] ?? null),
                'functionalLimits' => $text($physical['functional_limitations'] ?? null),
            ] : null,
            'lifestyle' => $case->lifestyles->map(static fn ($row): array => [
                'activity' => $text($row->physical_activities_level),
                'work' => $text($row->work_type),
                'sleep' => $text($row->sleep_quality),
                'diet' => $text($row->diet_quality),
                'smoking' => $text($row->smoking),
                'alcohol' => $text($row->alcohol),
                'notes' => $text($row->notes),
            ])->values()->all(),
            'psychological' => $case->psychologicalRecords->map(static fn ($row): array => [
                'stress' => $row->stress_level !== null ? (string) $row->stress_level : null,
                'motivation' => $row->motivation_level !== null ? (string) $row->motivation_level : null,
                'barriers' => $text($row->mental_barriers),
                'compliance' => $text($row->compliance_level),
                'notes' => $text($row->notes),
            ])->values()->all(),
        ], 'en');
    }
}
