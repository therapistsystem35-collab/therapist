<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Core\Export\PrintText;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\IcfChartPrint;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Enums\Gender;
use Carbon\Carbon;

/**
 * Render one ICF chart as PDF bytes (resources/js/print/IcfChartReport.tsx), in English like the case report: the
 * patient and case, the six boxes as the WHO diagram lays them out, then every item with its qualifier, and the
 * notes. When the case has an earlier chart, the qualifier changes since the first one follow.
 *
 * Authorization is the caller's responsibility: the therapist owns the patient, the case and the chart.
 */
final class ExportIcfChartAction
{
    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    public function execute(Patient $patient, Injury $case, IcfChart $chart): string
    {
        $patient->loadMissing('user');
        $case->loadMissing('therapist');
        $user = $patient->user;
        $therapist = $case->therapist;

        $first = $case->icfCharts()->orderBy('chart_date')->orderBy('id')->first();
        $compare = $first !== null && $first->id !== $chart->id && $first->chart_date->lte($chart->chart_date) ? $first : null;

        return $this->pdfRenderer->render('icf-chart', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'generatedAt' => now()->format('M d, Y'),
            'generatedBy' => $therapist === null ? '—' : ($therapist->fullName() ?: ((string) $therapist->email ?: '—')),
            'footerGeneratedAt' => now()->format('M d, Y \a\t H:i'),
            'patient' => [
                'name' => trim(implode(' ', array_filter([$user?->first_name, $user?->middle_name, $user?->last_name]))),
                'fileNo' => PrintText::text($patient->file_no),
                'age' => $user?->date_of_birth ? Carbon::parse($user->date_of_birth)->age : null,
                'gender' => Gender::tryFromLoose($user?->gender)?->value,
            ],
            'caseTitle' => PrintText::text($case->title),
            'chart' => IcfChartPrint::chart($chart),
            'comparedWith' => $compare !== null ? $compare->chart_date->format('M d, Y') : null,
            'changes' => $compare !== null ? IcfChartPrint::changes($compare, $chart) : [],
        ], 'en');
    }
}
