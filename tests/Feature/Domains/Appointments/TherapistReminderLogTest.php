<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\TherapistReminderRowData;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Repositories\TherapistReminderReadRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\TherapistReminderLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config([
        'app.timezone' => 'Asia/Beirut',
        'whatsapp_reminder_log.therapist_default_per_page' => 50,
    ]);
    // Wednesday 22 July 2026, 10:00 in Beirut.
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function logTherapist(string $zone = 'Asia/Beirut'): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id, 'timezone' => $zone]);
    assignTherapistBasicAutomationPlan($user);

    return $user;
}

/**
 * An appointment three days ahead, already sent unless overridden.
 *
 * @param  array<string, mixed>  $attributes
 */
function logAppointment(User $therapist, array $attributes = []): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => makePatient((int) $therapist->id)->id,
        'date' => '2026-07-25',
        'time' => '14:30:00',
        'timezone' => 'Asia/Beirut',
        'status' => 'scheduled',
        'location_type' => 'clinic',
        'therapist_location_id' => null,
        'reminder_job_id' => null,
        'reminder_sent_at' => null,
        ...$attributes,
    ]);
}

/**
 * A reminder log row as the send path leaves it: delivered an hour ago, for an appointment two
 * days ago (Past), unless overridden.
 *
 * @param  array<string, mixed>  $overrides
 */
function logRow(?User $therapist, array $overrides = []): AppointmentReminderMessage
{
    $at = now()->subHour();

    return AppointmentReminderMessage::query()->create(array_merge([
        'correlation_id' => (string) Str::uuid(),
        'source' => AppointmentReminderMessage::SOURCE_LIVE,
        'therapist_id' => $therapist?->id,
        'patient_name' => 'Rana Saleh',
        'appointment_date' => '2026-07-20',
        'appointment_time' => '14:30:00',
        'appointment_timezone' => 'Asia/Beirut',
        'template' => 'appointment_reminder',
        'status' => ReminderMessageStatus::Delivered,
        'occurred_at' => $at,
        'queued_at' => $at,
        'accepted_at' => $at,
        'sent_at' => $at,
        'delivered_at' => $at,
    ], $overrides));
}

/**
 * Message ids in the Past tab, in order.
 *
 * @return list<int>
 */
function logPastIds(User $therapist, string $search = ''): array
{
    return app(TherapistReminderReadRepository::class)
        ->paginatePast((int) $therapist->id, '2026-07-22', '10:00:00', $search, 1, 50)
        ->getCollection()
        ->map(static fn (AppointmentReminderMessage $message): int => (int) $message->id)
        ->all();
}

/**
 * Appointment ids in the Upcoming tab, in order.
 *
 * @return list<int>
 */
function logUpcomingIds(User $therapist, string $search = ''): array
{
    return app(TherapistReminderReadRepository::class)
        ->paginateUpcoming((int) $therapist->id, '2026-07-22', '10:00:00', $search, 1, 50)
        ->getCollection()
        ->map(static fn (AppointmentSchedule $appointment): int => (int) $appointment->id)
        ->all();
}

describe('scoping', function (): void {
    it('never returns another therapist\'s row from either tab', function (): void {
        $a = logTherapist();
        $b = logTherapist();
        $aAppointment = logAppointment($a, ['reminder_sent_at' => now()->subHour()]);
        $bAppointment = logAppointment($b, ['reminder_sent_at' => now()->subHour()]);
        logRow($a, ['appointment_schedule_id' => $aAppointment->id, 'appointment_date' => '2026-07-25', 'patient_name' => 'Rana Saleh']);
        logRow($b, ['appointment_schedule_id' => $bAppointment->id, 'appointment_date' => '2026-07-25', 'patient_name' => 'Karim Bitar']);
        $aPast = logRow($a, ['patient_name' => 'Rana Saleh']);
        $bPast = logRow($b, ['patient_name' => 'Karim Bitar']);

        expect(logUpcomingIds($a))->toBe([$aAppointment->id])
            ->and(logUpcomingIds($a, 'Karim'))->toBe([])
            ->and(logUpcomingIds($b, 'Karim'))->toBe([$bAppointment->id])
            ->and(logPastIds($a))->toBe([$aPast->id])
            ->and(logPastIds($a, 'Karim Bitar'))->toBe([])
            ->and(logPastIds($b, 'Karim'))->toBe([$bPast->id]);
    });

    it('shows a row with no therapist to nobody', function (): void {
        $a = logTherapist();
        logRow(null);

        expect(logPastIds($a))->toBe([]);
    });
});

