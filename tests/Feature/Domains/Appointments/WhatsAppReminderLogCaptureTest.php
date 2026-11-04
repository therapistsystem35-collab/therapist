<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Automation\AutomationServiceProvider;
use App\Domains\Automation\Events\WhatsAppTemplateAccepted;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/AppointmentReminderTestHelpers.php';

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
    config([
        'app.timezone' => 'Asia/Beirut',
        'services.whatsapp_provider' => 'meta',
        'services.meta_whatsapp.access_token' => 'test-system-user-token',
        'services.meta_whatsapp.phone_number_id' => '1448175831706017',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
    ]);
    Queue::fake();
    // TestCase binds a no-op channel; these tests send through the real Meta channel (Graph faked).
    (new AutomationServiceProvider(app()))->register();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function logGraphAccepts(string $wamid = 'wamid.LOG1'): void
{
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => $wamid]]])]);
}

/**
 * @return array<string, mixed>
 */
function logGraphRefuses(int $code): array
{
    return ['error' => ['code' => $code, 'message' => 'refused', 'fbtrace_id' => 'TRACE1']];
}

/**
 * @return array{0: SendAppointmentReminderJob, 1: AppointmentSchedule, 2: string}
 */
function logReminderJob(array $appointment = [], ?string $phone = '+96170111111'): array
{
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $patient = reminderPatient($therapist, $phone);
    $jobId = (string) Str::uuid();
    $model = reminderAppointment($therapist, $patient, array_merge(['reminder_job_id' => $jobId, 'location_type' => AppointmentLocationType::Clinic->value], $appointment));

    return [(new SendAppointmentReminderJob($model->id, $jobId))->withFakeQueueInteractions(), $model, $jobId];
}

function logRun(SendAppointmentReminderJob $job, int $attempt = 1): void
{
    $job->job->attempts = $attempt;
    $job->handle(app(AppointmentReminderService::class));
}

/**
 * @return list<string>
 */
function logEventTypes(AppointmentReminderMessage $message): array
{
    return $message->events()->orderBy('id')->get()->map(static fn ($event): string => $event->type->value)->all();
}

it('records an accepted reminder with its wamid, snapshots, encrypted phone and the message as sent', function (): void {
    logGraphAccepts('wamid.ACCEPTED');
    [$job, $appointment] = logReminderJob();

    logRun($job);

    $message = AppointmentReminderMessage::query()->sole();

    expect($message->status)->toBe(ReminderMessageStatus::Sent)
        ->and($message->wamid)->toBe('wamid.ACCEPTED')
        ->and($message->source)->toBe('live')
        ->and($message->appointment_schedule_id)->toBe($appointment->id)
        ->and($message->therapist_name)->toBe('Maya Haddad')
        ->and($message->patient_name)->toBe('Rana Saleh')
        ->and($message->recipient_kind)->toBe('patient')
        ->and($message->recipient_phone)->toBe('+96170111111')
        ->and($message->template)->toBe('appointment_reminder')
        ->and($message->body_parameters)->toHaveCount(12)
        ->and($message->rendered_text)->toContain('Hello *Rana Saleh*, this is a reminder')
        ->and($message->rendered_text)->toContain('مرحباً')
        ->and($message->message_frame['buttons'])->toBe(['Map · الخريطة', 'Therapist · المعالج'])
        ->and($message->template_copy_version)->toHaveLength(64)
        ->and(logEventTypes($message))->toBe(['queued', 'accepted'])
        ->and(OutboundMessage::query()->where('provider_sid', 'wamid.ACCEPTED')->exists())->toBeTrue();

    $raw = (array) DB::table('appointment_reminder_messages')->where('id', $message->id)->first();

    expect($raw['recipient_phone'])->not->toContain('70111111')
        ->and($raw['rendered_text'])->not->toContain('Rana')
        ->and($raw['body_parameters'])->not->toContain('Rana');
});

