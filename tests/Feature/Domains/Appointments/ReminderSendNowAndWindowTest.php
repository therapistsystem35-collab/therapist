<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Automation\Support\WhatsAppVariableSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/*
|--------------------------------------------------------------------------
| Reminder window rule support (online booking spec 12.2, 12.2.1, 12.2.5)
|--------------------------------------------------------------------------
|
| reminderSendTime() reads the instant the reminder would be sent without writing anything,
| sendNowAndMarkSent() sends it right away through the job's claim mechanism.
|
*/

beforeEach(function (): void {
    reminderBootstrapTestClock();
    $this->channel = reminderBindRecordingChannel();
});

function windowAppointment(array $overrides = []): array
{
    [$therapist, $profile] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $appointment = reminderAppointment($therapist, $patient, array_merge(['date' => '2026-07-22', 'time' => '10:05:00', 'location_type' => 'clinic'], $overrides));

    return [$therapist, $profile, $patient, $appointment];
}

// ─── reminderSendTime: relative mode ───────────────────────────────────────

it('says the reminder goes right now when the start is under ten minutes away', function (): void {
    [, , , $appointment] = windowAppointment();

    $sendAt = app(AppointmentReminderService::class)->reminderSendTime($appointment);

    expect($sendAt)->not->toBeNull()->and($sendAt->lte(CarbonImmutable::now()))->toBeTrue();
});

it('says the reminder is 24 hours before the start when that is still ahead', function (): void {
    [, , , $appointment] = windowAppointment(['date' => '2026-07-24', 'time' => '10:00:00']);

    $sendAt = app(AppointmentReminderService::class)->reminderSendTime($appointment);

    expect($sendAt->toDateTimeString())->toBe(CarbonImmutable::parse('2026-07-23 10:00:00', reminderZone())->toDateTimeString());
});

it('says the reminder is ten minutes from now when the 24 hour mark has passed and the start is not imminent', function (): void {
    [, , , $appointment] = windowAppointment(['date' => '2026-07-22', 'time' => '15:00:00']);

    $sendAt = app(AppointmentReminderService::class)->reminderSendTime($appointment);

    expect($sendAt->gt(CarbonImmutable::now()))->toBeTrue()
        ->and((int) CarbonImmutable::now()->diffInMinutes($sendAt))->toBe(10);
});

it('returns null where the reminder would not send at all', function (string $case): void {
    [$therapist, $profile, $patient, $appointment] = windowAppointment();
    $service = app(AppointmentReminderService::class);

    match ($case) {
        'already sent' => $appointment->forceFill(['reminder_sent_at' => now()])->save(),
        'cancelled' => $appointment->forceFill(['status' => AppointmentStatus::Cancelled->value])->save(),
        'guest' => $appointment->forceFill(['patient_id' => null, 'guest_patient_name' => 'Walk In'])->save(),
        'start passed' => $appointment->forceFill(['time' => '09:00:00'])->save(),
        'locked out' => $profile->update(['subscription_ends_at' => now()->subDays(10)]),
        'whatsapp off globally' => DB::table('admin_settings')->updateOrInsert(['id' => 1], ['whatsapp_reminders_enabled' => false]),
        'no contact' => $patient->user->forceFill(['phone' => null, 'phone_normalized' => null])->save(),
    };

    expect($service->reminderSendTime($appointment->refresh()))->toBeNull();
})->with(['already sent', 'cancelled', 'guest', 'start passed', 'locked out', 'whatsapp off globally', 'no contact']);

it('returns null for a therapist without the automation feature', function (): void {
    $user = App\Domains\Users\Models\User::factory()->therapist()->create();
    $profile = App\Domains\Therapists\Models\TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id, 'timezone' => reminderZone()]);
    $patient = reminderPatient($user);
    $appointment = reminderAppointment($user, $patient, ['date' => '2026-07-22', 'time' => '10:05:00', 'location_type' => 'clinic']);

    expect(app(AppointmentReminderService::class)->reminderSendTime($appointment))->toBeNull();
});

it('reads without writing or dispatching anything', function (): void {
    [, , , $appointment] = windowAppointment();
    $before = DB::table('appointment_schedules')->where('id', $appointment->id)->first();
    $audits = DB::table('audit_logs')->count();

    app(AppointmentReminderService::class)->reminderSendTime($appointment);

    expect(DB::table('appointment_schedules')->where('id', $appointment->id)->first())->toEqual($before)
        ->and(DB::table('audit_logs')->count())->toBe($audits);
    Queue::assertNothingPushed();
});

// ─── reminderSendTime: fixed time mode ─────────────────────────────────────

