<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsPdfAction;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Appointments\Actions\ExportAppointmentsDayPdfAction;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exports\Actions\RenderTherapistExportCaseReportAction;
use App\Domains\Finance\Actions\ExportIncomeStatementAction;
use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Injuries\Actions\ExportIcfChartAction;
use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\PaymentReceiptService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| PDF contract cases (R5, Track F)
|--------------------------------------------------------------------------
|
| One fixed seed and every PDF export run through its action, with the facts
| kept in tests/Fixtures/pdf (page count, key strings, Arabic strings). Shared
| by PdfRenderContractTest (FakeRenderer) and PdfRendererContractTest (the real
| renderer, `renderer` group).
|
| An export converted to a React print template also has
| tests/Fixtures/pdf/props/{export}.json: the template, locale and props it
| sends to the renderer (data: URIs stored as a hash).
|
*/

require_once dirname(__DIR__, 3).'/Support/Fixtures.php';

if (! function_exists('pdfContractSeed')) {
    /** The same app URL, app name, storage, faker seed and clock for every case. */
    function pdfContractSetUp(): void
    {
        pinFixtureAppUrl();
        config(['app.name' => 'TheraLink']);
        Storage::fake('r2');
        fake()->seed(20261015);
        test()->travelTo('2026-10-15 09:00:00');
    }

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
            'email' => 'maya.haddad@example.test',
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $therapist->id,
            'license_nb' => 'PT-4410',
            'clinic_address' => 'Hamra Street, Beirut',
        ]);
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
            'email' => 'rana.saleh@example.test',
            'gender' => 'female',
            'date_of_birth' => '1990-03-04',
        ]);
        // Every field a PDF prints is fixed here, so the props fixtures do not depend on the factories' randomness.
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapist->id,
            'file_no' => 'P-0042',
        ]);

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

        // Two ICF charts: the case report prints the latest with the changes since the first; icf-chart prints the latest.
        $icfItems = static fn (int $stairs, int $football): array => [
            ['id' => 'c1', 'box' => 'health_condition', 'text' => 'Left knee sprain', 'qualifier' => null, 'polarity' => null, 'code' => null, 'source' => 'diagnose'],
            ['id' => 'b1', 'box' => 'body', 'text' => 'Knee pain', 'qualifier' => 2, 'polarity' => null, 'code' => 'b280', 'source' => null],
            ['id' => 'a1', 'box' => 'activities', 'text' => 'Climbing stairs', 'qualifier' => $stairs, 'polarity' => null, 'code' => 'd4551', 'source' => null],
            ['id' => 'p1', 'box' => 'participation', 'text' => 'Football training', 'qualifier' => $football, 'polarity' => null, 'code' => 'd920', 'source' => null],
            ['id' => 'e1', 'box' => 'environmental', 'text' => 'دعم العائلة', 'qualifier' => 3, 'polarity' => 'facilitator', 'code' => 'e310', 'source' => null],
            ['id' => 'e2', 'box' => 'environmental', 'text' => 'Stairs at home', 'qualifier' => 2, 'polarity' => 'barrier', 'code' => 'e155', 'source' => null],
            ['id' => 'f1', 'box' => 'personal', 'text' => 'Highly motivated', 'qualifier' => null, 'polarity' => null, 'code' => null, 'source' => null],
        ];
        IcfChart::query()->create(['injury_id' => $case->id, 'chart_date' => '2026-07-02', 'title' => 'Initial', 'items' => $icfItems(3, 4), 'created_by' => $therapist->id]);
        IcfChart::query()->create(['injury_id' => $case->id, 'chart_date' => '2026-07-20', 'title' => 'Week 3', 'items' => $icfItems(1, 3), 'notes' => 'Return to training in 4 weeks', 'created_by' => $therapist->id]);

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
            'appointments-schedule' => [
                static fn (array $seed): string => app(ExportAppointmentsDayPdfAction::class)->execute(
                    (int) $seed['therapist']->id,
                    'Maya Haddad',
                    Carbon::parse('2026-07-06'),
                )->contents,
                ['Daily Schedule', 'Maya Haddad', 'No appointments scheduled'],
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
                ),
                ['Income Statement', 'Maya Haddad', 'Clinic rent', 'EXPENSE BREAKDOWN', '$4,200.00'],
                ['إيجار المعدات'],
            ],
            'payment-receipt' => [
                static function (array $seed): string {
                    $subscription = Subscription::factory()->create([
                        'therapist_id' => $seed['therapist']->id,
                        'duration' => 1,
                        'plan_json' => ['name' => 'Starter'],
                    ]);
                    $payment = Payment::factory()->create([
                        'subscription_id' => $subscription->id,
                        'amount' => 20,
                        'currency' => 'USD',
                        'invoice_number' => 'INV-2026-000042',
                        'transaction_id' => 'tl_example',
                        'paid_at' => '2026-10-15 09:00:00',
                    ]);

                    return app(PaymentReceiptService::class)->pdf($payment, 'en');
                },
                ['Payment receipt', 'INV-2026-000042', 'Starter', '20.00 USD', 'tl_example'],
                [],
            ],
            'case-report' => [
                static fn (array $seed): string => app(ExportCaseReportAction::class)
                    ->execute($seed['patient']->fresh(), $seed['case']->fresh(), ['cases']),
                ['Left knee rehabilitation', 'Rana', 'Saleh', 'Football tackle', 'Tolerated the loading well', 'Climbing stairs'],
                ['التواء في الركبة اليسرى', 'علي', 'دعم العائلة'],
            ],
            'icf-chart' => [
                static fn (array $seed): string => app(ExportIcfChartAction::class)->execute(
                    $seed['patient']->fresh(),
                    $seed['case']->fresh(),
                    IcfChart::query()->where('title', 'Week 3')->firstOrFail(),
                ),
                ['ICF Chart', 'Rana', 'Saleh', 'Left knee rehabilitation', 'Climbing stairs', 'Return to training in 4 weeks'],
                ['دعم العائلة'],
            ],
            'patient-case-report' => [
                static fn (array $seed): string => app(RenderPatientCaseReportAction::class)
                    ->execute($seed['case']->fresh()),
                ['Left knee rehabilitation', 'Rana', 'Saleh', 'Maya Haddad'],
                ['التواء في الركبة اليسرى'],
            ],
            'therapist-export-case-report' => [
                static fn (array $seed): string => app(RenderTherapistExportCaseReportAction::class)
                    ->execute($seed['case']->fresh(), 'Maya Haddad'),
                ['Left knee rehabilitation', 'Rana', 'Saleh', 'Maya Haddad', 'Football tackle'],
                ['التواء في الركبة اليسرى'],
            ],
            'patient-record' => [
                static fn (array $seed): string => app(ExportPatientRecordAction::class)->execute(
                    $seed['patient'],
                    ['personal_info', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation', 'cases', 'notes'],
                    'Maya Haddad',
                ),
                ['Rana', 'Saleh', 'Left knee rehabilitation', 'Maya Haddad', 'Wall squat hold'],
                ['التواء في الركبة اليسرى', 'علي'],
            ],
            'patient-session-report' => [
                static fn (array $seed): string => app(RenderPatientSessionReportAction::class)
                    ->execute($seed['session']->fresh()),
                ['Left knee rehabilitation', 'Wall squat hold', 'Rana', 'Saleh', 'Maya Haddad'],
                [],
            ],
            'exercise-program' => [
                static function (array $seed): string {
                    return app(ExportExerciseProgramAction::class)->execute(
                        (int) $seed['therapist']->id,
                        (int) $seed['patient']->id,
                        (int) $seed['case']->id,
                        (int) $seed['session']->id,
                    )->contents;
                },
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

    /**
     * What the case's last render asked the FakeRenderer to print, or null for an export still on a Blade view.
     * data: URIs are kept as a hash, so the fixture stays small and readable.
     *
     * @return array{template: string, locale: string, props: array<string, mixed>}|null
     */
    function pdfContractRenderCall(): ?array
    {
        $renderer = app(IRenderer::class);
        if (! $renderer instanceof FakeRenderer) {
            return null;
        }

        $calls = array_values(array_filter($renderer->rendered(), static fn (array $call): bool => $call['kind'] === 'pdf'));
        if ($calls === []) {
            return null;
        }

        $call = end($calls);

        return ['template' => $call['template'], 'locale' => $call['locale'], 'props' => pdfContractStable($call['props'])];
    }

    /**
     * The last print template the FakeRenderer was asked for, with its props as sent (for the export
     * tests that check what a PDF shows).
     *
     * @return array{template: string, locale: string, props: array<string, mixed>}
     */
    function pdfLastRender(): array
    {
        $calls = array_values(array_filter(app(IRenderer::class)->rendered(), static fn (array $call): bool => $call['kind'] === 'pdf'));
        expect($calls)->not->toBeEmpty('No PDF was rendered.');
        $call = end($calls);

        return ['template' => $call['template'], 'locale' => $call['locale'], 'props' => $call['props']];
    }

    function pdfContractStable(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(pdfContractStable(...), $value);
        }

        if (is_string($value) && str_starts_with($value, 'data:')) {
            return 'data:sha1:'.sha1($value);
        }

        return $value;
    }

    function pdfContractPropsFixture(string $name): string
    {
        return "tests/Fixtures/pdf/props/{$name}.json";
    }

    /** An export is converted once its props fixture exists (recorded with the React template). */
    function pdfContractIsReact(string $name): bool
    {
        return is_file(fixturePath(pdfContractPropsFixture($name)));
    }
}