it('never stores the button codes', function (): void {
    logGraphAccepts();
    [$job] = logReminderJob();

    logRun($job);

    $sent = Http::recorded()[0][0];
    $codes = collect($sent['template']['components'])->where('type', 'button')->pluck('parameters.0.text')->all();
    $message = AppointmentReminderMessage::query()->sole();
    $stored = json_encode([$message->body_parameters, $message->rendered_text, $message->message_frame, $message->events()->get()->toArray()]);

    expect($codes)->toHaveCount(2);

    foreach ($codes as $code) {
        expect($stored)->not->toContain($code);
    }
});

it('records a permanent Graph refusal as rejected with its code, and closes the row', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(logGraphRefuses(132001), 404)]);
    [$job] = logReminderJob();

    logRun($job);

    $job->assertFailedWith(MessageDeliveryException::class);
    $message = AppointmentReminderMessage::query()->sole();

    expect($message->status)->toBe(ReminderMessageStatus::Rejected)
        ->and($message->error_code)->toBe('132001')
        ->and($message->error_message)->toContain('132001')
        ->and($message->closed_reason)->toBe('final_failure')
        ->and($message->wamid)->toBeNull()
        ->and(logEventTypes($message))->toBe(['queued', 'rejected', 'rejected']);
});

it('keeps one row when a retryable refusal is followed by a send Meta accepts', function (): void {
    Http::fakeSequence('graph.facebook.com/*')
        ->push(logGraphRefuses(131000), 500)
        ->push(['messages' => [['id' => 'wamid.RETRY']]]);
    [$job] = logReminderJob();

    logRun($job, 1);
    expect($job->job->releaseDelay)->toBe(60);
    Carbon::setTestNow(now()->addSeconds(60));
    logRun($job, 2);

    $message = AppointmentReminderMessage::query()->sole();

    expect($message->status)->toBe(ReminderMessageStatus::Sent)
        ->and($message->wamid)->toBe('wamid.RETRY')
        ->and($message->attempts)->toBe(2)
        ->and($message->rejected_at)->not->toBeNull()
        ->and(logEventTypes($message))->toBe(['queued', 'rejected', 'accepted']);
});

it('shows a throttle deferral as delayed, then reuses the same row when the copy sends', function (): void {
    Http::fakeSequence('graph.facebook.com/*')
        ->push(logGraphRefuses(130429), 400)
        ->push(['messages' => [['id' => 'wamid.LATER']]]);
    [$job, $appointment, $jobId] = logReminderJob();

    logRun($job);

    $message = AppointmentReminderMessage::query()->sole();
    expect($message->status)->toBe(ReminderMessageStatus::Delayed)
        ->and($message->deferrals)->toBe(1);

    /** @var SendAppointmentReminderJob $copy */
    $copy = Queue::pushedJobs()[SendAppointmentReminderJob::class][0]['job'];
    $copy->withFakeQueueInteractions();
    Carbon::setTestNow(now()->addMinutes(5));
    logRun($copy);

    $message->refresh();

    expect(AppointmentReminderMessage::query()->count())->toBe(1)
        ->and($message->status)->toBe(ReminderMessageStatus::Sent)
        ->and($message->deferrals)->toBe(1)
        ->and(logEventTypes($message))->toBe(['queued', 'deferred', 'accepted']);
});

it('closes the row as rejected when the job gives up after the last Meta throttle', function (): void {
    config(['whatsapp.meta_throttle_max_deferrals' => 0]);
    Http::fake(['graph.facebook.com/*' => Http::response(logGraphRefuses(130429), 400)]);
    [$job] = logReminderJob();

    logRun($job);

    $message = AppointmentReminderMessage::query()->sole();

    expect($message->status)->toBe(ReminderMessageStatus::Rejected)
        ->and($message->error_code)->toBe('130429')
        ->and($message->closed_reason)->toBe('final_failure')
        ->and($message->deferrals)->toBe(0);
});