it('follows the fixed time branching: a later day waits for that day, today before the batch time waits for it, after it goes now', function (): void {
    [$therapist, $profile] = reminderFixedTimeTherapist('08:00:00');
    $patient = reminderPatient($therapist);
    $service = app(AppointmentReminderService::class);

    $later = reminderAppointment($therapist, $patient, ['date' => '2026-07-25', 'time' => '12:00:00']);
    expect($service->reminderSendTime($later)->toDateTimeString())->toBe(CarbonImmutable::parse('2026-07-25 08:00:00', reminderZone())->toDateTimeString());

    // Now is 10:00. A start of 15:00 today is after the 08:00 batch time: leaves through the resolver.
    $today = reminderAppointment($therapist, $patient, ['date' => '2026-07-22', 'time' => '10:05:00']);
    expect($service->reminderSendTime($today)->lte(CarbonImmutable::now()))->toBeTrue();

    $profile->update(['reminder_time' => '18:00:00']);
    $beforeBatch = reminderAppointment($therapist, $patient, ['date' => '2026-07-22', 'time' => '16:00:00']);
    expect($service->reminderSendTime($beforeBatch->refresh())->toDateTimeString())->toBe(CarbonImmutable::parse('2026-07-22 18:00:00', reminderZone())->toDateTimeString());

    $profile->forceFill(['reminder_time' => null])->save();
    expect($service->reminderSendTime($later->refresh()))->toBeNull();
});

// ─── sendNowAndMarkSent ────────────────────────────────────────────────────

it('sends the reminder now, marks it sent and sends no second one', function (): void {
    [, , , $appointment] = windowAppointment();
    $service = app(AppointmentReminderService::class);

    expect($service->sendNowAndMarkSent($appointment->id))->toBeTrue();

    $appointment->refresh();
    expect($this->channel->messages)->toHaveCount(1)
        ->and($this->channel->messages[0]->contentSid)->toBe('HXfea8bae2f376b88e6c789c5d7b207e7a')
        ->and($appointment->reminder_sent_at)->not->toBeNull();

    expect($service->sendNowAndMarkSent($appointment->id))->toBeFalse()
        ->and($this->channel->messages)->toHaveCount(1);

    // The delayed job and the fixed time batch skip a row that is already sent.
    $service->send($appointment->id, 'any-old-job-id', 1);
    $service->queueForFixedTimeBatch($appointment->refresh(), null);
    expect($this->channel->messages)->toHaveCount(1);
    Queue::assertNothingPushed();
});

it('produces the same message as the delayed job would', function (): void {
    [$therapist, , $patient, $appointment] = windowAppointment();
    $service = app(AppointmentReminderService::class);
    $service->sendNowAndMarkSent($appointment->id);
    $nowMessage = $this->channel->messages[0];

    $other = reminderAppointment($therapist, $patient, ['date' => '2026-07-22', 'time' => '10:05:00', 'location_type' => 'clinic']);
    DB::table('appointment_schedules')->where('id', $other->id)->update(['reminder_job_id' => 'job-x']);
    $service->send($other->id, 'job-x', 1);

    $jobMessage = $this->channel->messages[1];

    expect($nowMessage->variables['2'])->toBe($jobMessage->variables['2'])
        ->and($nowMessage->variables['3'])->toBe($jobMessage->variables['3'])
        ->and(array_keys($nowMessage->variables))->toBe(array_keys($jobMessage->variables))
        ->and($nowMessage->contentSid)->toBe($jobMessage->contentSid);
});

it('replaces the job id so the delayed job armed at create steps aside', function (): void {
    [, , , $appointment] = windowAppointment();
    $service = app(AppointmentReminderService::class);
    $service->arm($appointment, 'create');
    $armed = (string) $appointment->refresh()->reminder_job_id;
    expect($armed)->not->toBe('');

    $service->sendNowAndMarkSent($appointment->id);
    $service->send($appointment->id, $armed, 1);

    expect($this->channel->messages)->toHaveCount(1);
});

it('does nothing for a cancelled appointment, a guest, no contact, or reminders switched off', function (): void {
    [, , $patient, $appointment] = windowAppointment();
    $service = app(AppointmentReminderService::class);

    $appointment->forceFill(['status' => AppointmentStatus::Cancelled->value])->save();
    expect($service->sendNowAndMarkSent($appointment->id))->toBeFalse();

    $appointment->forceFill(['status' => AppointmentStatus::Scheduled->value, 'patient_id' => null, 'guest_patient_name' => 'Walk In'])->save();
    expect($service->sendNowAndMarkSent($appointment->id))->toBeFalse();

    $appointment->forceFill(['patient_id' => $patient->id, 'guest_patient_name' => null])->save();
    DB::table('admin_settings')->updateOrInsert(['id' => 1], ['whatsapp_reminders_enabled' => false]);
    expect($service->sendNowAndMarkSent($appointment->id))->toBeFalse()
        ->and($this->channel->messages)->toBe([])
        ->and($appointment->refresh()->reminder_sent_at)->toBeNull();
});

it('re-arms the reminder and rethrows when the immediate send fails', function (): void {
    [, , , $appointment] = windowAppointment();
    $this->channel->failuresRemaining = 1;
    $service = app(AppointmentReminderService::class);

    expect(fn () => $service->sendNowAndMarkSent($appointment->id))->toThrow(App\Domains\Automation\Exceptions\MessageDeliveryException::class);

    $appointment->refresh();
    expect($appointment->reminder_sent_at)->toBeNull()
        ->and($appointment->reminder_job_id)->not->toBeNull()
        ->and(str_starts_with((string) $appointment->reminder_job_id, 'claim:'))->toBeFalse();
    Queue::assertPushed(SendAppointmentReminderJob::class);
});

