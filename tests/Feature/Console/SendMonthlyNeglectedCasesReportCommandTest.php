<?php

declare(strict_types=1);

use App\Console\Commands\SendMonthlyNeglectedCasesReportCommand;
use App\Core\Export\ExportBinary;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Jobs\SendMonthlyNeglectedCasesReportJob;
use App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail;
use App\Domains\Patients\Services\LaravelMonthlyNeglectedCasesMailer;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

beforeEach(function (): void {
    Carbon::setTestNow('2026-07-01 09:00:00');
    CarbonImmutable::setTestNow('2026-07-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function makeNeglectedCase(TherapistProfile $therapist, array $caseOverrides = []): Injury
{
    $patient = makePatient((int) $therapist->user_id);
    $patient->user->update([
        'first_name' => 'Maya',
        'middle_name' => null,
        'last_name' => 'Haddad',
    ]);

    return Injury::factory()->forPatient($patient)->create(array_merge([
        'title' => 'Shoulder recovery',
        'status' => 'on_hold',
        // Fixed and older than the 30 day window. The factory's random injury_date runs up to the real
        // today, past the frozen 2026-07-01, and a date after 2026-06-01 made the case not neglected.
        'injury_date' => '2026-03-15',
    ], $caseOverrides));
}

it('dispatches one queued job per eligible therapist instead of sending mail inline', function (): void {
    Queue::fake();

    $therapist = TherapistProfile::factory()->create();
    assignTherapistBasicAutomationPlan($therapist->user);
    makeNeglectedCase($therapist);

    $this->artisan(SendMonthlyNeglectedCasesReportCommand::class)
        ->assertSuccessful()
        ->expectsOutputToContain('Dispatched 1 monthly neglected-cases report job(s).');

    Queue::assertPushed(SendMonthlyNeglectedCasesReportJob::class, 1);
    Queue::assertPushed(SendMonthlyNeglectedCasesReportJob::class, function (SendMonthlyNeglectedCasesReportJob $job) use ($therapist): bool {
        return $job->therapistUserId === (int) $therapist->user_id
            && $job->reportMonth === '2026-07-01';
    });
});

it('emails a qualifying therapist an Excel attachment with the canonical case content', function (): void {
    Mail::fake();

    $therapist = TherapistProfile::factory()->create();
    assignTherapistBasicAutomationPlan($therapist->user);
    $therapist->user->update([
        'first_name' => 'Rami',
        'middle_name' => null,
        'last_name' => 'Saab',
        'email' => 'rami@example.test',
    ]);
    $case = makeNeglectedCase($therapist);

    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
        'session_date' => '2026-05-27',
    ]);

    $this->artisan(SendMonthlyNeglectedCasesReportCommand::class)->assertSuccessful();

    Mail::assertSent(MonthlyNeglectedCasesReportMail::class, function (MonthlyNeglectedCasesReportMail $mail): bool {
        expect($mail->hasTo('rami@example.test'))->toBeTrue()
            ->and($mail->caseCount)->toBe(1)
            ->and($mail->report->fileName)->toBe('neglected-cases-2026-07.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'neglected-cases-test-');
        expect($path)->not->toBeFalse();

        try {
            file_put_contents($path, $mail->report->contents);
            $rows = (new Xlsx)->load($path)->getActiveSheet()->toArray();
        } finally {
            @unlink($path);
        }

        expect($rows[0])->toBe([
            'Patient Name',
            'Case Title',
            'Case Status',
            'Last Session Date',
            'Days Since Last Session',
        ])->and($rows[1])->toBe([
            'Maya Haddad',
            'Shoulder recovery',
            'On Hold',
            '2026-05-27',
            '35',
        ]);

        return true;
    });

    $this->assertDatabaseHas('monthly_neglected_cases_report_deliveries', [
        'therapist_user_id' => $therapist->user_id,
        'report_month' => '2026-07-01',
        'status' => 'sent',
    ])->assertDatabaseHas('audit_logs', [
        'action' => 'patient.monthly_neglected_cases_report_sent',
        'entity_id' => $therapist->user_id,
    ]);
});

it('sends no email to therapists without qualifying cases or to suspended and blocked accounts', function (): void {
    Mail::fake();

    $therapist = TherapistProfile::factory()->create();
    $case = makeNeglectedCase($therapist);
    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
        'session_date' => '2026-06-20',
    ]);

    $suspended = TherapistProfile::factory()->suspended()->create();
    makeNeglectedCase($suspended, ['status' => 'active']);

    $blocked = TherapistProfile::factory()->create();
    $blocked->user->update(['blocked_at' => now()]);
    makeNeglectedCase($blocked, ['status' => 'active']);

    $this->artisan(SendMonthlyNeglectedCasesReportCommand::class)->assertSuccessful();

    Mail::assertNothingSent();
    expect(DB::table('monthly_neglected_cases_report_deliveries')->count())->toBe(0);
});

