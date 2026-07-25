<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Database\Seeders\FullDemo\FullDemoScale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Analytics + calendar volume for physio@example.com (Jan 1 → Jul 25).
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

    public function run(): void
    {
        $therapistUser = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapistUser === null) {
            return;
        }

        // Soft-deleted marker users still occupy the unique email index.
        if (User::withTrashed()->where('email', 'like', self::MARKER_EMAIL_PREFIX.'%')->exists()) {
            $this->command?->info('Demo analytics patients already present — skipping.');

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

        $rangeStart = Carbon::parse(FullDemoScale::DATE_START)->startOfDay();
        $rangeEnd = Carbon::parse(FullDemoScale::DATE_END)->startOfDay();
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

        for ($i = 0; $i < self::EXTRA_PATIENTS; $i++) {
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
            $patientUser->assignRole(UserRole::Patient);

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
                    'notes' => 'Seeded for analytics dashboard (spread Jan–Jul).',
                    'created_at' => $caseOpen,
                    'updated_at' => $caseEnd ?? $caseOpen,
                ]);
                $injuryIds[] = (int) $injury->id;
                $casesCreated++;

                if ($c === 0 || $i % 2 === 0) {
                    InjuryPhysicalAssessment::query()->create([
                        'injury_id' => $injury->id,
                        'pain_level' => 3 + (($i + $c) % 6),
                        'inspection' => 'Mild swelling; posture compensation noted.',
                        'palpation' => 'Localized tenderness over affected area.',
                        'rom_data' => [
                            'flexion' => (40 + ($i * 3) % 40).'°',
                            'extension' => (10 + ($i % 15)).'°',
                        ],
                        'strength_data' => [
                            'affected' => (3 + ($i % 2)).'/5',
                            'contralateral' => '5/5',
                        ],
                        'functional_limitations' => 'Limited ADLs during flare-ups.',
                        'created_at' => $caseOpen->copy()->addDays(1),
                        'updated_at' => $caseOpen->copy()->addDays(1),
                    ]);
                }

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

        // A few guest / walk-in appointments in different months for calendar coverage.
        foreach ([1, 3, 5, 7] as $month) {
            $day = Carbon::create(2026, $month, min(12 + $month, 25));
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
            'Seeded analytics demo for physio@example.com (%s → %s): %d patients, %d cases, %d sessions, %d appointments.',
            FullDemoScale::DATE_START,
            FullDemoScale::DATE_END,
            $patientsCreated,
            $casesCreated,
            $sessionsCreated,
            $appointmentsCreated,
        ));
    }
}
