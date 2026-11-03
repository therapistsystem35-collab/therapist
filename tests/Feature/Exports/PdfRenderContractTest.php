<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsPdfAction;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exports\Actions\RenderTherapistExportCaseReportAction;
use App\Domains\Finance\Actions\ExportIncomeStatementAction;
use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| PDF render contract (R5, Track F)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.2, F.1, F.3).
|
| Each export, run through its action with one fixed seed, returns a PDF whose
| page count (pdfinfo) and key strings (pdftotext) match tests/Fixtures/pdf.
| Needs poppler-utils (in the app image and the CI feature job).
|
| Report mode: today's PHP-rendered PDFs must keep matching, page count exact.
| Arabic strings are recorded but not checked yet: today they go through
| ArabicTextShaper in visual order, so pdftotext cannot read them back, and the
| patient-record and patient-case-report views print them as "??????". Track F
| makes it strict: page count within ±1, Arabic strings found, the PHP PDF
| package removed.
|
| PDF_TEXT_DUMP=1 also writes each export's text to storage/app/pdf-text/.
|
*/

require_once dirname(__DIR__, 2).'/Support/Fixtures.php';

/**
 * @return array{therapist: User, patient: Patient, case: Injury, session: WorkoutSession}
 */
function pdfContractSeed(): array
{
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Maya',
        'middle_name' => null,
        'last_name' => 'Haddad',
        'phone' => '+96170123456',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    TherapistLocation::query()->create([
        'therapist_profile_id' => $profile->id,
        'name' => 'Haddad Physio Clinic',
        'address' => 'Hamra Street, Beirut',
        'phone' => '+96171555555',
        'is_default' => true,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'features' => [
            'automation_enabled' => true,
            'analytics_exports_enabled' => true,
            'analytics_metrics' => SubscriptionPlanFeatureCatalog::analyticsMetricKeys(),
        ],
    ]);
    Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Rana',
        'middle_name' => 'علي',
        'last_name' => 'Saleh',
        'phone' => '+96171123456',
    ]);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);

    $case = Injury::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'title' => 'Left knee rehabilitation',
        'body_area' => 'Knee',
        'severity' => 'moderate',
        'injury_type' => 'Acute',
        'cause' => 'Football tackle',
        'diagnose' => 'التواء في الركبة اليسرى',
        'notes' => 'Quadriceps weakness after the sprain',
        'discharge_summary' => null,
        'status' => 'open',
        'injury_date' => Carbon::parse('2026-07-01'),
    ]);

    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
        'session_date' => Carbon::parse('2026-07-20'),
        'duration_minutes' => 45,
        'pain_level_before' => 6,
        'pain_level_after' => 3,
        'progression_evaluation' => 'Improving steadily',
        'notes' => 'Tolerated the loading well',
        'treatment' => 'Manual therapy and taping',
        'feedback' => 'Patient feels more stable',
    ]);

    $exercise = Exercise::query()->create([
        'user_id' => $therapist->id,
        'name' => 'Wall squat hold',
        'desc' => 'Slide down the wall to a comfortable depth and hold.',
        'instructions' => 'Keep the knees over the toes.',
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);
    SessionExercise::query()->create(['session_id' => $session->id, 'exercise_id' => $exercise->id]);

    return compact('therapist', 'patient', 'case', 'session');
}

/**
 * Export name => [renders the PDF bytes, candidate Latin key strings, Arabic strings].
 *
 * @return array<string, array{Closure(array): string, list<string>, list<string>}>
 */
