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
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Adds lightweight analytics volume for physio@example.com without touching patient1@example.com.
 */
class DemoAnalyticsSeeder extends Seeder
{
    private const int EXTRA_PATIENTS = 12;

    private const string MARKER_EMAIL_PREFIX = 'demo-analytics-';

    public function run(): void
    {
        $therapistUser = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapistUser === null) {
            return;
        }

        if (User::query()->where('email', 'like', self::MARKER_EMAIL_PREFIX.'%')->exists()) {
            return;
        }

        $exerciseIds = Exercise::query()
            ->where(function ($query) use ($therapistUser): void {
                $query->where('is_default', true)
                    ->orWhere('user_id', $therapistUser->id);
            })
            ->limit(3)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $bodyAreas = ['Lower Back', 'Knee', 'Shoulder', 'Neck', 'Hip'];
        $severities = ['mild', 'moderate', 'severe'];
        $statuses = ['active', 'closed', 'on_hold'];
        $diagnoses = [
            'Lumbar disc herniation',
            'Rotator cuff strain',
            'ACL sprain',
            'Cervical spondylosis',
            'Plantar fasciitis',
        ];

        $firstNames = ['Ahmad', 'Layla', 'Omar', 'Nour', 'Karim', 'Rana', 'Fadi', 'Maya', 'Walid', 'Sara', 'Nabil', 'Dina'];
        $lastNames = ['Khoury', 'Haddad', 'Nasr', 'Saad', 'Frem', 'Gemayel', 'Aoun', 'Berri', 'Haroun', 'Nassar'];

        for ($i = 0; $i < self::EXTRA_PATIENTS; $i++) {
            $email = self::MARKER_EMAIL_PREFIX.($i + 1).'@example.com';

            $patientUser = User::query()->create([
                'first_name' => $firstNames[$i % count($firstNames)],
                'middle_name' => null,
                'last_name' => $lastNames[$i % count($lastNames)],
                'email' => $email,
                'phone' => '+9617'.str_pad((string) (7100000 + $i), 7, '0', STR_PAD_LEFT),
                'date_of_birth' => fake()->dateTimeBetween('-60 years', '-20 years')->format('Y-m-d'),
                'gender' => $i % 2 === 0 ? 'male' : 'female',
                'password' => 'password',
                'role' => 'patient',
                'is_active' => true,
            ]);

            $patient = Patient::query()->create([
                'user_id' => $patientUser->id,
                'therapist_id' => $therapistUser->id,
                'file_no' => 'DEMO-A'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'first_visit_date' => now()->subMonths(random_int(1, 6))->toDateString(),
                'is_active' => true,
            ]);

            $caseCount = random_int(1, 2);

            for ($c = 0; $c < $caseCount; $c++) {
                $caseStart = now()->subMonths(random_int(1, 5));
                $status = $statuses[array_rand($statuses)];

                $injury = Injury::query()->create([
                    'user_id' => $patientUser->id,
                    'therapist_id' => $therapistUser->id,
                    'title' => $bodyAreas[array_rand($bodyAreas)].' Rehabilitation',
                    'diagnose' => $diagnoses[array_rand($diagnoses)],
                    'injury_type' => random_int(0, 1) === 0 ? 'Acute' : 'Chronic',
                    'body_area' => $bodyAreas[array_rand($bodyAreas)],
                    'severity' => $severities[array_rand($severities)],
                    'cause' => 'Demo analytics case.',
                    'injury_date' => $caseStart->toDateString(),
                    'end_date' => $status === 'closed' ? now()->subWeeks(1)->toDateString() : null,
                    'status' => $status,
                    'notes' => 'Seeded for analytics dashboard.',
                    'created_at' => $caseStart,
                    'updated_at' => $caseStart,
                ]);

                $sessionCount = random_int(2, 5);
                $sessionDate = $caseStart->copy();

                for ($s = 0; $s < $sessionCount; $s++) {
                    $sessionDate = $sessionDate->copy()->addDays(random_int(3, 10));

                    if ($sessionDate->isFuture()) {
                        break;
                    }

                    $session = WorkoutSession::query()->create([
                        'injury_id' => $injury->id,
                        'therapist_id' => $therapistUser->id,
                        'session_date' => $sessionDate->toDateString(),
                        'pain_level_before' => random_int(3, 8),
                        'pain_level_after' => random_int(1, 6),
                        'duration_minutes' => random_int(30, 60),
                        'notes' => 'Analytics demo session.',
                    ]);

                    foreach (array_slice($exerciseIds, 0, 2) as $exerciseId) {
                        DB::table('session_exercise')->insert([
                            'session_id' => $session->id,
                            'exercise_id' => $exerciseId,
                            'sets' => 3,
                            'reps' => 10,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            $apptCount = random_int(2, 4);

            for ($a = 0; $a < $apptCount; $a++) {
                $apptDate = Carbon::parse(fake()->dateTimeBetween('-3 months', '+1 month'));
                $statusOptions = [
                    AppointmentStatus::Completed,
                    AppointmentStatus::Completed,
                    AppointmentStatus::Scheduled,
                    AppointmentStatus::Missed,
                    AppointmentStatus::Cancelled,
                ];

                AppointmentSchedule::query()->create([
                    'therapist_id' => $therapistUser->id,
                    'patient_id' => $patient->id,
                    'injury_id' => null,
                    'date' => $apptDate->toDateString(),
                    'time' => sprintf('%02d:00:00', random_int(8, 16)),
                    'duration' => random_int(30, 60),
                    'type' => $a === 0 ? AppointmentType::Initial : AppointmentType::FollowUp,
                    'status' => $statusOptions[array_rand($statusOptions)],
                    'notes' => 'Analytics demo appointment.',
                ]);
            }
        }

        $this->command?->info('Seeded '.self::EXTRA_PATIENTS.' analytics demo patients for physio@example.com.');
    }
}