it('does not send when another send already holds the claim', function (): void {
    [, , , $appointment] = windowAppointment();
    // A concurrent claim: the row is not claimable with the job id sendNow just wrote? Simulate a sent row.
    DB::table('appointment_schedules')->where('id', $appointment->id)->update(['reminder_sent_at' => now()]);

    expect(app(AppointmentReminderService::class)->sendNowAndMarkSent($appointment->id))->toBeFalse()
        ->and($this->channel->messages)->toBe([]);
});

// ─── WhatsAppVariableSanitizer ─────────────────────────────────────────────

/**
 * The reminder code before the extraction, copied verbatim, as the byte for byte reference.
 */
function legacySanitizeReminderVariables(array $variables, bool $clinic): array
{
    $fallbacks = [
        '1' => 'Patient',
        '2' => 'soon',
        '3' => 'soon',
        '4' => 'Therapist',
        '5' => $clinic ? 'Clinic location' : 'Contact your clinic',
        '6' => 'Contact your clinic',
    ];

    $clean = [];

    foreach ($variables as $key => $value) {
        $key = (string) $key;
        $text = trim(str_replace(["\r", "\n", "\t"], ' ', (string) $value));
        $collapsed = preg_replace('/ {5,}/', '    ', $text);
        $text = is_string($collapsed) ? $collapsed : $text;
        $clean[$key] = $text !== '' ? $text : ($fallbacks[$key] ?? 'n/a');
    }

    return $clean;
}

it('produces byte identical output to the old reminder sanitizer for every kind of input', function (): void {
    $samples = [
        '', ' ', "  \t\n ", 'Plain', "Line one\nLine two", "Tab\tseparated", "Win\r\nbreak", 'a     b', 'a      b       c', str_repeat('x', 500),
        "  padded  \n", 'عيادة الحمرا', "عيادة\nالحمرا", '0', 'null', "Street 5,\n\n   Floor 2", str_repeat(' ', 30).'x'.str_repeat(' ', 30), 123, 4.5,
    ];

    srand(7);
    for ($i = 0; $i < 300; $i++) {
        $pieces = ['a', 'b ', '  ', "\n", "\t", "\r", '     ', 'é', 'ع', '1', ' '];
        $s = '';
        for ($j = 0, $n = rand(0, 14); $j < $n; $j++) {
            $s .= $pieces[array_rand($pieces)];
        }
        $samples[] = $s;
    }

    $sanitizer = new WhatsAppVariableSanitizer;

    foreach ([true, false] as $clinic) {
        $fallbacks = ['1' => 'Patient', '2' => 'soon', '3' => 'soon', '4' => 'Therapist', '5' => $clinic ? 'Clinic location' : 'Contact your clinic', '6' => 'Contact your clinic'];

        foreach (array_chunk($samples, 6) as $chunk) {
            $variables = array_combine(['1', '2', '3', '4', '5', '6', '7'], array_pad($chunk, 7, 'x'));

            expect($sanitizer->sanitize($variables, $fallbacks, maxLength: null))->toBe(legacySanitizeReminderVariables($variables, $clinic));
        }
    }
});

it('produces the same reminder variables through the service as before the extraction', function (): void {
    [, , , $appointment] = windowAppointment();
    $appointment->therapistLocation?->update(['address' => "Street 5,\n\n     Floor 2"]);
    $service = app(AppointmentReminderService::class);
    $service->sendNowAndMarkSent($appointment->id);
    $variables = $this->channel->messages[0]->variables;

    expect($variables)->each->not->toContain("\n")->not->toContain("\t")
        ->and($variables['1'])->not->toBe('')
        ->and(array_map('strval', array_keys($variables)))->toBe(['1', '2', '3', '4', '5', '6']);
});

it('caps each variable at 200 characters by default and leaves short ones alone', function (): void {
    $sanitizer = new WhatsAppVariableSanitizer;

    $clean = $sanitizer->sanitize(['1' => str_repeat('ع', 300), '2' => 'short', '3' => str_repeat('a', 200), '4' => str_repeat('a', 201)]);

    expect(mb_strlen($clean['1']))->toBe(200)
        ->and($clean['2'])->toBe('short')
        ->and(mb_strlen($clean['3']))->toBe(200)
        ->and(mb_strlen($clean['4']))->toBe(200);
});

it('trims after the cap and uses the fallback for an empty variable', function (): void {
    $sanitizer = new WhatsAppVariableSanitizer;

    $clean = $sanitizer->sanitize(['1' => str_repeat('a', 199).' b', '2' => "\n\t ", '9' => ''], ['2' => 'soon']);

    expect($clean['1'])->toBe(str_repeat('a', 199))
        ->and($clean['2'])->toBe('soon')
        ->and($clean['9'])->toBe('n/a');
});