function pdfContractExports(): array
{
    return [
        'analytics-report' => [
            static fn (array $seed): string => app(ExportPhysioAnalyticsPdfAction::class)->execute(
                new AnalyticsFilterData((int) $seed['therapist']->id, Carbon::parse('2026-07-01')->startOfDay(), Carbon::parse('2026-07-31')->endOfDay()),
                'Maya Haddad',
                'custom',
                '2026-07-01',
                '2026-07-31',
            )->contents,
            ['Analytics Report', 'Maya Haddad', 'APPOINTMENTS BY STATUS', 'CASES OPENED VS CLOSED', 'CASE COMPLETION RATE'],
            [],
        ],
        'income-statement-report' => [
            static fn (array $seed): string => app(ExportIncomeStatementAction::class)->execute(
                new IncomeStatementData(
                    totalRevenue: 4200.0,
                    totalExpenses: 1500.0,
                    netProfit: 2700.0,
                    marginPercent: 64.3,
                    expenseBreakdown: [
                        ['category' => 'Clinic rent', 'total' => 1000.0],
                        ['category' => 'إيجار المعدات', 'total' => 500.0],
                    ],
                    series: [
                        ['label' => 'Jul 2026', 'income' => 4200.0, 'expense' => 1500.0],
                    ],
                ),
                Carbon::parse('2026-07-01'),
                Carbon::parse('2026-07-31'),
                'Maya Haddad',
                'USD',
            )->output(),
            ['Income Statement', 'Maya Haddad', 'Clinic rent', 'EXPENSE BREAKDOWN', '$4,200.00'],
            ['إيجار المعدات'],
        ],
        'case-report' => [
            static fn (array $seed): string => app(ExportCaseReportAction::class)
                ->execute($seed['patient']->fresh(), $seed['case']->fresh(), ['cases'])->output(),
            ['Left knee rehabilitation', 'Rana', 'Saleh', 'Football tackle', 'Tolerated the loading well'],
            ['التواء في الركبة اليسرى', 'علي'],
        ],
        'patient-case-report' => [
            static fn (array $seed): string => app(RenderPatientCaseReportAction::class)
                ->execute($seed['case']->fresh())->output(),
            ['Left knee rehabilitation', 'Rana', 'Saleh', 'Maya Haddad'],
            ['التواء في الركبة اليسرى'],
        ],
        'therapist-export-case-report' => [
            static fn (array $seed): string => app(RenderTherapistExportCaseReportAction::class)
                ->execute($seed['case']->fresh(), 'Maya Haddad')->output(),
            ['Left knee rehabilitation', 'Rana', 'Saleh', 'Maya Haddad', 'Football tackle'],
            ['التواء في الركبة اليسرى'],
        ],
        'patient-record' => [
            static fn (array $seed): string => app(ExportPatientRecordAction::class)->execute(
                $seed['patient'],
                ['personal_info', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation', 'cases', 'notes'],
                'Maya Haddad',
            )->output(),
            ['Rana', 'Saleh', 'Left knee rehabilitation', 'Maya Haddad', 'Wall squat hold'],
            ['التواء في الركبة اليسرى', 'علي'],
        ],
        'patient-session-report' => [
            static fn (array $seed): string => app(RenderPatientSessionReportAction::class)
                ->execute($seed['session']->fresh())->output(),
            ['Left knee rehabilitation', 'Wall squat hold', 'Rana', 'Saleh', 'Maya Haddad'],
            [],
        ],
        'exercise-program' => [
            static fn (array $seed): string => app(ExportExerciseProgramAction::class)->execute(
                (int) $seed['therapist']->id,
                (int) $seed['patient']->id,
                (int) $seed['case']->id,
                (int) $seed['session']->id,
            )->pdf->output(),
            ['Wall squat hold', 'Keep the knees over the toes.', 'Haddad Physio Clinic', 'Rana', 'Saleh'],
            [],
        ],
    ];
}

/**
 * @return array{pages: int, text: string}
 */
function pdfContractRead(string $bytes): array
{
    foreach (['pdftotext', 'pdfinfo'] as $binary) {
        if (trim((string) shell_exec('command -v '.$binary)) === '') {
            throw new RuntimeException("{$binary} is missing. Install poppler-utils (Dockerfile, CI feature job).");
        }
    }

    $path = tempnam(sys_get_temp_dir(), 'pdf-contract-');
    file_put_contents($path, $bytes);

    try {
        $info = (string) shell_exec('pdfinfo '.escapeshellarg($path).' 2>/dev/null');
        $text = (string) shell_exec('pdftotext -layout -enc UTF-8 '.escapeshellarg($path).' - 2>/dev/null');
    } finally {
        @unlink($path);
    }

    if (preg_match('/^Pages:\s+(\d+)/m', $info, $match) !== 1) {
        throw new RuntimeException('pdfinfo could not read the export.');
    }

    return ['pages' => (int) $match[1], 'text' => collapseWhitespace($text)];
}

beforeEach(function (): void {
    pinFixtureAppUrl();
    config(['app.name' => 'TheraLink']);
    Storage::fake('r2');
    fake()->seed(20261015);
    $this->travelTo('2026-10-15 09:00:00');
});

dataset('pdf exports', fn (): array => array_combine(
    array_keys(pdfContractExports()),
    array_map(static fn (string $name): array => [$name], array_keys(pdfContractExports())),
));

test('records the pdf fixtures', function (string $name): void {
    [$render, $candidates, $arabic] = pdfContractExports()[$name];
    $bytes = $render(pdfContractSeed());
    $read = pdfContractRead($bytes);

    if (getenv('PDF_TEXT_DUMP') === '1') {
        Storage::build(['driver' => 'local', 'root' => storage_path('app/pdf-text')])->put("{$name}.txt", $read['text']);
    }

    $strings = array_values(array_filter($candidates, static fn (string $s): bool => str_contains($read['text'], $s)));
    expect(count($strings))->toBeGreaterThanOrEqual(3, "{$name}: fewer than 3 key strings found in pdftotext output");

    writeJsonFixture("tests/Fixtures/pdf/{$name}.json", [
        'export' => $name,
        'pages' => $read['pages'],
        'strings' => $strings,
        'arabic' => $arabic,
    ]);
})->with('pdf exports')->skip(fn (): bool => ! recordingFixtures(), 'Set RECORD_FIXTURES=1 to record.');

test('export pdf keeps the page count and key strings of its fixture', function (string $name): void {
    $fixture = readJsonFixture("tests/Fixtures/pdf/{$name}.json");
    [$render] = pdfContractExports()[$name];
    $bytes = $render(pdfContractSeed());
    $read = pdfContractRead($bytes);

    expect(substr($bytes, 0, 5))->toBe('%PDF-')
        ->and($read['pages'])->toBe($fixture['pages']);

    foreach ($fixture['strings'] as $string) {
        expect($read['text'])->toContain($string);
    }
})->with('pdf exports');

test('every pdf export call site has a fixture case', function (): void {
    $root = dirname(__DIR__, 3);
    $views = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
        preg_match_all("/loadView\(\s*'exports\.([\w-]+)'/", (string) file_get_contents($file->getPathname()), $matches);
        array_push($views, ...$matches[1]);
    }
    sort($views);

    $cases = array_keys(pdfContractExports());
    sort($cases);

    expect($views)->toBe($cases);
});

test('export pdf is rendered by chromium from a react print template', function (string $name): void {
    // F.1: page count within ±1 of the fixture, Arabic strings found by pdftotext, rendered by Chromium.
})->with('pdf exports')->skip('Track F of 8-react-only-frontend-plan.md');
