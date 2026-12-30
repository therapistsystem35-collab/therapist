<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Core\Export\PrintText;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Exports\Support\CaseReportExportLimits;
use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\IcfChartPrint;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Enums\Gender;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Render a single case report as PDF bytes (resources/js/print/CaseReport.tsx), in English.
 *
 * The report mirrors the therapist case detail page: case info, sessions, assigned templates and,
 * when the case has one, its latest ICF chart (with the qualifier changes since the first chart). The legacy $sections argument is accepted for route compatibility but no
 * longer controls extra patient-level content.
 *
 * Authorization is the caller's responsibility. This action assumes the
 * therapist owns both the patient and the case.
 */
class ExportCaseReportAction
{
    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
        private readonly PhoneDisplayFormatter $phoneFormatter,
    ) {}

    /**
     * @param  array<int, string>  $sections
     */
    public function execute(Patient $patient, Injury $case, array $sections): string
    {
        $patient->loadMissing('user');

        $case->load([
            'workoutSessions' => static function ($query): void {
                $query->orderBy('session_date')
                    ->orderBy('id')
                    ->limit(CaseReportExportLimits::MAX_SESSIONS);
            },
            'formEntries' => static function ($query): void {
                $query->with(['template', 'answers.templateField'])
                    ->limit(CaseReportExportLimits::MAX_FORM_ENTRIES);
            },
            'therapist',
            'icfCharts' => static function ($query): void {
                $query->orderBy('chart_date')->orderBy('id');
            },
        ]);

        $user = $patient->user;
        $therapist = $case->therapist;
        $phone = $this->phoneFormatter->format($user?->phone);

        return $this->pdfRenderer->render('case-report', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'generatedAt' => now()->format('M d, Y'),
            'generatedBy' => ($therapist?->fullName() ?? '') ?: ($therapist?->email ?? '—'),
            'footerGeneratedAt' => now()->format('M d, Y \a\t H:i'),
            'therapistEmail' => PrintText::text($therapist?->email),
            'patient' => [
                'name' => trim(implode(' ', array_filter([$user?->first_name, $user?->middle_name, $user?->last_name]))),
                'fileNo' => PrintText::text($patient->file_no),
                'age' => $user?->date_of_birth ? Carbon::parse($user->date_of_birth)->age : null,
                'gender' => Gender::tryFromLoose($user?->gender)?->value,
                'phone' => $phone !== '' ? $phone : null,
            ],
            'case' => [
                'title' => PrintText::text($case->title),
                'status' => CaseStatus::labelFor($case->status),
                'statusTone' => CaseStatus::toneFor($case->status),
                'start' => PrintText::date($case->injury_date),
                'end' => PrintText::date($case->end_date),
            ],
            'info' => [
                'bodyArea' => PrintText::text($case->body_area),
                'severity' => CaseSeverity::tryFromLoose($case->severity)?->value,
                'type' => PrintText::text($case->injury_type),
                'cause' => PrintText::text($case->cause),
                'diagnosis' => PrintText::text($case->diagnose),
                'referredBy' => PrintText::text($patient->reffered_by),
                'referralDate' => PrintText::date($patient->referred_date),
                'complaint' => PrintText::text($patient->note),
                'medicalHistory' => PrintText::text($patient->pmh),
                'healthStatus' => PrintText::text($patient->general_health_status),
                'activities' => [
                    'personal' => PrintText::text($case->activities_personal),
                    'work' => PrintText::text($case->activities_work),
                    'devices' => PrintText::text($case->activities_devices),
                ],
                'notes' => PrintText::text($case->notes),
                'discharge' => PrintText::text($case->discharge_summary),
            ],
            'sessions' => $case->workoutSessions->sortBy('session_date')->values()
                ->map(static fn (WorkoutSession $session, int $index): array => [
                    'number' => (int) ($session->case_ordinal ?? $index + 1),
                    'date' => PrintText::date($session->session_date),
                    'durationMinutes' => $session->duration_minutes ? (int) $session->duration_minutes : null,
                    'painBefore' => $session->pain_level_before !== null ? (int) $session->pain_level_before : null,
                    'painAfter' => $session->pain_level_after !== null ? (int) $session->pain_level_after : null,
                    'progression' => PrintText::text($session->progression_evaluation !== null ? Str::limit($session->progression_evaluation, 40) : null),
                    'notes' => PrintText::text($session->notes !== null ? Str::limit($session->notes, 40) : null),
                ])->all(),
            'templates' => $case->formEntries
                ->filter(static fn ($entry): bool => $entry->isActive())
                ->sortBy(static fn ($entry): array => [
                    $entry->filled_at === null ? 1 : 0,
                    $entry->filled_at?->timestamp ?? $entry->assigned_at?->timestamp ?? 0,
                ])
                ->values()
                ->map(static fn ($entry): array => [
                    'name' => PrintText::text($entry->template?->name),
                    'filledAt' => $entry->filled_at?->format('M d, Y g:i A'),
                ])->all(),
            'icf' => $this->icf($case),
        ], 'en');
    }

    /**
     * The latest ICF chart, and the changes since the first one when there are two or more; null without a chart.
     *
     * @return array{chart: array<string, mixed>, comparedWith: string|null, changes: list<array<string, mixed>>}|null
     */
    private function icf(Injury $case): ?array
    {
        /** @var IcfChart|null $latest */
        $latest = $case->icfCharts->last();
        /** @var IcfChart|null $first */
        $first = $case->icfCharts->first();
        if ($latest === null || $first === null) {
            return null;
        }
        $compare = $first->id !== $latest->id ? $first : null;

        return [
            'chart' => IcfChartPrint::chart($latest),
            'comparedWith' => $compare?->chart_date->format('M d, Y'),
            'changes' => $compare !== null ? IcfChartPrint::changes($compare, $latest) : [],
        ];
    }
}