describe('visibility', function (): void {
    it('hides superseded attempts closed as replaced or appointment_closed', function (): void {
        $a = logTherapist();
        logRow($a, ['appointment_schedule_id' => logAppointment($a)->id, 'status' => ReminderMessageStatus::Sent, 'closed_at' => now(), 'closed_reason' => 'replaced']);
        logRow($a, ['appointment_schedule_id' => logAppointment($a)->id, 'closed_at' => now(), 'closed_reason' => 'appointment_closed']);
        $pastStart = logRow($a, ['appointment_schedule_id' => logAppointment($a)->id, 'status' => ReminderMessageStatus::Sent, 'closed_at' => now(), 'closed_reason' => 'past_start']);

        expect(logPastIds($a))->toBe([$pastStart->id]);
    });

    it('shows a backfill row only when it has a patient name', function (): void {
        $a = logTherapist();
        $named = logRow($a, ['source' => AppointmentReminderMessage::SOURCE_BACKFILL, 'backfill_key' => 'bf-1', 'patient_name' => 'Rana Saleh']);
        logRow($a, ['source' => AppointmentReminderMessage::SOURCE_BACKFILL, 'backfill_key' => 'bf-2', 'patient_name' => null]);
        logRow($a, ['source' => AppointmentReminderMessage::SOURCE_BACKFILL, 'backfill_key' => 'bf-3', 'patient_name' => '  ']);

        expect(logPastIds($a))->toBe([$named->id])
            ->and(AppointmentReminderMessage::query()->count())->toBe(3);
    });

    it('shows only the latest row of a send window, and nothing when that row says no reminder went', function (): void {
        $a = logTherapist();
        $appointment = logAppointment($a);
        logRow($a, ['appointment_schedule_id' => $appointment->id, 'status' => ReminderMessageStatus::NotSent, 'occurred_at' => now()->subDays(3), 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null, 'closed_at' => now()->subDays(3), 'closed_reason' => 'opted_out']);
        $sent = logRow($a, ['appointment_schedule_id' => $appointment->id]);

        $other = logAppointment($a);
        logRow($a, ['appointment_schedule_id' => $other->id, 'appointment_date' => '2026-07-19', 'occurred_at' => now()->subDays(4)]);
        logRow($a, ['appointment_schedule_id' => $other->id, 'appointment_date' => '2026-07-19', 'status' => ReminderMessageStatus::NotSent, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null, 'closed_at' => now(), 'closed_reason' => 'no_contact']);

        expect(logPastIds($a))->toBe([$sent->id]);
    });

    it('breaks a tie on the same instant by id', function (): void {
        $a = logTherapist();
        $appointment = logAppointment($a);
        $first = logRow($a, ['appointment_schedule_id' => $appointment->id]);
        $second = logRow($a, ['appointment_schedule_id' => $appointment->id, 'occurred_at' => $first->occurred_at]);

        expect(logPastIds($a))->toBe([$second->id]);
    });

    it('keeps a row per day when the appointment moved to another day', function (): void {
        $a = logTherapist();
        $appointment = logAppointment($a);
        $before = logRow($a, ['appointment_schedule_id' => $appointment->id, 'appointment_date' => '2026-07-19', 'occurred_at' => now()->subDays(4)]);
        $after = logRow($a, ['appointment_schedule_id' => $appointment->id, 'appointment_date' => '2026-07-20']);

        expect(logPastIds($a))->toBe([$after->id, $before->id]);
    });

    it('keeps every row of a deleted appointment on its own', function (): void {
        $a = logTherapist();
        $first = logRow($a, ['appointment_schedule_id' => null, 'appointment_time' => '09:00:00', 'occurred_at' => now()->subHours(3)]);
        $second = logRow($a, ['appointment_schedule_id' => null]);

        expect(logPastIds($a))->toBe([$second->id, $first->id]);
    });

    it('does not let a hidden newer row hide the one before it', function (): void {
        $a = logTherapist();
        $appointment = logAppointment($a);
        $sent = logRow($a, ['appointment_schedule_id' => $appointment->id, 'occurred_at' => now()->subHours(2)]);
        logRow($a, ['appointment_schedule_id' => $appointment->id, 'status' => ReminderMessageStatus::NotSent, 'closed_at' => now(), 'closed_reason' => 'replaced']);

        expect(logPastIds($a))->toBe([$sent->id]);
    });
});

