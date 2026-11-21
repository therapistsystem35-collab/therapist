<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dev only, never registered in DatabaseSeeder, and refuses to run outside the local environment.
 * Seeds ~30 WhatsApp messages of every type and status for the admin WhatsApp Messages page
 * (/admin-dashboard/whatsapp-messages), all inside its default 7-day period, to check the table's
 * layout with realistic data: long therapist names, Arabic clinic addresses, failure reasons.
 *
 * Reminders get a reminder log row joined on the wamid, with no appointment behind it, so nothing
 * shows on a calendar and no reminder job can pick it up. Three demo therapists are created once
 * (by email) and kept between runs.
 *
 * Re-runnable: every outbound row it creates has a recipient_hash starting with "demoadminmsg" and
 * every reminder log row a wamid starting with "demo-admin-msg-". A run first deletes those rows,
 * then inserts again. Nothing else is touched.
 *
 *   docker exec myproject-app-1 php artisan db:seed --class=DemoAdminWhatsAppMessagesSeeder
 */
class DemoAdminWhatsAppMessagesSeeder extends Seeder
{
    private const string WAMID_MARK = 'demo-admin-msg-';

    private const string HASH_MARK = 'demoadminmsg';

    private const string PATIENT_THERAPIST_EMAIL = 'physio@example.com';

    /** email => [first, middle, last, practice or null for private] */
    private const array THERAPISTS = [
        'demo-wa-messages-therapist-1@example.com' => ['Mohammad Ali', 'Abdul Elah', 'Alaaeddine', 'Rehab and beyond'],
        'demo-wa-messages-therapist-2@example.com' => ['Rana', null, 'Haddad', 'Hamra Physio Center'],
        'demo-wa-messages-therapist-3@example.com' => ['Karim', null, 'El Khoury', null],
    ];

    private const array ADDRESSES = [
        'صربيا - حي المرج - الشارع العام - جانب ألبان و أجبان المازن',
        'بيروت - الحمرا - شارع المقدسي - بناية الريحاني، الطابق الثالث',
        'Hamra Clinic',
        'Jounieh - Main Road, Kassab Bldg, 2nd floor, next to Byblos Bank',
        'طرابلس - الضم والفرز - مقابل مطعم الشمس',
    ];

    /** [error_code, error_title, error_message] for failures after Meta accepted the message. */
    private const array FAILURES = [
        ['131026', 'Message undeliverable', 'Message undeliverable: the recipient may not be on WhatsApp or has not accepted the latest terms.'],
        ['131049', 'This message was not delivered to maintain healthy ecosystem engagement.', 'Meta chose not to deliver this message.'],
        ['131047', 'Re-engagement message', 'More than 24 hours have passed since the recipient last replied to the sender number.'],
    ];

    /** Codes for messages that never left: the app or Meta refused them before a wamid. */
    private const array NOT_SENT = [
        ['190', 'Error validating access token: Session has expired.', 'OAuthException'],
        ['invalid_number', null, null],
        ['131030', 'Recipient phone number not in allowed list', 'Add recipient phone number to recipient list and try again.'],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->error('DemoAdminWhatsAppMessagesSeeder only runs in the local environment.');

            return;
        }

        $owner = User::query()->where('email', self::PATIENT_THERAPIST_EMAIL)->firstOrFail();
        $patients = Patient::query()->where('therapist_id', $owner->id)->with('user')->get()
            ->filter(fn (Patient $p): bool => $p->user !== null)->values();

        if ($patients->count() < 8) {
            $this->command?->error('The demo therapist needs at least 8 patients with users.');

            return;
        }

        DB::transaction(function () use ($owner, $patients): void {
            $therapists = [...$this->therapists(), [$owner, 'Physio Demo Clinic']];
            $this->purge();
            $this->seed($therapists, $patients->all());
        });

