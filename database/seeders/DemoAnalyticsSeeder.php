<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use Carbon\Carbon;
use Database\Seeders\FullDemo\FullDemoScale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Analytics + calendar volume for physio@example.com (Jan 1 → Aug 6).
 *
 * Patients, cases, sessions, and appointments are spread across the window —
 * not clustered in the same weeks — so Analysis / Appointments / Dashboard charts
 * have meaningful monthly series.
 *
 * Does not touch patient1@example.com (rich path owned by DemoClinicalSeeder).
 */
class DemoAnalyticsSeeder extends Seeder
{
    private const int EXTRA_PATIENTS = 14;

    private const string MARKER_EMAIL_PREFIX = 'demo-analytics-';

    private const string ENHANCED_APPOINTMENT_NOTE_PREFIX = 'Analytics demo fill';

    private const string ENHANCED_SESSION_NOTE_PREFIX = 'Analytics demo fill';

    private const string ENHANCED_CASE_TITLE_PREFIX = 'Demo analytics fill case';

    private const string ENHANCED_EXERCISE_PREFIX = 'Demo Analytics';

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DemoAnalyticsSeeder is local-only and must not run outside the local environment.');
        }

        $therapistUser = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapistUser === null) {
            return;
        }

        $exerciseIds = Exercise::query()
            ->where(function ($query) use ($therapistUser): void {
                $query->where('is_default', true)
                    ->orWhere('user_id', $therapistUser->id);
            })
            ->limit(4)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $exerciseIds = $this->ensureExerciseCoverage($therapistUser, $exerciseIds);

        $rangeStart = Carbon::parse(FullDemoScale::DATE_START)->startOfDay();
        $rangeEnd = Carbon::now()->startOfDay()->max(Carbon::parse(FullDemoScale::DATE_END)->startOfDay());
        $spanDays = max(1, (int) $rangeStart->diffInDays($rangeEnd));

        $bodyAreas = ['Lower Back', 'Knee', 'Shoulder', 'Neck', 'Hip', 'Ankle', 'Wrist', 'Elbow'];
        $severities = ['mild', 'moderate', 'severe'];
        $diagnoses = [
            'Lumbar disc herniation',
            'Rotator cuff strain',
            'ACL sprain',
            'Cervical spondylosis',
            'Plantar fasciitis',
            'Tennis elbow',
            'Frozen shoulder',
            'Meniscus tear',
        ];
        $firstNames = ['Ahmad', 'Layla', 'Omar', 'Nour', 'Karim', 'Rana', 'Fadi', 'Maya', 'Walid', 'Sara', 'Nabil', 'Dina', 'Georges', 'Rita'];
        $lastNames = ['Khoury', 'Haddad', 'Nasr', 'Saad', 'Frem', 'Gemayel', 'Aoun', 'Berri', 'Haroun', 'Nassar', 'Mansour', 'Rizk'];
        $hours = [8, 9, 10, 11, 13, 14, 15, 16, 17];

        $patientsCreated = 0;
        $casesCreated = 0;
        $sessionsCreated = 0;
        $appointmentsCreated = 0;
        $remindersCreated = 0;
        $baseAlreadyPresent = User::withTrashed()->where('email', 'like', self::MARKER_EMAIL_PREFIX.'%')->exists();

        if ($baseAlreadyPresent) {
            $this->command?->info('Demo analytics patients already present — refreshing chart-fill rows only.');
        }

        for ($i = 0; ! $baseAlreadyPresent && $i < self::EXTRA_PATIENTS; $i++) {
            // Evenly space first visits across Jan → late July (not the same month).
            $offsetRatio = self::EXTRA_PATIENTS > 1 ? $i / (self::EXTRA_PATIENTS - 1) : 0.0;
            $firstVisit = $rangeStart->copy()->addDays((int) round($offsetRatio * ($spanDays - 14)));

            $email = self::MARKER_EMAIL_PREFIX.($i + 1).'@example.com';

            $patientUser = User::query()->create([
                'first_name' => $firstNames[$i % count($firstNames)],
                'middle_name' => null,
                'last_name' => $lastNames[$i % count($lastNames)],
                'email' => $email,
                'phone' => '+9617'.str_pad((string) (7100000 + $i), 7, '0', STR_PAD_LEFT),
                'date_of_birth' => Carbon::parse('1965-01-01')->addDays(($i * 137) % 15000)->toDateString(),
                'gender' => $i % 2 === 0 ? 'male' : 'female',
                'password' => 'password',
                'is_active' => true,
                'created_at' => $firstVisit,
                'updated_at' => $firstVisit,
            ]);
            // `role` is not mass-assignable — DB default is therapist.
            app(UserService::class)->assignRole($patientUser, UserRole::Patient);

            $patient = Patient::query()->create([
                'user_id' => $patientUser->id,
                'therapist_id' => $therapistUser->id,
                'file_no' => 'DEMO-A'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'profession' => ['Teacher', 'Engineer', 'Nurse', 'Driver', 'Accountant'][$i % 5],
                'first_visit_date' => $firstVisit->toDateString(),
                'created_at' => $firstVisit,
                'updated_at' => $firstVisit,
            ]);
            // `is_active` is not on Patient::$fillable; set explicitly after create.
            $patient->forceFill(['is_active' => true])->save();
            $patientsCreated++;

            $injuryIds = [];
            $caseCount = ($i % 3 === 0) ? 2 : 1;

            for ($c = 0; $c < $caseCount; $c++) {
                // Stagger case opens within each patient's remaining window.
                $caseOpen = $firstVisit->copy()->addDays(3 + ($c * 28) + (($i + $c) % 7));
                if ($caseOpen->gt($rangeEnd)) {
                    $caseOpen = $firstVisit->copy()->addDays(min(5, max(0, $spanDays - 1)));
                }

                $status = match (true) {
                    $c === 1 => 'closed',
                    $i % 5 === 4 => 'on_hold',
                    $caseOpen->lt($rangeEnd->copy()->subMonths(2)) && $i % 4 === 0 => 'closed',
                    default => 'active',
                };

                $caseEnd = null;
                if ($status === 'closed') {
                    $caseEnd = $caseOpen->copy()->addDays(21 + (($i * 5) % 40));
                    if ($caseEnd->gt($rangeEnd)) {
                        $caseEnd = $rangeEnd->copy();
                    }
                }

                $bodyArea = $bodyAreas[($i + $c) % count($bodyAreas)];

                $injury = Injury::query()->create([
                    'user_id' => $patientUser->id,
                    'therapist_id' => $therapistUser->id,
                    'title' => $bodyArea.' Rehabilitation',
                    'diagnose' => $diagnoses[($i + $c) % count($diagnoses)],
                    'injury_type' => $i % 2 === 0 ? 'Acute' : 'Chronic',
                    'body_area' => $bodyArea,
                    'severity' => $severities[($i + $c) % count($severities)],
                    'cause' => 'Demo analytics case — distributed seed.',
                    'injury_date' => $caseOpen->toDateString(),
                    'end_date' => $caseEnd?->toDateString(),
                    'status' => $status,
                    'notes' => 'Seeded for analytics dashboard (spread Jan–Aug).',
                    'created_at' => $caseOpen,
                    'updated_at' => $caseEnd ?? $caseOpen,
                ]);
                $injuryIds[] = (int) $injury->id;
                $casesCreated++;

                $sessionCap = $status === 'closed' ? 5 : 4;
                $sessionDate = $caseOpen->copy()->addDays(2);
                $sessionLimit = $caseEnd ?? $rangeEnd;

                for ($s = 0; $s < $sessionCap; $s++) {
                    if ($sessionDate->gt($sessionLimit)) {
                        break;
                    }

                    $session = WorkoutSession::query()->create([
                        'injury_id' => $injury->id,
                        'therapist_id' => $therapistUser->id,
                        'session_date' => $sessionDate->toDateString(),
                        'pain_level_before' => 7 - min(5, $s),
                        'pain_level_after' => 5 - min(4, $s),
                        'duration_minutes' => [30, 45, 60][$s % 3],
                        'notes' => 'Analytics demo session '.($s + 1).'.',
                        'created_at' => $sessionDate,
                        'updated_at' => $sessionDate,
                    ]);
                    $sessionsCreated++;

                    foreach (array_slice($exerciseIds, 0, 2) as $exerciseId) {
                        DB::table('session_exercise')->insert([
                            'session_id' => $session->id,
                            'exercise_id' => $exerciseId,
                            'sets' => 3,
                            'reps' => 10,
                            'duration_seconds' => null,
                            'eequipment' => null,
                            'notes' => null,
                            'created_at' => $sessionDate,
                            'updated_at' => $sessionDate,
                        ]);
                    }

                    // Spread sessions ~weekly, with slight jitter so months fill unevenly but fully.
                    $sessionDate = $sessionDate->copy()->addDays(6 + (($i + $s) % 5));
                }
            }

            // Appointments from first visit through end — spaced by weeks, varied weekday/hour/status.
            $apptCursor = $firstVisit->copy();
            $apptTarget = 3 + ($i % 4); // 3–6 appointments per patient
            $made = 0;

            while ($apptCursor->lte($rangeEnd) && $made < $apptTarget) {
                $day = $apptCursor->copy()->addDays(($i + $made) % 5); // Mon–Fri spread
                if ($day->gt($rangeEnd)) {
                    break;
                }

                $isPast = $day->lt(Carbon::parse(FullDemoScale::DATE_END)->startOfDay());
                $status = match (true) {
                    ! $isPast => AppointmentStatus::Scheduled,
                    $made === 0 => AppointmentStatus::Completed,
                    ($i + $made) % 7 === 0 => AppointmentStatus::Missed,
                    ($i + $made) % 11 === 0 => AppointmentStatus::Cancelled,
                    default => AppointmentStatus::Completed,
                };

                $type = match (true) {
                    $made === 0 => AppointmentType::Initial,
                    $made === $apptTarget - 1 && $status === AppointmentStatus::Completed => AppointmentType::ReAssessment,
                    default => AppointmentType::FollowUp,
                };

                AppointmentSchedule::query()->create([
                    'therapist_id' => $therapistUser->id,
                    'patient_id' => $patient->id,
                    'injury_id' => $injuryIds !== [] ? $injuryIds[$made % count($injuryIds)] : null,
                    'date' => $day->toDateString(),
                    'time' => sprintf('%02d:%02d:00', $hours[($i + $made) % count($hours)], [0, 15, 30, 45][$made % 4]),
                    'duration' => [30, 45, 60][$made % 3],
                    'type' => $type,
                    'status' => $status,
                    'notes' => 'Analytics demo appointment (distributed).',
                    'created_at' => $day,
                    'updated_at' => $day,
                ]);
                $appointmentsCreated++;
                $made++;
                $apptCursor = $apptCursor->copy()->addDays(12 + (($i + $made) % 8));
            }
        }

        $patients = Patient::query()
            ->where('therapist_id', $therapistUser->id)
            ->where('file_no', 'like', 'DEMO-A%')
            ->with('user:id')
            ->get()
            ->values();

        $injuryIds = Injury::query()
            ->where('therapist_id', $therapistUser->id)
            ->whereIn('user_id', $patients->pluck('user_id')->all())
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($patients->isNotEmpty()) {
            $this->clearEnhancedAnalyticsRows($therapistUser);

            $heatmapResult = $this->seedDenseAppointmentHeatmap(
                therapistUser: $therapistUser,
                patients: $patients,
                injuryIds: $injuryIds,
                rangeStart: $rangeStart,
                rangeEnd: $rangeEnd,
            );
            $appointmentsCreated += $heatmapResult['appointments'];
            $remindersCreated += $heatmapResult['reminders'];

            $attentionResult = $this->seedUnbookedOpenCases(
                therapistUser: $therapistUser,
                patients: $patients,
                exerciseIds: $exerciseIds,
                rangeEnd: $rangeEnd,
            );
            $casesCreated += $attentionResult['cases'];
            $sessionsCreated += $attentionResult['sessions'];
        }

        // A few guest / walk-in appointments in different months for calendar coverage.
        foreach (! $baseAlreadyPresent ? [1, 3, 5, 7, 8] : [] as $month) {
            $day = Carbon::create(2026, $month, $month === 8 ? 4 : min(12 + $month, 28));
            if ($day->gt($rangeEnd)) {
                continue;
            }

            AppointmentSchedule::query()->create([
                'therapist_id' => $therapistUser->id,
                'patient_id' => null,
                'guest_patient_name' => 'Walk-In '.$firstNames[$month % count($firstNames)],
                'injury_id' => null,
                'date' => $day->toDateString(),
                'time' => '11:30:00',
                'duration' => 30,
                'type' => AppointmentType::Initial,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Guest walk-in (demo).',
                'created_at' => $day,
                'updated_at' => $day,
            ]);
            $appointmentsCreated++;
        }

        $this->command?->info(sprintf(
            'Seeded analytics demo for physio@example.com (%s → %s): %d patients, %d cases, %d sessions, %d appointments, %d reminder audit logs.',
            FullDemoScale::DATE_START,
            FullDemoScale::DATE_END,
            $patientsCreated,
            $casesCreated,
            $sessionsCreated,
            $appointmentsCreated,
            $remindersCreated,
        ));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Patient>  $patients
     * @param  list<int>  $injuryIds
     * @return array{appointments: int, reminders: int}
     */
    private function seedDenseAppointmentHeatmap(User $therapistUser, $patients, array $injuryIds, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        $appointmentsCreated = 0;
        $remindersCreated = 0;
        $denseSlots = [
            ['weekday' => Carbon::MONDAY, 'hour' => 9, 'missEvery' => 4],
            ['weekday' => Carbon::TUESDAY, 'hour' => 10, 'missEvery' => 5],
            ['weekday' => Carbon::WEDNESDAY, 'hour' => 14, 'missEvery' => 3],
            ['weekday' => Carbon::THURSDAY, 'hour' => 15, 'missEvery' => 6],
            ['weekday' => Carbon::FRIDAY, 'hour' => 11, 'missEvery' => 4],
        ];
        $leadTimes = [0, 1, 3, 7, 14, 21];
        $patientCount = max(1, $patients->count());

        foreach ($denseSlots as $slotIndex => $slot) {
            $date = $rangeStart->copy()->next($slot['weekday']);

            for ($i = 0; $i < 18; $i++) {
                if ($date->gt($rangeEnd)) {
                    break;
                }

                $patient = $patients[($slotIndex + $i) % $patientCount];
                $leadDays = $leadTimes[($slotIndex + $i) % count($leadTimes)];
                $createdAt = $date->copy()->subDays($leadDays)->setTime(8, 30);
                $status = (($i + 1) % $slot['missEvery'] === 0)
                    ? AppointmentStatus::Missed
                    : AppointmentStatus::Completed;

                $appointment = AppointmentSchedule::factory()->create([
                    'therapist_id' => $therapistUser->id,
                    'patient_id' => $patient->id,
                    'injury_id' => $injuryIds !== [] ? $injuryIds[($slotIndex + $i) % count($injuryIds)] : null,
                    'date' => $date->toDateString(),
                    'time' => sprintf('%02d:00:00', $slot['hour']),
                    'duration' => [30, 45, 60][$i % 3],
                    'type' => $i === 0 ? AppointmentType::Initial : AppointmentType::FollowUp,
                    'status' => $status,
                    'notes' => self::ENHANCED_APPOINTMENT_NOTE_PREFIX.' dense heatmap appointment.',
                    'created_at' => $createdAt,
                    'updated_at' => $date->copy()->setTime($slot['hour'], 0),
                ]);
                $appointmentsCreated++;

                if ($status !== AppointmentStatus::Missed && $i % 2 === 0) {
                    $this->recordReminderSent($appointment, $date->copy()->setTime(8, 0));
                    $remindersCreated++;
                }

                $date = $date->copy()->addWeek();
            }
        }

        for ($i = 0; $i < 36; $i++) {
            $date = $rangeStart->copy()->addDays(5 + ($i * 6));
            if ($date->gt($rangeEnd)) {
                break;
            }

            $patient = $patients[$i % $patientCount];
            $leadDays = $leadTimes[$i % count($leadTimes)];
            $createdAt = $date->copy()->subDays($leadDays)->setTime(9, 0);
            $status = $i % 9 === 0
                ? AppointmentStatus::Cancelled
                : ($i % 5 === 0 ? AppointmentStatus::Missed : AppointmentStatus::Completed);

            $appointment = AppointmentSchedule::factory()->create([
                'therapist_id' => $therapistUser->id,
                'patient_id' => $patient->id,
                'injury_id' => $injuryIds !== [] ? $injuryIds[$i % count($injuryIds)] : null,
                'date' => $date->toDateString(),
                'time' => sprintf('%02d:%02d:00', [8, 12, 13, 16, 17][$i % 5], [0, 15, 30][$i % 3]),
                'duration' => [30, 45, 60][$i % 3],
                'type' => AppointmentType::FollowUp,
                'status' => $status,
                'notes' => self::ENHANCED_APPOINTMENT_NOTE_PREFIX.' spread appointment.',
                'created_at' => $createdAt,
                'updated_at' => $date,
            ]);
            $appointmentsCreated++;

            if ($status === AppointmentStatus::Completed && $i % 3 === 0) {
                $this->recordReminderSent($appointment, $date->copy()->setTime(8, 15));
                $remindersCreated++;
            }
        }

        return ['appointments' => $appointmentsCreated, 'reminders' => $remindersCreated];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Patient>  $patients
     * @param  list<int>  $exerciseIds
     * @return array{cases: int, sessions: int}
     */
    private function seedUnbookedOpenCases(User $therapistUser, $patients, array $exerciseIds, Carbon $rangeEnd): array
    {
        $casesCreated = 0;
        $sessionsCreated = 0;
        $bodyAreas = ['Lower Back', 'Knee', 'Shoulder', 'Neck'];

        foreach ($patients->take(4)->values() as $index => $patient) {
            $caseOpen = $rangeEnd->copy()->subDays(110 - ($index * 18));
            $lastActivity = $rangeEnd->copy()->subDays(45 - ($index * 7));

            $injury = Injury::factory()
                ->forPatient($patient)
                ->create([
                    'title' => self::ENHANCED_CASE_TITLE_PREFIX.' '.($index + 1),
                    'diagnose' => 'Demo mid-treatment follow-up gap',
                    'injury_type' => $index % 2 === 0 ? 'Acute' : 'Chronic',
                    'body_area' => $bodyAreas[$index % count($bodyAreas)],
                    'severity' => 'moderate',
                    'cause' => 'Demo analytics needs-attention case.',
                    'injury_date' => $caseOpen->toDateString(),
                    'end_date' => null,
                    'status' => 'active',
                    'notes' => self::ENHANCED_SESSION_NOTE_PREFIX.' open case with no upcoming appointment.',
                    'created_at' => $caseOpen,
                    'updated_at' => $lastActivity,
                ]);
            $casesCreated++;

            foreach ([21, 7] as $sessionOffset) {
                $sessionDate = $lastActivity->copy()->subDays($sessionOffset);
                $session = WorkoutSession::factory()->create([
                    'injury_id' => $injury->id,
                    'therapist_id' => $therapistUser->id,
                    'session_date' => $sessionDate->toDateString(),
                    'pain_level_before' => 6 - min(2, $index),
                    'pain_level_after' => 4 - min(2, $index),
                    'duration_minutes' => 45,
                    'notes' => self::ENHANCED_SESSION_NOTE_PREFIX.' attention case session.',
                    'created_at' => $sessionDate,
                    'updated_at' => $sessionDate,
                ]);
                $sessionsCreated++;

                foreach (array_slice($exerciseIds, 0, 3) as $exerciseId) {
                    DB::table('session_exercise')->insert([
                        'session_id' => $session->id,
                        'exercise_id' => $exerciseId,
                        'sets' => 3,
                        'reps' => 12,
                        'duration_seconds' => null,
                        'eequipment' => null,
                        'notes' => null,
                        'created_at' => $sessionDate,
                        'updated_at' => $sessionDate,
                    ]);
                }
            }
        }

        return ['cases' => $casesCreated, 'sessions' => $sessionsCreated];
    }

    private function recordReminderSent(AppointmentSchedule $appointment, Carbon $sentAt): void
    {
        $appointment->forceFill([
            'reminder_sent_at' => $sentAt,
        ])->save();

        DB::table('audit_logs')->insert([
            'user_id' => null,
            'action' => 'reminder.sent',
            'entity_type' => AppointmentSchedule::class,
            'entity_id' => $appointment->id,
            'old_values' => null,
            'new_values' => json_encode(['channel' => 'whatsapp']),
            'created_at' => $sentAt,
            'updated_at' => $sentAt,
        ]);
    }

    /**
     * @param  list<int>  $exerciseIds
     * @return list<int>
     */
    private function ensureExerciseCoverage(User $therapistUser, array $exerciseIds): array
    {
        if (count($exerciseIds) >= 5) {
            return array_slice($exerciseIds, 0, 5);
        }

        $demoExercises = [
            ['name' => self::ENHANCED_EXERCISE_PREFIX.' Core Bridge', 'target_munscle' => 'glutes', 'body_area' => 'lower_back', 'difficulety_klevel' => 'beginner', 'equipment_needed' => 'Mat'],
            ['name' => self::ENHANCED_EXERCISE_PREFIX.' Wall Slides', 'target_munscle' => 'shoulders', 'body_area' => 'shoulder', 'difficulety_klevel' => 'beginner', 'equipment_needed' => 'Wall'],
            ['name' => self::ENHANCED_EXERCISE_PREFIX.' Heel Raises', 'target_munscle' => 'calves', 'body_area' => 'ankle', 'difficulety_klevel' => 'beginner', 'equipment_needed' => 'Chair'],
            ['name' => self::ENHANCED_EXERCISE_PREFIX.' Band Rows', 'target_munscle' => 'upper back', 'body_area' => 'thoracic', 'difficulety_klevel' => 'intermediate', 'equipment_needed' => 'Resistance band'],
            ['name' => self::ENHANCED_EXERCISE_PREFIX.' Step Downs', 'target_munscle' => 'quadriceps', 'body_area' => 'knee', 'difficulety_klevel' => 'intermediate', 'equipment_needed' => 'Step'],
        ];

        foreach ($demoExercises as $exerciseData) {
            $exercise = Exercise::query()->firstOrCreate(
                [
                    'user_id' => $therapistUser->id,
                    'name' => $exerciseData['name'],
                ],
                [
                    'desc' => 'Fake demo exercise for analytics library usage.',
                    'instructions' => 'Use controlled tempo and stop if symptoms increase.',
                    'target_munscle' => $exerciseData['target_munscle'],
                    'body_area' => $exerciseData['body_area'],
                    'difficulety_klevel' => $exerciseData['difficulety_klevel'],
                    'equipment_needed' => $exerciseData['equipment_needed'],
                    'is_active' => true,
                    'is_default' => false,
                ],
            );

            $exerciseIds[] = (int) $exercise->id;
        }

        return array_slice(array_values(array_unique($exerciseIds)), 0, 5);
    }

    private function clearEnhancedAnalyticsRows(User $therapistUser): void
    {
        $appointmentIds = AppointmentSchedule::query()
            ->where('therapist_id', $therapistUser->id)
            ->where('notes', 'like', self::ENHANCED_APPOINTMENT_NOTE_PREFIX.'%')
            ->pluck('id')
            ->all();

        if ($appointmentIds !== []) {
            DB::table('audit_logs')
                ->where('action', 'reminder.sent')
                ->where('entity_type', AppointmentSchedule::class)
                ->whereIn('entity_id', $appointmentIds)
                ->delete();

            AppointmentSchedule::query()
                ->whereIn('id', $appointmentIds)
                ->delete();
        }

        $sessionIds = WorkoutSession::query()
            ->where('therapist_id', $therapistUser->id)
            ->where('notes', 'like', self::ENHANCED_SESSION_NOTE_PREFIX.'%')
            ->pluck('id')
            ->all();

        if ($sessionIds !== []) {
            DB::table('session_exercise')->whereIn('session_id', $sessionIds)->delete();
            WorkoutSession::query()->whereIn('id', $sessionIds)->delete();
        }

        Injury::query()
            ->where('therapist_id', $therapistUser->id)
            ->where('title', 'like', self::ENHANCED_CASE_TITLE_PREFIX.'%')
            ->delete();
    }
}