describe('past tab', function (): void {
    it('keeps only reminders that went out, for appointments that already started, newest first', function (): void {
        $a = logTherapist();
        $older = logRow($a, ['appointment_date' => '2026-07-18', 'appointment_time' => '16:00:00']);
        $earlierToday = logRow($a, ['appointment_date' => '2026-07-22', 'appointment_time' => '09:00:00', 'status' => ReminderMessageStatus::Read, 'read_at' => now()]);
        $atNow = logRow($a, ['appointment_date' => '2026-07-22', 'appointment_time' => '10:00:00', 'status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()]);
        $sent = logRow($a, ['appointment_date' => '2026-07-21', 'status' => ReminderMessageStatus::Sent, 'delivered_at' => null]);
        $noDate = logRow($a, ['appointment_date' => null, 'appointment_time' => null, 'occurred_at' => now()->subDays(30)]);
        // Not yet started, or no reminder reached WhatsApp: in no Past row.
        logRow($a, ['appointment_date' => '2026-07-22', 'appointment_time' => '10:30:00']);
        logRow($a, ['appointment_date' => '2026-07-17', 'status' => ReminderMessageStatus::Rejected, 'accepted_at' => null, 'rejected_at' => now()]);
        logRow($a, ['appointment_date' => '2026-07-16', 'status' => ReminderMessageStatus::NotSent, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null, 'closed_at' => now(), 'closed_reason' => 'no_contact']);

        expect(logPastIds($a))->toBe([$atNow->id, $earlierToday->id, $sent->id, $older->id, $noDate->id]);
    });

    it('shows a queued row of an appointment that already started in neither tab', function (): void {
        $a = logTherapist();
        $appointment = logAppointment($a, ['date' => '2026-07-22', 'time' => '09:00:00', 'reminder_job_id' => (string) Str::uuid()]);
        logRow($a, ['appointment_schedule_id' => $appointment->id, 'appointment_date' => '2026-07-22', 'appointment_time' => '09:00:00', 'status' => ReminderMessageStatus::Queued, 'accepted_at' => null, 'sent_at' => null, 'delivered_at' => null]);

        expect(logPastIds($a))->toBe([])
            ->and(logUpcomingIds($a))->toBe([]);
    });

    it('searches the patient name snapshot only, case-insensitively, with wildcards taken literally', function (): void {
        $a = logTherapist();
        $percent = logRow($a, ['patient_name' => '100% Mona', 'patient_file_no' => 'F-1', 'appointment_date' => '2026-07-21']);
        $plain = logRow($a, ['patient_name' => '100 Mona', 'appointment_date' => '2026-07-20']);
        $underscore = logRow($a, ['patient_name' => 'Ali_Nasser', 'appointment_date' => '2026-07-19']);
        $other = logRow($a, ['patient_name' => 'AliXNasser', 'recipient_name' => 'Rana Saleh', 'appointment_date' => '2026-07-18']);

        expect(logPastIds($a, '%'))->toBe([$percent->id])
            ->and(logPastIds($a, '0% m'))->toBe([$percent->id])
            ->and(logPastIds($a, 'ali_'))->toBe([$underscore->id])
            ->and(logPastIds($a, 'MONA'))->toBe([$percent->id, $plain->id])
            ->and(logPastIds($a, 'F-1'))->toBe([])
            ->and(logPastIds($a, 'Rana'))->toBe([])
            ->and(logPastIds($a, '\\'))->toBe([])
            ->and($other->exists)->toBeTrue();
    });

    it('builds the row from the snapshot, in the practice zone, with none of the private fields', function (): void {
        $a = logTherapist('America/New_York');
        logRow($a, [
            'job_id' => 'job-secret-123',
            'recipient_kind' => 'guardian',
            'recipient_name' => 'Hala Saleh',
            'recipient_phone' => '+96170123456',
            'recipient_hash' => str_repeat('ab', 32),
            'recipient_masked' => '+961 70 *** 456',
            'patient_file_no' => 'F-77',
            'location_type' => 'clinic',
            'location_label' => 'Hamra clinic',
            'template' => 'appointment_reminder',
            'template_copy_version' => str_repeat('c', 64),
            'rendered_text' => 'Secret reminder body for Rana',
            'body_parameters' => ['Secret param one'],
            'wamid' => 'wamid.HBgSECRETID',
            'status' => ReminderMessageStatus::Failed,
            'delivered_at' => null,
            'failed_at' => now(),
            'sent_at' => null,
            'accepted_at' => Carbon::create(2026, 7, 22, 8, 0, 0, 'Asia/Beirut'),
            'error_code' => '131042',
            'error_title' => 'Business eligibility payment issue',
            'pricing_category' => 'utility_secret',
            'pricing_model' => 'PMP_SECRET',
            'billable' => true,
        ]);

        $rows = app(TherapistReminderLogService::class)->past((int) $a->id, '', 1);
        /** @var TherapistReminderRowData $row */
        $row = $rows->getCollection()->first();
        $json = (string) json_encode($row);

        expect($rows->total())->toBe(1)
            ->and($row->patientName)->toBe('Rana Saleh')
            ->and($row->appointmentLabel)->toBe('Mon, Jul 20, 2026 at 2:30 PM')
            ->and($row->locationLabel)->toBe('Hamra clinic')
            ->and($row->label)->toBe(TherapistReminderLabel::NotDelivered)
            // Sent only through accepted_at: 08:00 Beirut is 01:00 in New York.
            ->and($row->steps[1]->time)->toBe('Jul 22, 1:00 AM')
            ->and($row->steps[2]->label)->toBe('Not delivered')
            ->and($row->steps[2]->problem)->toBeTrue();

        foreach ([
            'Secret reminder body', 'Secret param', '+96170123456', '70123456', '*** 456', str_repeat('ab', 32), 'wamid', 'HBgSECRETID',
            '131042', 'Business eligibility', 'appointment_reminder', str_repeat('c', 64), 'utility_secret', 'PMP_SECRET', 'job-secret-123',
            'Hala', 'F-77',
        ] as $forbidden) {
            expect($json)->not->toContain($forbidden);
        }
    });

    it('labels a private session and a missing location', function (): void {
        $a = logTherapist();
        logRow($a, ['location_type' => 'private', 'location_label' => 'Home of Rana', 'appointment_date' => '2026-07-21']);
        logRow($a, ['location_type' => 'clinic', 'location_label' => null, 'appointment_date' => '2026-07-20', 'appointment_time' => null]);

        $rows = app(TherapistReminderLogService::class)->past((int) $a->id, '', 1)->getCollection();

        expect($rows->map(static fn (TherapistReminderRowData $row): string => $row->locationLabel)->all())->toBe(['Private session', 'Clinic'])
            ->and($rows[1]->appointmentLabel)->toBe('Mon, Jul 20, 2026');
    });
});

describe('upcoming tab', function (): void {
    it('attaches only the row of this exact date and time until the reminder is sent', function (): void {
        $a = logTherapist();
        // Armed, with a row from when the appointment was at another time of the same day.
        $moved = logAppointment($a, ['time' => '16:00:00', 'reminder_job_id' => (string) Str::uuid()]);
        logRow($a, ['appointment_schedule_id' => $moved->id, 'appointment_date' => '2026-07-25', 'appointment_time' => '14:30:00', 'status' => ReminderMessageStatus::Read, 'read_at' => now()]);
        // Not armed, with only an old-time row: not shown.
        $stale = logAppointment($a, ['time' => '17:00:00']);
        logRow($a, ['appointment_schedule_id' => $stale->id, 'appointment_date' => '2026-07-25', 'appointment_time' => '15:00:00']);

        $rows = app(TherapistReminderLogService::class)->upcoming((int) $a->id, '', 1)->getCollection();

        expect(logUpcomingIds($a))->toBe([$moved->id])
            ->and($rows->first()->label)->toBe(TherapistReminderLabel::Scheduled)
            ->and($rows->first()->appointmentLabel)->toBe('Sat, Jul 25, 2026 at 4:00 PM');
    });

    it('shows a sent appointment whose log row is missing as Sent, from the appointment marker', function (): void {
        $a = logTherapist();
        logAppointment($a, ['reminder_sent_at' => Carbon::create(2026, 7, 22, 9, 30, 0, 'Asia/Beirut')]);

        $row = app(TherapistReminderLogService::class)->upcoming((int) $a->id, '', 1)->getCollection()->first();

        expect($row->label)->toBe(TherapistReminderLabel::Sent)
            ->and($row->steps[1]->time)->toBe('Jul 22, 9:30 AM');
    });
});

describe('status filters and counts', function (): void {
    /**
     * One Past row per label, and two sent rows either side of the cutoff (07:00 for now 10:00).
     *
     * @return array<string, AppointmentReminderMessage>
     */
    function logRowsByLabel(User $therapist): array
    {
        $cutoff = now()->subHours(3);

        return [
            'read' => logRow($therapist, ['patient_name' => 'Read One', 'appointment_date' => '2026-07-21', 'status' => ReminderMessageStatus::Read, 'read_at' => now()]),
            'delivered' => logRow($therapist, ['patient_name' => 'Delivered One', 'appointment_date' => '2026-07-20']),
            'sent' => logRow($therapist, ['patient_name' => 'Sent One', 'appointment_date' => '2026-07-19', 'status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'accepted_at' => $cutoff->copy()->addSecond(), 'sent_at' => $cutoff->copy()->addSecond()]),
            'stuck' => logRow($therapist, ['patient_name' => 'Stuck One', 'appointment_date' => '2026-07-18', 'status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'accepted_at' => $cutoff->copy(), 'sent_at' => $cutoff->copy()]),
            'failed' => logRow($therapist, ['patient_name' => 'Failed One', 'appointment_date' => '2026-07-17', 'status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()]),
        ];
    }

    /**
     * @return list<int>
     */
    function logPastIdsWithLabel(User $therapist, TherapistReminderLabel $label, string $search = ''): array
    {
        return app(TherapistReminderReadRepository::class)
            ->paginatePast((int) $therapist->id, '2026-07-22', '10:00:00', $search, 1, 50, $label, now()->subHours(3))
            ->getCollection()
            ->map(static fn (AppointmentReminderMessage $message): int => (int) $message->id)
            ->all();
    }

    it('filters Past by label: Not delivered is failed only, No confirmation yet takes the cutoff as at-or-before', function (): void {
        $a = logTherapist();
        $rows = logRowsByLabel($a);

        expect(logPastIdsWithLabel($a, TherapistReminderLabel::Read))->toBe([$rows['read']->id])
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::Delivered))->toBe([$rows['delivered']->id])
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::Sent))->toBe([$rows['sent']->id])
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::NotDelivered))->toBe([$rows['failed']->id])
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::NoConfirmation))->toBe([$rows['stuck']->id])
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::Scheduled))->toBe([])
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::NotDelivered, 'stuck'))->toBe([])
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::NoConfirmation, 'stuck'))->toBe([$rows['stuck']->id]);
    });

    it('moves a No confirmation yet row on to Delivered or Read when the report comes late', function (): void {
        $a = logTherapist();
        $rows = logRowsByLabel($a);
        $service = app(TherapistReminderLogService::class);
        $label = static fn (): string => collect($service->past((int) $a->id, 'stuck', 1)->items())->first()->label->value;

        expect($label())->toBe('no_confirmation');

        $rows['stuck']->update(['status' => ReminderMessageStatus::Delivered, 'delivered_at' => now()]);
        expect($label())->toBe('delivered')
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::NoConfirmation))->toBe([])
            ->and(logPastIdsWithLabel($a, TherapistReminderLabel::Delivered))->toBe([$rows['delivered']->id, $rows['stuck']->id]);

        $rows['stuck']->update(['status' => ReminderMessageStatus::Read, 'read_at' => now()]);
        expect($label())->toBe('read');
    });

    it('takes the cutoff as an instant, whatever zone it comes in', function (): void {
        $a = logTherapist();
        $rows = logRowsByLabel($a);
        $cutoffInNewYork = now()->subHours(3)->setTimezone('America/New_York');

        $ids = app(TherapistReminderReadRepository::class)
            ->paginatePast((int) $a->id, '2026-07-22', '10:00:00', '', 1, 50, TherapistReminderLabel::NoConfirmation, $cutoffInNewYork)
            ->getCollection()
            ->map(static fn (AppointmentReminderMessage $message): int => (int) $message->id)
            ->all();

        expect($ids)->toBe([$rows['stuck']->id]);
    });

    it('needs a cutoff to filter by status', function (): void {
        $a = logTherapist();

        app(TherapistReminderReadRepository::class)->paginatePast((int) $a->id, '2026-07-22', '10:00:00', '', 1, 50, TherapistReminderLabel::Sent);
    })->throws(InvalidArgumentException::class);

    it('counts Past per label in one query, with the search, for the owner only', function (): void {
        $a = logTherapist();
        $b = logTherapist();
        logRowsByLabel($a);
        logRowsByLabel($b);
        // Not Past: not started yet, or no reminder went.
        logRow($a, ['appointment_date' => '2026-07-23']);
        logRow($a, ['appointment_date' => '2026-07-16', 'status' => ReminderMessageStatus::Rejected, 'accepted_at' => null, 'rejected_at' => now()]);
        $repository = app(TherapistReminderReadRepository::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $counts = $repository->countPast((int) $a->id, '2026-07-22', '10:00:00', '', now()->subHours(3));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($counts)->toBe(['all' => 5, 'not_delivered' => 1, 'no_confirmation' => 1, 'sent' => 1, 'delivered' => 1, 'read' => 1])
            ->and($queries)->toBe(1)
            ->and($repository->countPast((int) $a->id, '2026-07-22', '10:00:00', 'one', now()->subHours(3)))->toBe(['all' => 5, 'not_delivered' => 1, 'no_confirmation' => 1, 'sent' => 1, 'delivered' => 1, 'read' => 1])
            ->and($repository->countPast((int) $a->id, '2026-07-22', '10:00:00', 'stuck', now()->subHours(3)))->toBe(['all' => 1, 'not_delivered' => 0, 'no_confirmation' => 1, 'sent' => 0, 'delivered' => 0, 'read' => 0])
            ->and($repository->countPast((int) $a->id, '2026-07-22', '10:00:00', 'failed', now()->subHours(3)))->toBe(['all' => 1, 'not_delivered' => 1, 'no_confirmation' => 0, 'sent' => 0, 'delivered' => 0, 'read' => 0])
            ->and(app(TherapistReminderLogService::class)->pastCounts((int) $a->id, '')->count(TherapistReminderLabel::NotDelivered))->toBe(1)
            ->and(app(TherapistReminderLogService::class)->pastCounts((int) $a->id, '')->count(TherapistReminderLabel::NoConfirmation))->toBe(1);
    });

    it('limits Past and its counts to the same date range, from the given start', function (): void {
        $a = logTherapist();
        // Now is Wed Jul 22 10:00; seven days back is Jul 15 10:00.
        $inside = logRow($a, ['patient_name' => 'Inside One', 'appointment_date' => '2026-07-15', 'appointment_time' => '10:00:00']);
        $outside = logRow($a, ['patient_name' => 'Outside One', 'appointment_date' => '2026-07-15', 'appointment_time' => '09:59:00', 'status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()]);
        $noDate = logRow($a, ['patient_name' => 'Undated One', 'appointment_date' => null, 'appointment_time' => null]);
        $repository = app(TherapistReminderReadRepository::class);
        $since = now()->subDays(7)->toImmutable();
        $ids = static fn (?CarbonInterface $from, ?TherapistReminderLabel $label = null): array => $repository
            ->paginatePast((int) $a->id, '2026-07-22', '10:00:00', '', 1, 50, $label, now()->subHours(3), $from)
            ->getCollection()
            ->map(static fn (AppointmentReminderMessage $message): int => (int) $message->id)
            ->all();

        expect($ids($since))->toBe([$inside->id])
            ->and($ids($since, TherapistReminderLabel::NotDelivered))->toBe([])
            ->and($ids(null))->toBe([$inside->id, $outside->id, $noDate->id])
            ->and($repository->countPast((int) $a->id, '2026-07-22', '10:00:00', '', now()->subHours(3), $since))
            ->toBe(['all' => 1, 'not_delivered' => 0, 'no_confirmation' => 0, 'sent' => 0, 'delivered' => 1, 'read' => 0])
            ->and($repository->countPast((int) $a->id, '2026-07-22', '10:00:00', '', now()->subHours(3)))
            ->toBe(['all' => 3, 'not_delivered' => 1, 'no_confirmation' => 0, 'sent' => 0, 'delivered' => 2, 'read' => 0]);
    });

    it('filters and counts Upcoming Not delivered and No confirmation yet like the service labels them', function (): void {
        $a = logTherapist();
        $stuck = now()->subHours(3);
        $failed = logAppointment($a, ['time' => '09:00:00', 'reminder_sent_at' => now()->subHour()]);
        logRow($a, ['appointment_schedule_id' => $failed->id, 'appointment_date' => '2026-07-25', 'status' => ReminderMessageStatus::Failed, 'delivered_at' => null, 'failed_at' => now()]);
        $atCutoff = logAppointment($a, ['time' => '10:00:00', 'reminder_sent_at' => $stuck]);
        logRow($a, ['appointment_schedule_id' => $atCutoff->id, 'appointment_date' => '2026-07-25', 'status' => ReminderMessageStatus::Sent, 'delivered_at' => null, 'accepted_at' => $stuck, 'sent_at' => $stuck]);
        $fresh = logAppointment($a, ['time' => '11:00:00', 'reminder_sent_at' => now()->subHour()]);
        logRow($a, ['appointment_schedule_id' => $fresh->id, 'appointment_date' => '2026-07-25', 'status' => ReminderMessageStatus::Sent, 'delivered_at' => null]);
        $markerOnly = logAppointment($a, ['time' => '12:00:00', 'reminder_sent_at' => $stuck]);
        $delivered = logAppointment($a, ['time' => '13:00:00', 'reminder_sent_at' => $stuck]);
        logRow($a, ['appointment_schedule_id' => $delivered->id, 'appointment_date' => '2026-07-25']);

        $service = app(TherapistReminderLogService::class);
        $labels = $service->upcoming((int) $a->id, '', 1)->getCollection()->map(static fn (TherapistReminderRowData $row): string => $row->label->value)->all();
        $ids = static fn (TherapistReminderLabel $label): array => app(TherapistReminderReadRepository::class)
            ->paginateUpcoming((int) $a->id, '2026-07-22', '10:00:00', '', 1, 50, $label, now()->subHours(3))
            ->getCollection()
            ->map(static fn (AppointmentSchedule $appointment): int => (int) $appointment->id)
            ->all();
        $repository = app(TherapistReminderReadRepository::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $counts = $repository->countUpcoming((int) $a->id, '2026-07-22', '10:00:00', '', now()->subHours(3));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($labels)->toBe(['not_delivered', 'no_confirmation', 'sent', 'no_confirmation', 'delivered'])
            ->and($ids(TherapistReminderLabel::NotDelivered))->toBe([$failed->id])
            ->and($ids(TherapistReminderLabel::NoConfirmation))->toBe([$atCutoff->id, $markerOnly->id])
            ->and($counts)->toBe(['not_delivered' => 1, 'no_confirmation' => 2])
            ->and($queries)->toBe(1)
            ->and($service->upcomingCounts((int) $a->id, '')->notDelivered)->toBe(1)
            ->and($service->upcomingCounts((int) $a->id, '')->noConfirmation)->toBe(2)
            ->and($service->upcoming((int) $a->id, '', 1, TherapistReminderLabel::NotDelivered)->total())->toBe(1)
            ->and($service->upcoming((int) $a->id, '', 1, TherapistReminderLabel::NoConfirmation)->total())->toBe(2)
            // Any other status is not an Upcoming filter.
            ->and($service->upcoming((int) $a->id, '', 1, TherapistReminderLabel::Delivered)->total())->toBe(5);
    });
});

describe('patient link', function (): void {
    it('selects the patient id only while the patient is still the therapist own', function (): void {
        $a = logTherapist();
        $b = logTherapist();
        $owned = makePatient((int) $a->id);
        $removed = makePatient((int) $a->id);
        $foreign = makePatient((int) $b->id);
        $past = [
            'owned' => logRow($a, ['patient_id' => $owned->id, 'appointment_date' => '2026-07-21']),
            'removed' => logRow($a, ['patient_id' => $removed->id, 'appointment_date' => '2026-07-20']),
            'foreign' => logRow($a, ['patient_id' => $foreign->id, 'appointment_date' => '2026-07-19']),
            'none' => logRow($a, ['patient_id' => null, 'appointment_date' => '2026-07-18']),
        ];
        $upcoming = [
            'owned' => logAppointment($a, ['patient_id' => $owned->id, 'time' => '09:00:00', 'reminder_sent_at' => now()->subHour()]),
            'removed' => logAppointment($a, ['patient_id' => $removed->id, 'time' => '10:00:00', 'reminder_sent_at' => now()->subHour()]),
            'foreign' => logAppointment($a, ['patient_id' => $foreign->id, 'time' => '11:00:00', 'reminder_sent_at' => now()->subHour()]),
        ];
        $removed->delete();
        $repository = app(TherapistReminderReadRepository::class);

        $pastLinks = $repository->paginatePast((int) $a->id, '2026-07-22', '10:00:00', '', 1, 50)->getCollection()
            ->mapWithKeys(static fn (AppointmentReminderMessage $message): array => [(int) $message->id => $message->getAttribute('linkable_patient_id')])->all();
        $upcomingLinks = $repository->paginateUpcoming((int) $a->id, '2026-07-22', '10:00:00', '', 1, 50)->getCollection()
            ->mapWithKeys(static fn (AppointmentSchedule $appointment): array => [(int) $appointment->id => $appointment->getAttribute('linkable_patient_id')])->all();

        expect($pastLinks[$past['owned']->id])->toBe($owned->id)
            ->and($pastLinks[$past['removed']->id])->toBeNull()
            ->and($pastLinks[$past['foreign']->id])->toBeNull()
            ->and($pastLinks[$past['none']->id])->toBeNull()
            ->and($upcomingLinks[$upcoming['owned']->id])->toBe($owned->id)
            ->and($upcomingLinks[$upcoming['removed']->id])->toBeNull()
            ->and($upcomingLinks[$upcoming['foreign']->id])->toBeNull();

        // The row DTO carries only an encrypted patient id, never the raw id.
        $row = app(TherapistReminderLogService::class)->past((int) $a->id, '', 1)->getCollection()->first();
        $json = (string) json_encode($row);

        expect($row->patientId)->not->toBeNull()->not->toBe((string) $owned->id)
            ->and($json)->not->toContain('"patient_id":')
            ->and($json)->not->toContain('linkable');
    });
});