it('skips and logs a qualifying therapist without an email address', function (): void {
    Mail::fake();
    Log::spy();

    $therapist = TherapistProfile::factory()->create();
    assignTherapistBasicAutomationPlan($therapist->user);
    $therapist->user->update(['email' => null]);
    makeNeglectedCase($therapist);

    $this->artisan(SendMonthlyNeglectedCasesReportCommand::class)->assertSuccessful();

    Mail::assertNothingSent();
    expect(DB::table('monthly_neglected_cases_report_deliveries')->count())->toBe(0);
    Log::shouldHaveReceived('warning')
        ->once()
        ->with(
            'monthly_neglected_cases_report.missing_email',
            Mockery::on(fn (array $context): bool => $context['therapist_user_id'] === (int) $therapist->user_id),
        );
});

it('does not send a second report for the same therapist and calendar month', function (): void {
    Mail::fake();

    $therapist = TherapistProfile::factory()->create();
    assignTherapistBasicAutomationPlan($therapist->user);
    makeNeglectedCase($therapist);

    $this->artisan(SendMonthlyNeglectedCasesReportCommand::class)->assertSuccessful();
    $this->artisan(SendMonthlyNeglectedCasesReportCommand::class)->assertSuccessful();

    Mail::assertSent(MonthlyNeglectedCasesReportMail::class, 1);
    expect(DB::table('monthly_neglected_cases_report_deliveries')
        ->where('therapist_user_id', $therapist->user_id)
        ->where('report_month', '2026-07-01')
        ->count())->toBe(1);
});

it('continues to later therapists when one report delivery fails', function (): void {
    $failingTherapist = TherapistProfile::factory()->create();
    assignTherapistBasicAutomationPlan($failingTherapist->user);
    makeNeglectedCase($failingTherapist);

    $successfulTherapist = TherapistProfile::factory()->create();
    assignTherapistBasicAutomationPlan($successfulTherapist->user);
    makeNeglectedCase($successfulTherapist);

    $mailer = new class((int) $failingTherapist->user_id) extends LaravelMonthlyNeglectedCasesMailer
    {
        /** @var list<int> */
        public array $sentTo = [];

        public function __construct(private readonly int $failingUserId)
        {
            //
        }

        public function send(
            User $therapist,
            CarbonImmutable $reportMonth,
            int $caseCount,
            ExportBinary $report,
        ): void {
            if ((int) $therapist->id === $this->failingUserId) {
                throw new RuntimeException('Simulated mail delivery failure.');
            }

            $this->sentTo[] = (int) $therapist->id;
        }
    };

    $this->app->instance(LaravelMonthlyNeglectedCasesMailer::class, $mailer);

    $this->artisan(SendMonthlyNeglectedCasesReportCommand::class)->assertSuccessful();

    expect($mailer->sentTo)->toBe([(int) $successfulTherapist->user_id]);
    $this->assertDatabaseHas('monthly_neglected_cases_report_deliveries', [
        'therapist_user_id' => $failingTherapist->user_id,
        'status' => 'failed',
        'failure_type' => RuntimeException::class,
    ])->assertDatabaseHas('monthly_neglected_cases_report_deliveries', [
        'therapist_user_id' => $successfulTherapist->user_id,
        'status' => 'sent',
    ]);
});