it('does not add a row or resend when the job recovers a delivered send whose state could not be saved', function (): void {
    logGraphAccepts('wamid.ONCE');
    [, $appointment, $jobId] = logReminderJob();
    $this->app->instance(AppointmentReminderRepository::class, reminderRepositoryWithMarkSentResults([false, false, false]));

    expect(fn () => app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1))
        ->toThrow(MessageDeliveryException::class);

    $this->app->forgetInstance(AppointmentReminderRepository::class);
    $this->app->forgetInstance(AppointmentReminderService::class);
    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 2);

    $message = AppointmentReminderMessage::query()->sole();

    expect(Http::recorded())->toHaveCount(1)
        ->and($message->status)->toBe(ReminderMessageStatus::Sent)
        ->and($message->closed_at)->toBeNull();
});

it('records a reminder sent to a guardian as a guardian recipient', function (): void {
    logGraphAccepts();
    [$job, $appointment] = logReminderJob(phone: null);
    $guardian = User::factory()->patient()->create(['first_name' => 'Nadine', 'middle_name' => null, 'last_name' => 'Saleh', 'phone' => '+96171111111']);
    GuardianPatient::query()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $appointment->patient_id, 'relationship' => 'mother']);

    logRun($job);

    $message = AppointmentReminderMessage::query()->sole();

    expect($message->recipient_kind)->toBe('guardian')
        ->and($message->recipient_user_id)->toBe($guardian->id)
        ->and($message->recipient_name)->toBe('Nadine Saleh')
        ->and($message->recipient_phone)->toBe('+96171111111')
        ->and($message->patient_name)->toBe('Rana Saleh');
});

it('sends once and finishes the job when a log listener throws', function (): void {
    logGraphAccepts();
    Event::listen(WhatsAppTemplateAccepted::class, static function (): void {
        throw new RuntimeException('log storage is down');
    });
    [$job, $appointment] = logReminderJob();

    logRun($job);

    expect(Http::recorded())->toHaveCount(1)
        ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull()
        ->and($job->job->isReleased())->toBeFalse()
        ->and($job->job->hasFailed())->toBeFalse();
});

it('sends the reminder when the log table cannot be written at all', function (): void {
    logGraphAccepts();
    [$job, $appointment] = logReminderJob();
    DB::statement('ALTER TABLE appointment_reminder_messages RENAME TO appointment_reminder_messages_off');

    try {
        logRun($job);
    } finally {
        DB::statement('ALTER TABLE appointment_reminder_messages_off RENAME TO appointment_reminder_messages');
    }

    expect(Http::recorded())->toHaveCount(1)
        ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull()
        ->and(AppointmentReminderMessage::query()->count())->toBe(0);
});

it('writes nothing to the log for a Twilio send', function (): void {
    config([
        'services.whatsapp_provider' => 'twilio',
        'services.twilio.whatsapp_appointment_reminder_template' => 'HXfea8bae2f376b88e6c789c5d7b207e7a',
    ]);
    $channel = reminderBindRecordingChannel();
    [$job] = logReminderJob();

    logRun($job);

    expect($channel->messages)->toHaveCount(1)
        ->and($channel->messages[0]->correlationId)->toBeNull()
        ->and(AppointmentReminderMessage::query()->count())->toBe(0);
});

it('marks the row not sent when a delayed reminder reaches the appointment start', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(logGraphRefuses(130429), 400)]);
    [$job, $appointment] = logReminderJob(['date' => '2026-07-22', 'time' => '10:30:00']);

    logRun($job);

    /** @var SendAppointmentReminderJob $copy */
    $copy = Queue::pushedJobs()[SendAppointmentReminderJob::class][0]['job'];
    $copy->withFakeQueueInteractions();
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 11, 0, 0, 'Asia/Beirut'));
    logRun($copy);

    $message = AppointmentReminderMessage::query()->sole();

    expect($message->status)->toBe(ReminderMessageStatus::NotSent)
        ->and($message->closed_reason)->toBe('past_start')
        ->and(collect(logEventTypes($message))->last())->toBe(ReminderMessageEventType::NotSent->value);
});
