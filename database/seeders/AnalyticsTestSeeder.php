<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

class AnalyticsTestSeeder extends Seeder
{
    private int $casesCreated = 0;

    private int $sessionsCreated = 0;

    private int $appointmentsCreated = 0;

    private int $exercisesCreated = 0;

    private int $patientsFailed = 0;

    public function run(int $totalPatients = 1000, int $totalExercises = 100): void
    {
        ini_set('memory_limit', '512M');

        $startedAt = microtime(true);

        $therapistUser = User::query()->where('email', 'physio@example.com')->first();

        if ($therapistUser === null) {
            $this->command->error('Therapist physio@example.com not found. Aborting.');
            $this->command->warn('Create the account first (e.g. email physio@example.com with a TherapistProfile).');

            return;
        }

        $therapist = $therapistUser->therapistProfile;

        if ($therapist === null) {
            $this->command->error('Therapist physio@example.com not found. Aborting.');

            return;
        }

        $this->command->info('Wiping existing data for therapist physio@example.com…');
        $this->wipeTherapistData($therapist->id, (int) $therapistUser->id);

        $this->command->info("Seeding {$totalExercises} exercises…");

        $maleNames = [
            'Ahmad', 'Hassan', 'Omar', 'Karim', 'Rami', 'Fadi', 'Nabil', 'Walid',
            'Georges', 'Elias', 'Joseph', 'Michel', 'Tony', 'Samir', 'Bassam',
        ];

        $femaleNames = [
            'Layla', 'Nour', 'Rana', 'Maya', 'Sara', 'Hala', 'Dina', 'Yara',
            'Nadine', 'Rita', 'Mireille', 'Carla', 'Nadia', 'Zeina', 'Rima',
        ];

        $lastNamesAr = [
            'Khoury', 'Haddad', 'Nasr', 'Saad', 'Frem', 'Gemayel', 'Aoun', 'Berri',
            'Jumblatt', 'Frangieh', 'Geagea', 'Salam', 'Mikati', 'Diab', 'Bassil',
            'Haroun', 'Nassar', 'Mansour', 'Chamoun', 'Rizk',
        ];

        $bodyAreas = ['Lower Back', 'Knee', 'Shoulder', 'Neck', 'Hip', 'Ankle', 'Wrist', 'Elbow', 'Spine', 'Foot'];
        $bodyAreaWeights = [22, 14, 13, 12, 11, 10, 8, 7, 8, 5];

        $severities = ['mild', 'moderate', 'severe'];
        $severityWeights = [44, 38, 18];

        $caseStatuses = ['active', 'on_hold', 'closed'];
        $caseStatusWeights = [40, 20, 40];

        $apptStatuses = ['completed', 'completed', 'completed', 'cancelled', 'missed', 'scheduled'];

        $apptTypes = ['initial', 'followup', 'followup', 'followup', 'reassessment', 'discharge'];

        $nationalities = ['Lebanese', 'Syrian', 'Palestinian', 'Egyptian', 'Saudi', 'Jordanian', 'Iraqi', 'Kuwaiti'];

        $professions = ['Teacher', 'Engineer', 'Doctor', 'Nurse', 'Driver', 'Accountant', 'Student', 'Retired', 'Businessman', 'Housewife'];

        $diagnoses = [
            'Lumbar disc herniation', 'Rotator cuff tear', 'ACL sprain',
            'Cervical spondylosis', 'Plantar fasciitis', 'Tennis elbow',
            'Frozen shoulder', 'IT band syndrome', 'Sciatica', 'Meniscus tear',
            'Carpal tunnel syndrome', 'Hip bursitis', 'Patellar tendinitis',
        ];

        $medications = ['Ibuprofen', 'Diclofenac', 'Paracetamol', 'Muscle relaxant', 'Naproxen', 'Voltaren'];

        $this->command->info("Seeding {$totalExercises} exercises…");
        $exerciseIds = $this->seedExercises((int) $therapistUser->id, $totalExercises);
        $this->command->info("Created {$this->exercisesCreated} exercises.");

        $apptHourWeights = [
            8 => 3, 9 => 12, 10 => 14, 11 => 12, 12 => 5,
            13 => 4, 14 => 14, 15 => 11, 16 => 8, 17 => 4,
        ];

        $this->command->info("Seeding {$totalPatients} patients…");

        $bar = $this->command->getOutput()->createProgressBar($totalPatients);
        $bar->start();

        $patientRangeStart = Carbon::parse('2026-01-01')->startOfDay();
        $patientRangeEnd = Carbon::now();
        $patientRangeSeconds = max(1, $patientRangeStart->diffInSeconds($patientRangeEnd));

        for ($i = 0; $i < $totalPatients; $i++) {
            try {
                DB::transaction(function () use (
                    $i,
                    $totalPatients,
                    $patientRangeStart,
                    $patientRangeSeconds,
                    $therapist,
                    $therapistUser,
                    $maleNames,
                    $femaleNames,
                    $lastNamesAr,
                    $bodyAreas,
                    $bodyAreaWeights,
                    $severities,
                    $severityWeights,
                    $caseStatuses,
                    $caseStatusWeights,
                    $apptStatuses,
                    $apptTypes,
                    $nationalities,
                    $professions,
                    $diagnoses,
                    $medications,
                    $exerciseIds,
                    $apptHourWeights,
                ): void {
                    $gender = fake()->randomElement(['male', 'female']);
                    $firstName = fake()->randomElement($gender === 'male' ? $maleNames : $femaleNames);
                    $dob = fake()->dateTimeBetween('-70 years', '-10 years');

                    $user = User::query()->create([
                        'first_name' => $firstName,
                        'last_name' => fake()->randomElement($lastNamesAr),
                        'middle_name' => fake()->optional(0.6)->randomElement($lastNamesAr),
                        'email' => fake()->boolean(40) ? fake()->unique()->safeEmail() : null,
                        'password' => Hash::make('password'),
                        'role' => UserRole::Patient,
                        'date_of_birth' => $dob,
                        'gender' => $gender,
                        'phone' => '+9613'.fake()->numerify('#######'),
                        'nationality' => fake()->randomElement($nationalities),
                        'address' => fake()->optional(0.7)->streetAddress(),
                        'is_active' => true,
                    ]);

                    $patientOffset = $totalPatients > 1 ? $i / ($totalPatients - 1) : 0.0;
                    $createdAt = $patientRangeStart
                        ->copy()
                        ->addSeconds((int) round($patientOffset * $patientRangeSeconds))
                        ->toDateTime();

                    $patient = Patient::query()->create([
                        'user_id' => $user->id,
                        'therapist_id' => $therapistUser->id,
                        'file_no' => $this->generateFileNo(),
                        'profession' => fake()->randomElement($professions),
                        'reffered_by' => fake()->optional(0.5)->name(),
                        'referred_date' => fake()->optional(0.5)->dateTimeBetween('2026-01-01', $createdAt),
                        'first_visit_date' => $createdAt,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);

                    $patient->forceFill(['is_active' => true])->save();

                    if (fake()->boolean(60)) {
                        $medCount = fake()->numberBetween(1, 2);
                        for ($m = 0; $m < $medCount; $m++) {
                            MedicationHistory::query()->create([
                                'user_id' => $user->id,
                                'medicationm_name' => fake()->randomElement($medications),
                                'dosage' => fake()->randomElement(['500mg', '200mg', '400mg', '50mg']),
                                'frequency' => fake()->randomElement(['Once daily', 'Twice daily', 'As needed']),
                                'start_date' => fake()->dateTimeBetween('2025-01-01', $createdAt),
                                'end_date' => fake()->optional(0.5)->dateTimeBetween($createdAt, 'now'),
                            ]);
                        }
                    }

                    $injuryIds = [];
                    $caseCount = fake()->numberBetween(1, 3);

                    for ($c = 0; $c < $caseCount; $c++) {
                        $caseStart = fake()->dateTimeBetween('2026-01-01', 'now');
                        $severity = $this->weightedRandom($severities, $severityWeights);
                        $status = $this->weightedRandom($caseStatuses, $caseStatusWeights);
                        $caseEnd = $status === 'closed'
                            ? fake()->dateTimeBetween($caseStart, 'now')
                            : null;

                        $injury = Injury::query()->create([
                            'user_id' => $user->id,
                            'therapist_id' => $therapistUser->id,
                            'title' => fake()->randomElement($bodyAreas).' Rehabilitation',
                            'body_area' => $this->weightedRandom($bodyAreas, $bodyAreaWeights),
                            'severity' => $severity,
                            'status' => $status,
                            'injury_date' => $caseStart,
                            'end_date' => $caseEnd,
                            'diagnose' => fake()->randomElement($diagnoses),
                            'cause' => fake()->optional(0.7)->sentence(6),
                            'notes' => fake()->optional(0.5)->sentence(10),
                            'created_at' => $caseStart,
                            'updated_at' => $caseStart,
                        ]);

                        $injuryIds[] = $injury->id;
                        $this->casesCreated++;

                        $sessionCount = fake()->numberBetween(2, 10);
                        $sessionDate = Carbon::instance($caseStart);

                        for ($s = 0; $s < $sessionCount; $s++) {
                            $sessionDate = $sessionDate->copy()->addDays(fake()->numberBetween(2, 7));
                            if ($sessionDate->gt(Carbon::now())) {
                                break;
                            }

                            $session = WorkoutSession::query()->create([
                                'injury_id' => $injury->id,
                                'therapist_id' => $therapistUser->id,
                                'session_date' => $sessionDate,
                                'duration_minutes' => fake()->randomElement([30, 45, 60, 90]),
                                'pain_level_before' => fake()->numberBetween(1, 10),
                                'pain_level_after' => fake()->numberBetween(0, 7),
                                'notes' => fake()->optional(0.6)->sentence(8),
                            ]);

                            $this->sessionsCreated++;

                            if ($exerciseIds !== []) {
                                $picked = fake()->randomElements(
                                    $exerciseIds,
                                    min(fake()->numberBetween(1, 3), count($exerciseIds)),
                                );

                                foreach ($picked as $exerciseId) {
                                    DB::table('session_exercise')->insert([
                                        'session_id' => $session->id,
                                        'exercise_id' => $exerciseId,
                                        'sets' => fake()->numberBetween(2, 5),
                                        'reps' => fake()->numberBetween(8, 20),
                                        'duration_seconds' => fake()->optional(0.4)->numberBetween(30, 120),
                                        'eequipment' => fake()->optional(0.3)
                                            ->randomElement(['Resistance band', 'Foam roller', 'None']),
                                        'notes' => null,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                    ]);
                                }
                            }
                        }
                    }

                    $apptCount = fake()->numberBetween(3, 10);

                    for ($a = 0; $a < $apptCount; $a++) {
                        $apptDate = fake()->dateTimeBetween('2026-01-01', '2026-12-31');
                        $apptHour = (int) $this->weightedRandom(
                            array_map('strval', array_keys($apptHourWeights)),
                            array_values($apptHourWeights),
                        );
                        $apptMinute = fake()->randomElement([0, 15, 30, 45]);
                        $statusValue = fake()->randomElement($apptStatuses);
                        $typeValue = $a === 0 ? 'initial' : fake()->randomElement($apptTypes);

                        AppointmentSchedule::query()->create([
                            'therapist_id' => $therapist->id,
                            'patient_id' => $patient->id,
                            'injury_id' => $injuryIds !== [] && fake()->boolean(60)
                                ? fake()->randomElement($injuryIds)
                                : null,
                            'date' => Carbon::instance($apptDate)->toDateString(),
                            'time' => sprintf('%02d:%02d:00', $apptHour, $apptMinute),
                            'duration' => fake()->randomElement([30, 45, 60]),
                            'type' => $typeValue,
                            'status' => $statusValue,
                            'notes' => fake()->optional(0.3)->sentence(5),
                            'created_at' => $apptDate,
                            'updated_at' => $apptDate,
                        ]);

                        $this->appointmentsCreated++;
                    }
                });
            } catch (Throwable $e) {
                $this->patientsFailed++;
                $this->command->warn("Patient #{$i} failed: {$e->getMessage()}");
            }

            $bar->advance();
        }

        $bar->finish();
        $this->command->newLine(2);

        $duration = round(microtime(true) - $startedAt, 1);
        $avgCases = $totalPatients > 0 ? round($this->casesCreated / $totalPatients, 1) : 0;
        $avgSessions = $this->casesCreated > 0 ? round($this->sessionsCreated / $this->casesCreated, 1) : 0;
        $avgAppts = $totalPatients > 0 ? round($this->appointmentsCreated / $totalPatients, 1) : 0;

        $this->command->info('✅ Seeder complete.');
        $this->command->table(
            ['Metric', 'Value'],
            [
                ['Therapist', 'physio@example.com'],
                ['Exercises', (string) $this->exercisesCreated],
                ['Patients', (string) ($totalPatients - $this->patientsFailed)],
                ['Cases', "{$this->casesCreated} (avg {$avgCases} per patient)"],
                ['Sessions', "{$this->sessionsCreated} (avg {$avgSessions} per case)"],
                ['Appointments', "{$this->appointmentsCreated} (avg {$avgAppts} per patient)"],
                ['Failed patients', (string) $this->patientsFailed],
                ['Duration', "{$duration}s"],
            ],
        );
    }

    private function wipeTherapistData(int $therapistProfileId, int $therapistUserId): void
    {
        DB::transaction(function () use ($therapistProfileId, $therapistUserId): void {
            Exercise::query()
                ->where('user_id', $therapistUserId)
                ->where('is_default', false)
                ->delete();

            $userIds = Patient::withTrashed()
                ->where('therapist_id', $therapistProfileId)
                ->pluck('user_id');

            if ($userIds->isEmpty()) {
                DB::table('appointment_schedules')
                    ->where('therapist_id', $therapistProfileId)
                    ->delete();

                return;
            }

            $injuryIds = DB::table('injuries')
                ->whereIn('user_id', $userIds)
                ->pluck('id');

            $sessionIds = DB::table('workout_sessions')
                ->whereIn('injury_id', $injuryIds)
                ->pluck('id');

            if ($sessionIds->isNotEmpty()) {
                DB::table('session_exercise')->whereIn('session_id', $sessionIds)->delete();
                DB::table('session_documents')->whereIn('session_id', $sessionIds)->delete();
            }

            if ($injuryIds->isNotEmpty()) {
                DB::table('workout_sessions')->whereIn('injury_id', $injuryIds)->delete();
                DB::table('injury_documents')->whereIn('injury_id', $injuryIds)->delete();
                DB::table('injury_physical_assessments')->whereIn('injury_id', $injuryIds)->delete();
                DB::table('injury_lifestyles')->whereIn('injury_id', $injuryIds)->delete();
                DB::table('injury_psychological')->whereIn('injury_id', $injuryIds)->delete();
                DB::table('injuries')->whereIn('id', $injuryIds)->delete();
            }

            DB::table('appointment_schedules')
                ->where('therapist_id', $therapistProfileId)
                ->delete();

            DB::table('medication_history')->whereIn('user_id', $userIds)->delete();
            DB::table('medical_history')->whereIn('user_id', $userIds)->delete();
            DB::table('surgical_history')->whereIn('user_id', $userIds)->delete();
            DB::table('previous_rehabilation')->whereIn('user_id', $userIds)->delete();
            DB::table('patient_document')->whereIn('user_id', $userIds)->delete();

            Patient::withTrashed()
                ->where('therapist_id', $therapistProfileId)
                ->get()
                ->each(static fn (Patient $patient): mixed => $patient->forceDelete());

            User::query()
                ->whereDoesntHave('patients')
                ->where('role', UserRole::Patient)
                ->delete();
        });
    }

    /**
     * @param  list<string>  $values
     * @param  list<int>  $weights
     */
    private function weightedRandom(array $values, array $weights): string
    {
        $total = array_sum($weights);
        $rand = fake()->numberBetween(1, $total);
        $cursor = 0;

        foreach ($values as $i => $value) {
            $cursor += $weights[$i];
            if ($rand <= $cursor) {
                return $value;
            }
        }

        return $values[array_key_last($values)];
    }

    /**
     * @return list<int>
     */
    private function seedExercises(int $therapistUserId, int $totalExercises): array
    {
        $bodyAreas = ExerciseBodyAreas::values();
        $targetMuscles = ExerciseTargetMuscles::values();
        $difficulties = ExerciseDifficultyLevels::values();
        $difficultyWeights = [18, 22, 28, 22, 10];

        $equipmentOptions = [
            null,
            'Resistance band',
            'Foam roller',
            'Dumbbell',
            'Stability ball',
            'Theraband',
            'Ankle weight',
            'Cable machine',
            'Bosu ball',
            'Step bench',
        ];

        $knownNames = [
            'Cat-Cow Stretch',
            'Bird Dog',
            'Dead Bug',
            'Clamshell',
            'Glute Bridge',
            'Single-Leg Glute Bridge',
            'Wall Sit',
            'Heel Raises',
            'Calf Stretch',
            'Hamstring Stretch',
            'Quadriceps Stretch',
            'Hip Flexor Stretch',
            'Piriformis Stretch',
            'Child\'s Pose',
            'Thoracic Extension',
            'Scapular Retraction',
            'Shoulder External Rotation',
            'Shoulder Flexion',
            'Pendulum Swing',
            'Wall Angels',
            'Prone Y Raise',
            'Side Plank',
            'Front Plank',
            'Dead Bug with Band',
            'Monster Walk',
            'Lateral Band Walk',
            'Step-Up',
            'Sit to Stand',
            'Mini Squat',
            'Terminal Knee Extension',
            'Straight Leg Raise',
            'Short Arc Quad',
            'Heel Slide',
            'Ankle Pumps',
            'Alphabet Ankle Mobilization',
            'Towel Scrunches',
            'Wrist Flexor Stretch',
            'Wrist Extensor Stretch',
            'Finger Extension',
            'Grip Strengthening',
            'Neck Isometrics',
            'Chin Tuck',
            'Upper Trapezius Stretch',
            'Levator Scapulae Stretch',
            'Pelvic Tilt',
            'Supine Marching',
            'Standing Hip Abduction',
            'Standing Hip Extension',
            'Balance on One Leg',
            'Tandem Walk',
        ];

        $positions = ['Standing', 'Seated', 'Supine', 'Prone', 'Side-lying', 'Quadruped'];
        $movements = [
            'Stretch',
            'Strengthening',
            'Mobilization',
            'Activation',
            'Isometric Hold',
            'Range of Motion',
            'Balance Drill',
            'Control Exercise',
            'Endurance Set',
        ];

        $exerciseRangeStart = Carbon::parse('2026-01-01')->startOfDay();
        $exerciseRangeEnd = Carbon::now();
        $exerciseRangeSeconds = max(1, $exerciseRangeStart->diffInSeconds($exerciseRangeEnd));

        $exerciseIds = [];
        $usedNames = [];

        for ($i = 0; $i < $totalExercises; $i++) {
            $bodyArea = fake()->randomElement($bodyAreas);
            $targetMuscle = fake()->randomElement($targetMuscles);
            $difficulty = $this->weightedRandom($difficulties, $difficultyWeights);
            $bodyAreaLabel = ExerciseBodyAreas::label($bodyArea);

            if ($i < count($knownNames)) {
                $name = $knownNames[$i];
            } else {
                $name = fake()->randomElement($positions).' '.$bodyAreaLabel.' '.fake()->randomElement($movements);
            }

            $suffix = 2;
            $baseName = $name;
            while (isset($usedNames[$name])) {
                $name = $baseName.' '.$suffix;
                $suffix++;
            }
            $usedNames[$name] = true;

            $exerciseOffset = $totalExercises > 1 ? $i / ($totalExercises - 1) : 0.0;
            $createdAt = $exerciseRangeStart
                ->copy()
                ->addSeconds((int) round($exerciseOffset * $exerciseRangeSeconds))
                ->toDateTime();

            $exercise = Exercise::query()->create([
                'user_id' => $therapistUserId,
                'name' => $name,
                'desc' => fake()->optional(0.85)->sentence(12),
                'instructions' => fake()->optional(0.9)->paragraph(2),
                'target_munscle' => $targetMuscle,
                'body_area' => $bodyArea,
                'difficulety_klevel' => $difficulty,
                'equipment_needed' => fake()->randomElement($equipmentOptions),
                'is_active' => fake()->boolean(88),
                'is_default' => false,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $exerciseIds[] = (int) $exercise->id;
            $this->exercisesCreated++;
        }

        return $exerciseIds;
    }

    private function generateFileNo(): string
    {
        $baseQuery = fn () => DB::table('patients')->where('file_no', 'like', 'P-%');

        $latest = match (DB::connection()->getDriverName()) {
            'pgsql' => $baseQuery()
                ->orderByRaw('CAST(SUBSTRING(file_no FROM 3) AS INTEGER) DESC')
                ->value('file_no'),
            default => $baseQuery()
                ->orderByRaw('CAST(SUBSTR(file_no, 3) AS INTEGER) DESC')
                ->value('file_no'),
        };

        if (blank($latest)) {
            return 'P-0001';
        }

        $number = (int) substr((string) $latest, 2);

        return 'P-'.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }
}
