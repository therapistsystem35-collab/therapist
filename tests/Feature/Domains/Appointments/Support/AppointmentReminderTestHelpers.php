<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;

final class RecordingAppointmentReminderChannel implements IMessageChannel
{
    /** @var list<MessageData> */
    public array $messages = [];

    public int $attempts = 0;

    public int $failuresRemaining = 0;

    public function send(MessageData $data): void
    {
        $this->attempts++;

        if ($this->failuresRemaining > 0) {
            $this->failuresRemaining--;

            // A transient Graph failure: no permanent code, so the job retries.
            $graphFailure = new MetaWhatsAppApiException('Simulated provider failure for +96170123456');

            throw new MessageDeliveryException(
                'WhatsApp delivery failed: '.$graphFailure->getMessage(),
                (int) $graphFailure->getCode(),
                $graphFailure,
            );
        }

        $this->messages[] = $data;
    }
}

/**
 * @return array{User, TherapistProfile}
 */
function reminderTherapist(string $firstName = 'Maya', string $lastName = 'Haddad'): array
{
    $user = User::factory()->therapist()->create([
        'first_name' => $firstName,
        'middle_name' => null,
        'last_name' => $lastName,
    ]);
    assignTherapistBasicAutomationPlan($user);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'timezone' => reminderZone(),
    ]);

    return [$user, $profile];
}

function reminderPatient(User $therapist, ?string $phone = '+96170111111'): Patient
{
    $user = User::factory()->patient()->create([
        'first_name' => 'Rana',
        'middle_name' => null,
        'last_name' => 'Saleh',
        'phone' => $phone,
    ]);

    return Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->id,
    ]);
}

function reminderCreateData(
    User $therapist,
    ?Patient $patient,
    string $date,
    string $time = '14:30:00',
): CreateAppointmentData {
    return new CreateAppointmentData(
        therapistId: (int) $therapist->id,
        patientId: $patient?->id,
        guestPatientName: $patient === null ? 'Walk In' : null,
        date: $date,
        time: $time,
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Clinic,
    );
}

function reminderAppointment(
    User $therapist,
    Patient $patient,
    array $overrides = [],
): AppointmentSchedule {
    return AppointmentSchedule::factory()->create(array_merge([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => '2026-08-01',
        'time' => '14:30:00',
        'timezone' => reminderZone(),
        'status' => AppointmentStatus::Scheduled->value,
    ], $overrides));
}

/**
 * @return array{User, TherapistProfile}
 */
function reminderFixedTimeTherapist(string $reminderTime = '08:00:00'): array
{
    [$user, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => $reminderTime,
    ])->save();

    return [$user, $profile->fresh() ?? $profile];
}

function reminderDefaultTestNow(): Carbon
{
    return Carbon::create(2026, 7, 22, 10, 0, 0, reminderZone());
}

/**
 * Run the current test in a practice zone: therapists and appointments made
 * by these helpers use it, and "now" becomes the given wall clock there.
 * Stored in config so it resets with the app between tests.
 */
function reminderUseZone(
    string $zone,
    int $year = 2026,
    int $month = 7,
    int $day = 22,
    int $hour = 10,
    int $minute = 0,
    int $second = 0,
): void {
    config(['testing.appointment_zone' => $zone]);
    Carbon::setTestNow(Carbon::create($year, $month, $day, $hour, $minute, $second, $zone));
}

function reminderZone(): string
{
    return (string) config('testing.appointment_zone', 'Asia/Beirut');
}

function reminderNow(): Carbon
{
    return now(reminderZone());
}

function reminderBindRecordingChannel(): RecordingAppointmentReminderChannel
{
    $channel = new RecordingAppointmentReminderChannel;
    app()->instance(IMessageChannel::class, $channel);

    return $channel;
}

function reminderBootstrapTestClock(?Carbon $now = null): void
{
    Carbon::setTestNow($now ?? reminderDefaultTestNow());
    config([
        'app.timezone' => 'Asia/Beirut',
    ]);
    Queue::fake();
}

function assertSingleReminderJobDelayedAt(string $expectedDateTime): void
{
    Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($expectedDateTime): bool {
        return $job->delay?->format('Y-m-d H:i:s') === $expectedDateTime;
    });
}

function assertReminderJobDelayedImmediately(): void
{
    $now = reminderNow()->format('Y-m-d H:i:s');

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($now): bool {
        $delay = $job->delay?->format('Y-m-d H:i:s');

        return $delay === $now || $delay === Carbon::parse($now)->addSecond()->format('Y-m-d H:i:s');
    });
}

/**
 * @param  list<bool>  $markSentResults
 */
function reminderRepositoryWithMarkSentResults(array $markSentResults): AppointmentReminderRepository
{
    $real = app(AppointmentReminderRepository::class);
    $mock = Mockery::mock(AppointmentReminderRepository::class);

    foreach ([
        'findForExecution',
        'setJobId',
        'clearJobId',
        'clearJobIdIfMatches',
        'clearJobIdUnlessClaimed',
        'resetState',
        'claimForSend',
        'restoreClaimForRetry',
        'findUnsentScheduledOnOrAfterDate',
        'findUnsentScheduledBetweenDates',
        'findScheduledOnOrAfterDate',
        'findPatientRelationship',
        'guardianLinksForPatient',
    ] as $method) {
        $mock->shouldReceive($method)->andReturnUsing(
            static fn (...$args) => $real->{$method}(...$args),
        );
    }

    $callIndex = 0;
    $mock->shouldReceive('markSentIfCurrent')->andReturnUsing(
        static function (...$args) use (&$callIndex, $markSentResults, $real): bool {
            $shouldSucceed = $markSentResults[$callIndex] ?? $markSentResults[array_key_last($markSentResults)];

            $callIndex++;

            if ($shouldSucceed) {
                return $real->markSentIfCurrent(...$args);
            }

            return false;
        },
    );

    return $mock;
}

/**
 * The English half of a reminder's Meta body, keyed "1" onwards: name, date, time, therapist, then
 * the clinic address and phone, or the private phone.
 *
 * @return array<string, string>
 */
function reminderEnglishBody(MessageData $message): array
{
    $body = $message->template?->bodyParameters ?? [];
    $english = array_slice($body, 0, intdiv(count($body), 2));

    return array_combine(array_map(static fn (int $i): string => (string) ($i + 1), array_keys($english)), $english);
}