        $this->command?->info('Seeded 30 demo WhatsApp messages for the admin Messages page.');
    }

    /** @return list<array{0: User, 1: string|null}> */
    private function therapists(): array
    {
        $rows = [];

        foreach (self::THERAPISTS as $email => [$first, $middle, $last, $practice]) {
            $user = User::query()->where('email', $email)->first()
                ?? User::factory()->therapist()->create([
                    'email' => $email,
                    'first_name' => $first,
                    'middle_name' => $middle,
                    'last_name' => $last,
                ]);
            $rows[] = [$user, $practice];
        }

        return $rows;
    }

    private function purge(): void
    {
        OutboundMessage::query()->where('recipient_hash', 'like', self::HASH_MARK.'%')->delete();
        AppointmentReminderMessage::query()->where('wamid', 'like', self::WAMID_MARK.'%')->delete(); // events cascade
    }

    /**
     * @param  list<array{0: User, 1: string|null}>  $therapists
     * @param  list<Patient>  $patients
     */
    private function seed(array $therapists, array $patients): void
    {
        mt_srand(20261116);
        $now = CarbonImmutable::now();

        // [type, status, minutes ago it was sent, therapist index or null, hours from send to appointment]
        $plan = [
            ['reminder_clinic', 'sent', 6, 0, 24],
            ['otp', 'delivered', 14, null, null],
            ['reminder_clinic', 'delivered', 38, 0, 25],
            ['reminder_private', 'read', 55, 2, 24],
            ['login_ready', 'read', 80, null, null],
            ['reminder_clinic', 'failed', 130, 1, 24],
            ['activation', 'not_sent', 190, 1, null],
            ['reminder_clinic', 'read', 260, 3, 26],
            ['reminder_clinic', 'queued', 300, 0, 22],
            ['auto_reply', 'read', 420, null, null],
            ['reminder_clinic', 'delivered', 610, 1, 48],
            ['reminder_private', 'failed', 730, 2, 24],
            ['subscription_expiry', 'read', 760, 0, null],
            ['reminder_clinic', 'read', 900, 0, 30],
            ['booking_confirmed', 'delivered', 1050, 3, null],
            ['reminder_clinic', 'read', 1300, 3, 24],
            ['otp', 'not_sent', 1450, null, null],
            ['reminder_clinic', 'delivered', 1700, 0, 24],
            ['reminder_clinic', 'read', 2100, 1, 24],
            ['activation', 'read', 2500, 3, null],
            ['reminder_private', 'delivered', 2900, 2, 72],
            ['reminder_clinic', 'failed', 3300, 0, 24],
            ['account_locked', 'delivered', 3700, null, null],
            ['reminder_clinic', 'read', 4300, 3, 24],
            ['login_ready', 'sent', 4900, null, null],
            ['reminder_clinic', 'read', 5600, 1, 24],
            ['subscription_expiry', 'not_sent', 6200, 2, null],
            ['reminder_clinic', 'delivered', 7000, 0, 24],
            ['reminder_private', 'read', 7800, 2, 24],
            ['reminder_clinic', 'failed', 8600, 3, 24],
        ];

        $failIdx = 0;
        $notSentIdx = 0;

        foreach ($plan as $i => [$type, $kind, $minutesAgo, $therapistIdx, $leadHours]) {
            $patient = $patients[$i % count($patients)];
            [$therapist, $practice] = $therapistIdx !== null ? $therapists[$therapistIdx] : [null, null];
            $queued = $now->subMinutes($minutesAgo)->subSeconds(mt_rand(0, 50));
            $wamid = $kind === 'not_sent' || $kind === 'queued' ? null : self::WAMID_MARK.Str::uuid();

            $times = $this->times($kind, $queued);
            $error = match ($kind) {
                'failed' => self::FAILURES[$failIdx++ % count(self::FAILURES)],
                'not_sent' => self::NOT_SENT[$notSentIdx++ % count(self::NOT_SENT)],
                default => [null, null, null],
            };

            $isReminder = str_starts_with($type, 'reminder_');
            $recipient = match ($type) {
                'subscription_expiry', 'booking_confirmed' => $therapist,
                'auto_reply' => null,
                default => $patient->user,
            };

            if ($isReminder && $wamid !== null) {
                $this->reminder($wamid, $type === 'reminder_private', $therapist, $practice, $patient, $i, $queued, $times, $error, $leadHours);
            }

            $row = new OutboundMessage;
            $row->forceFill([
                'therapist_id' => $therapist?->id,
                'user_id' => $isReminder ? null : $recipient?->id,
                'channel' => 'whatsapp',
                'provider' => 'meta',
                'template_key' => $type,
                'context_type' => $isReminder ? MessageContext::APPOINTMENT : ($recipient !== null ? MessageContext::USER : null),
                'context_id' => $isReminder ? null : $recipient?->id,
                'recipient_hash' => self::HASH_MARK.str_pad((string) $i, 52, '0', STR_PAD_LEFT),
                'provider_sid' => $wamid,
                'status' => $kind === 'not_sent' ? OutboundMessage::STATUS_FAILED : $kind,
                'error_code' => $error[0],
                'error_title' => $error[1],
                'error_message' => $error[2],
                'pricing_category' => $wamid !== null ? ($type === 'otp' ? 'authentication' : 'utility') : null,
                'billable' => $wamid !== null ? true : null,
                'queued_at' => $queued,
                'sent_at' => $times['sent'],
                'delivered_at' => $times['delivered'],
                'read_at' => $times['read'],
                'failed_at' => $times['failed'],
                'last_status_at' => $times['read'] ?? $times['failed'] ?? $times['delivered'] ?? $times['sent'],
                'created_at' => $queued,
                'updated_at' => $times['read'] ?? $times['failed'] ?? $times['delivered'] ?? $times['sent'] ?? $queued,
            ])->save();
        }
    }

    /**
     * The status times for a kind of row. Reads come minutes to hours after delivery, so some land
     * on the next day; a few deliveries arrive late too (phone was off).
     *
     * @return array{sent: CarbonImmutable|null, delivered: CarbonImmutable|null, read: CarbonImmutable|null, failed: CarbonImmutable|null}
     */
    private function times(string $kind, CarbonImmutable $queued): array
    {
        $now = CarbonImmutable::now();
        $cap = static fn (CarbonImmutable $at): CarbonImmutable => $at->greaterThan($now) ? $now->subSeconds(mt_rand(5, 60)) : $at;
        $sent = in_array($kind, ['queued', 'not_sent'], true) ? null : $queued->addSeconds(mt_rand(1, 4));
        $delivered = in_array($kind, ['delivered', 'read'], true) ? $cap($sent->addSeconds(mt_rand(0, 3) === 0 ? mt_rand(3 * 3600, 9 * 3600) : mt_rand(3, 400))) : null;
        $read = $kind === 'read' ? $cap($delivered->addSeconds(mt_rand(60, 14 * 3600))) : null;
        $failed = match ($kind) {
            'failed' => $sent->addSeconds(mt_rand(2, 90)),
            'not_sent' => $queued->addSeconds(mt_rand(1, 3)),
            default => null,
        };

        return ['sent' => $sent, 'delivered' => $delivered, 'read' => $read, 'failed' => $failed];
    }

    /**
     * @param  array{sent: CarbonImmutable|null, delivered: CarbonImmutable|null, read: CarbonImmutable|null, failed: CarbonImmutable|null}  $times
     * @param  array{0: string|null, 1: string|null, 2: string|null}  $error
     */
    private function reminder(string $wamid, bool $private, User $therapist, ?string $practice, Patient $patient, int $i, CarbonImmutable $queued, array $times, array $error, int $leadHours): void
    {
        // Appointments on the quarter hour, Lebanon time.
        $appointment = $queued->setTimezone('Asia/Beirut')->addHours($leadHours);
        $appointment = $appointment->setTime((int) $appointment->format('G'), intdiv((int) $appointment->format('i'), 15) * 15);
        $guardian = $i % 7 === 3;
        $patientName = $patient->user->fullName();
        $phone = (string) $patient->user->phone;

        $row = new AppointmentReminderMessage;
        $row->forceFill([
            'correlation_id' => (string) Str::uuid(),
            'source' => AppointmentReminderMessage::SOURCE_LIVE,
            'therapist_id' => $therapist->id,
            'therapist_name' => $therapist->fullName(),
            'practice_name' => $private ? null : $practice,
            'patient_id' => $patient->id,
            'patient_name' => $patientName,
            'patient_file_no' => 'P-'.str_pad((string) (100 + $patient->id), 4, '0', STR_PAD_LEFT),
            'recipient_user_id' => $patient->user_id,
            'recipient_kind' => $guardian ? 'guardian' : 'patient',
            'recipient_name' => $guardian ? 'Hiba '.Str::afterLast($patientName, ' ') : $patientName,
            'recipient_phone' => $phone,
            'recipient_masked' => LogRedactor::maskPhone($phone),
            'appointment_date' => $appointment->toDateString(),
            'appointment_time' => $appointment->format('H:i:s'),
            'appointment_timezone' => 'Asia/Beirut',
            'location_type' => $private ? 'home' : 'clinic',
            'location_label' => $private ? null : self::ADDRESSES[$i % count(self::ADDRESSES)],
            'template' => $private ? 'appointment_reminder_private' : 'appointment_reminder',
            'wamid' => $wamid,
            'attempts' => 1,
            'occurred_at' => $queued,
            'queued_at' => $queued,
            'accepted_at' => $times['sent'],
            'sent_at' => $times['sent'],
            'delivered_at' => $times['delivered'],
            'read_at' => $times['read'],
            'failed_at' => $times['failed'],
            'error_code' => $error[0],
            'error_title' => $error[1],
            'error_message' => $error[2],
        ]);
        ReminderMessageStatusResolver::refresh($row);
        $row->save();
    }
}
