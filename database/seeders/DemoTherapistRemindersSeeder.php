<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dev only, never registered in DatabaseSeeder. Seeds ~60 past WhatsApp reminders (and their
 * completed appointments) for the demo therapist, to see the Reminders page's Past tab with data.
 *
 * Re-runnable: every row it creates has a wamid starting with "demo-seed-". A run first deletes
 * those rows and the appointments they point at, then inserts again. Nothing else is touched.
 *
 *   php artisan db:seed --class=DemoTherapistRemindersSeeder
 */
class DemoTherapistRemindersSeeder extends Seeder
{
    private const string MARK = 'demo-seed-';

    private const string THERAPIST_EMAIL = 'physio@example.com';

    private const array HOURS = ['09:00:00', '09:45:00', '10:30:00', '11:15:00', '12:00:00', '14:00:00', '14:45:00', '15:30:00', '16:15:00', '17:00:00'];

    public function run(): void
    {
        $therapist = User::query()->where('email', self::THERAPIST_EMAIL)->firstOrFail();
        $patients = Patient::query()->where('therapist_id', $therapist->id)->with('user')->get()->filter(fn (Patient $p) => $p->user !== null)->values();
        if ($patients->count() < 8) {
            $this->command?->error('Therapist needs at least 8 patients with users.');

            return;
        }

        DB::transaction(function () use ($therapist, $patients): void {
            $this->purge();
            $this->seed($therapist, $patients->all());
        });
    }

    private function purge(): void
    {
        $query = AppointmentReminderMessage::query()->where('wamid', 'like', self::MARK.'%');
        $appointmentIds = (clone $query)->whereNotNull('appointment_schedule_id')->pluck('appointment_schedule_id')->all();
        $query->delete(); // events cascade
        if ($appointmentIds !== []) {
            AppointmentSchedule::query()->whereIn('id', $appointmentIds)->delete();
        }
    }

    /** @param  list<Patient>  $patients */
    private function seed(User $therapist, array $patients): void
    {
        mt_srand(20261114);
        $now = Carbon::now();

        // 60 rows: 2 same-day (the only ones young enough to stay "Sent"), 8 in days 1-6,
        // 20 in days 8-29, 30 in days 31-59.
        $statuses = array_merge(
            array_fill(0, 23, 'read'), array_fill(0, 19, 'delivered'),
            array_fill(0, 10, 'noconf'), array_fill(0, 6, 'failed'),
        );
        mt_srand(7);
        shuffle($statuses);
        mt_srand(20261114);

        $plan = [['sent', 0, $now->copy()->subMinutes(20)], ['sent', 0, $now->copy()->subMinutes(50)]];
        $days = [...range(1, 6), 2, 5, ...range(8, 27), 12, 20, ...range(31, 59), 40];
        $days = array_slice($days, 0, 58);
        sort($days);
        foreach ($days as $i => $day) {
            $time = self::HOURS[($i * 3 + $day) % count(self::HOURS)];
            $plan[] = [array_shift($statuses), $day, $now->copy()->subDays($day)->setTimeFromTimeString($time)];
        }

        $failures = [
            ['131026', 'Message undeliverable', 'Message undeliverable: the recipient may not be on WhatsApp or has not accepted the latest terms.'],
            ['131047', 'Re-engagement message', 'Re-engagement message: more than 24 hours have passed since the customer last replied.'],
            ['131026', 'Message undeliverable', 'Message undeliverable: the recipient may not be on WhatsApp or has not accepted the latest terms.'],
        ];
        $lateDone = 0;
        $failIdx = 0;

        foreach ($plan as $i => [$kind, $day, $start]) {
            $patient = $patients[$i % count($patients)];
            $date = $start->toDateString();
            $time = $start->format('H:i:s');
            $appointment = AppointmentSchedule::withoutEvents(fn () => AppointmentSchedule::factory()->completed()->clinic()->create([
                'therapist_id' => $therapist->id,
                'patient_id' => $patient->id,
                'date' => $date,
                'time' => $time,
                'timezone' => 'Asia/Beirut',
                'duration' => 45,
                'therapist_location_id' => null,
                'reminder_job_id' => null,
                'reminder_sent_at' => null,
            ]));

            $sent = $day === 0 ? $now->copy()->subMinutes($i === 0 ? 90 : 120) : $start->copy()->subHours(24)->addMinutes(mt_rand(0, 9));
            $accepted = $sent->copy()->subSeconds(mt_rand(1, 3));
            $delivered = $read = $failed = null;
            $status = ReminderMessageStatus::Sent;
            $error = [null, null, null];

            if ($kind === 'delivered' || $kind === 'read') {
                // First delivered row and a few more arrive late (phone was offline).
                $late = $kind === 'delivered' && $lateDone < 3 && $day > 6;
                $delivered = $sent->copy()->addSeconds($late ? mt_rand(4 * 3600, 9 * 3600) : mt_rand(5, 1200));
                $lateDone += $late ? 1 : 0;
                $status = ReminderMessageStatus::Delivered;
                if ($kind === 'read') {
                    $read = $delivered->copy()->addSeconds(mt_rand(120, 36000));
                    $status = ReminderMessageStatus::Read;
                }
            } elseif ($kind === 'failed') {
                $failed = $sent->copy()->addSeconds(mt_rand(3, 90));
                $status = ReminderMessageStatus::Failed;
                $error = $failures[$failIdx++ % count($failures)];
            }

            $name = $patient->user->fullName();
            AppointmentReminderMessage::query()->create([
                'correlation_id' => (string) Str::uuid(),
                'source' => AppointmentReminderMessage::SOURCE_LIVE,
                'appointment_schedule_id' => $appointment->id,
                'therapist_id' => $therapist->id,
                'therapist_name' => $therapist->fullName(),
                'patient_id' => $patient->id,
                'patient_name' => $name,
                'recipient_user_id' => $patient->user_id,
                'recipient_kind' => 'patient',
                'recipient_name' => $name,
                'recipient_phone' => $patient->user->phone,
                'appointment_date' => $date,
                'appointment_time' => $time,
                'appointment_timezone' => 'Asia/Beirut',
                'location_type' => 'clinic',
                'location_label' => 'Hamra Clinic',
                'template' => 'appointment_reminder',
                'wamid' => self::MARK.Str::uuid(),
                'status' => $status,
                'attempts' => 1,
                'occurred_at' => $accepted,
                'queued_at' => $accepted,
                'accepted_at' => $accepted,
                'sent_at' => $sent,
                'delivered_at' => $delivered,
                'read_at' => $read,
                'failed_at' => $failed,
                'last_status_at' => $read ?? $failed ?? $delivered ?? $sent,
                'error_code' => $error[0],
                'error_title' => $error[1],
                'error_message' => $error[2],
            ]);
        }
    }
}
