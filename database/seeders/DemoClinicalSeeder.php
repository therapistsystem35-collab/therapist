<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryLifestyle;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;
use App\Domains\Injuries\Models\InjuryPsychological;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Enums\TemplateLevel;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Database\Seeders\FullDemo\FullDemoScale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Rich clinical path for patient1@example.com under physio@example.com.
 *
 * Sessions, appointments, assessments, and form entries use absolute dates
 * spread across {@see FullDemoScale::DATE_START} → {@see FullDemoScale::DATE_END}.
 */
class DemoClinicalSeeder extends Seeder
{
    public function run(): void
    {
        $therapistUser = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        $patientUser = User::query()
            ->where('email', PatientSeeder::DEMO_PATIENT_EMAIL)
            ->first();

        if ($therapistUser === null || $patientUser === null) {
            $this->command?->warn('Demo therapist or patient not found — skipping clinical demo data.');

            return;
        }

        $patient = Patient::query()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $therapistUser->id)
            ->first();

        if ($patient === null) {
            return;
        }

        $activeInjury = Injury::query()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $therapistUser->id)
            ->where('status', 'active')
            ->first();

        $closedInjury = Injury::query()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $therapistUser->id)
            ->where('status', 'closed')
            ->first();

        $this->seedClinicalHistory($patientUser);
        $this->seedPhysicalAssessments($activeInjury, $closedInjury);
        $this->seedLifestyleAndPsychological($activeInjury);
        $exerciseIds = $this->resolveExerciseIds($therapistUser);
        $sessionIds = $this->seedSessions($activeInjury, $closedInjury, (int) $therapistUser->id, $exerciseIds);
        $this->seedAppointments($patient, $activeInjury, $closedInjury, (int) $therapistUser->id, $sessionIds);
        $this->seedFormEntries($patientUser, $therapistUser, $activeInjury, $sessionIds);
        $this->seedSecondaryDemoPatients($therapistUser, $exerciseIds);
        $this->seedPhysioNotifications($therapistUser, $patientUser);
        $this->seedAdminNotifications($patientUser);
    }

    private function seedClinicalHistory(User $patientUser): void
    {
        if (! MedicalHistory::query()->where('user_id', $patientUser->id)->exists()) {
            MedicalHistory::query()->create([
                'user_id' => $patientUser->id,
                'chronic_disease' => 'Mild hypertension',
                'allergies' => 'Penicillin',
                'since' => '2023-01-15',
                'notes' => 'Well controlled with lifestyle changes.',
            ]);
        }

        if (! MedicationHistory::query()->where('user_id', $patientUser->id)->exists()) {
            MedicationHistory::query()->create([
                'user_id' => $patientUser->id,
                'medicationm_name' => 'Ibuprofen',
                'dosage' => '400mg',
                'frequency' => 'As needed',
                'start_date' => '2026-05-01',
                'end_date' => null,
            ]);
        }

        if (! SurgicalHistory::query()->where('user_id', $patientUser->id)->exists()) {
            SurgicalHistory::query()->create([
                'user_id' => $patientUser->id,
                'surgery_name' => 'Appendectomy',
                'surgery_date' => '2016-03-10',
                'hospital' => 'Demo General Hospital',
                'surgeon' => 'Dr. Smith',
                'notes' => 'No complications.',
            ]);
        }

        if (! PreviousRehabilation::query()->where('user_id', $patientUser->id)->exists()) {
            PreviousRehabilation::query()->create([
                'user_id' => $patientUser->id,
                'condition' => 'Neck strain from motor vehicle accident',
                'treatment_type' => 'Physiotherapy',
                'duration' => '6 weeks',
                'clinic' => 'City Rehab Center',
                'notes' => 'Full recovery achieved.',
            ]);
        }
    }

    private function seedPhysicalAssessments(?Injury $activeInjury, ?Injury $closedInjury): void
    {
        if ($activeInjury !== null && ! InjuryPhysicalAssessment::query()->where('injury_id', $activeInjury->id)->exists()) {
            // Initial + mid-course reassessment on the active back case.
            InjuryPhysicalAssessment::query()->create([
                'injury_id' => $activeInjury->id,
                'pain_level' => 7,
                'inspection' => 'Antalgic posture with reduced lumbar lordosis.',
                'palpation' => 'Tenderness over L4-L5 paraspinals.',
                'rom_data' => [
                    'flexion' => '45°',
                    'extension' => '10°',
                    'lateral_flexion' => '15° each side',
                ],
                'strength_data' => [
                    'core' => '3/5',
                    'glutes' => '3/5',
                ],
                'medications_for_problem' => 'Ibuprofen PRN',
                'functional_limitations' => 'Difficulty sitting > 20 minutes.',
                'sensory_motor_reflexes' => 'DTRs intact bilaterally.',
                'ergo_gait' => 'Antalgic gait pattern.',
                'created_at' => Carbon::parse('2026-05-14'),
                'updated_at' => Carbon::parse('2026-05-14'),
            ]);

            InjuryPhysicalAssessment::query()->create([
                'injury_id' => $activeInjury->id,
                'pain_level' => 4,
                'inspection' => 'Improved posture; lordosis approaching normal.',
                'palpation' => 'Mild residual tenderness L4-L5.',
                'rom_data' => [
                    'flexion' => '70°',
                    'extension' => '20°',
                    'lateral_flexion' => '25° each side',
                ],
                'strength_data' => [
                    'core' => '4/5',
                    'glutes' => '4/5',
                ],
                'medications_for_problem' => 'Ibuprofen PRN (reduced use)',
                'functional_limitations' => 'Can sit 45+ minutes with breaks.',
                'sensory_motor_reflexes' => 'DTRs intact bilaterally.',
                'ergo_gait' => 'Near-normal gait pattern.',
                'created_at' => Carbon::parse('2026-07-08'),
                'updated_at' => Carbon::parse('2026-07-08'),
            ]);
        }

        if ($closedInjury !== null && ! InjuryPhysicalAssessment::query()->where('injury_id', $closedInjury->id)->exists()) {
            InjuryPhysicalAssessment::query()->create([
                'injury_id' => $closedInjury->id,
                'pain_level' => 2,
                'inspection' => 'No visible deformity; full scapular rhythm restored.',
                'palpation' => 'Non-tender rotator cuff insertion.',
                'rom_data' => [
                    'flexion' => '170°',
                    'abduction' => '165°',
                    'external_rotation' => '80°',
                ],
                'strength_data' => [
                    'supraspinatus' => '5/5',
                    'infraspinatus' => '4/5',
                ],
                'functional_limitations' => 'Occasional fatigue with overhead sport.',
                'created_at' => Carbon::parse('2026-03-20'),
                'updated_at' => Carbon::parse('2026-03-20'),
            ]);
        }
    }

    private function seedLifestyleAndPsychological(?Injury $injury): void
    {
        if ($injury === null) {
            return;
        }

        if (! InjuryLifestyle::query()->where('injury_id', $injury->id)->exists()) {
            InjuryLifestyle::query()->create([
                'injury_id' => $injury->id,
                'physical_activities_level' => 'moderate',
                'work_type' => 'Sedentary desk work',
                'sleep_quality' => 'fair',
                'diet_quality' => 'good',
                'smoking' => 'No',
                'alcohol' => 'occasional',
                'notes' => 'Works long hours at a laptop; limited standing breaks.',
            ]);
        }

        if (! InjuryPsychological::query()->where('injury_id', $injury->id)->exists()) {
            InjuryPsychological::query()->create([
                'injury_id' => $injury->id,
                'stress_level' => 6,
                'motivation_level' => 8,
                'mental_barriers' => 'Fear of re-injury when lifting.',
                'compliance_level' => 7,
                'notes' => 'Highly motivated; needs pacing education.',
            ]);
        }
    }

    /**
     * @return list<int>
     */
    private function resolveExerciseIds(User $therapistUser): array
    {
        return Exercise::query()
            ->where(function ($query) use ($therapistUser): void {
                $query->where('is_default', true)
                    ->orWhere('user_id', $therapistUser->id);
            })
            ->where('is_active', true)
            ->limit(5)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<int>
     */
    private function seedSessions(
        ?Injury $activeInjury,
        ?Injury $closedInjury,
        int $therapistUserId,
        array $exerciseIds,
    ): array {
        $sessionIds = [];

        if ($activeInjury !== null && ! WorkoutSession::query()->where('injury_id', $activeInjury->id)->exists()) {
            // Spread across May → July so analysis monthly series is not a single cluster.
            $sessionDates = [
                ['date' => '2026-05-20', 'before' => 7, 'after' => 6],
                ['date' => '2026-06-03', 'before' => 6, 'after' => 5],
                ['date' => '2026-06-17', 'before' => 5, 'after' => 4],
                ['date' => '2026-07-01', 'before' => 4, 'after' => 3],
                ['date' => '2026-07-15', 'before' => 4, 'after' => 2],
            ];

            foreach ($sessionDates as $index => $row) {
                $at = Carbon::parse($row['date']);
                $session = WorkoutSession::query()->create([
                    'injury_id' => $activeInjury->id,
                    'therapist_id' => $therapistUserId,
                    'session_date' => $at->toDateString(),
                    'pain_level_before' => $row['before'],
                    'pain_level_after' => $row['after'],
                    'progression_evaluation' => 'Steady improvement in mobility.',
                    'duration_minutes' => 45,
                    'notes' => 'Session '.($index + 1).' — core stability focus.',
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);

                $sessionIds[] = (int) $session->id;
                $this->attachExercises((int) $session->id, $exerciseIds, $at);
            }
        } elseif ($activeInjury !== null) {
            $sessionIds = WorkoutSession::query()
                ->where('injury_id', $activeInjury->id)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        if ($closedInjury !== null && ! WorkoutSession::query()->where('injury_id', $closedInjury->id)->exists()) {
            // Shoulder case sessions in Jan–Mar (separate period from active case).
            foreach (['2026-01-28', '2026-02-11', '2026-02-25', '2026-03-11'] as $index => $date) {
                $at = Carbon::parse($date);
                $session = WorkoutSession::query()->create([
                    'injury_id' => $closedInjury->id,
                    'therapist_id' => $therapistUserId,
                    'session_date' => $at->toDateString(),
                    'pain_level_before' => 5 - min(3, $index),
                    'pain_level_after' => 3 - min(2, $index),
                    'progression_evaluation' => 'Shoulder ROM progressing well.',
                    'duration_minutes' => 40,
                    'notes' => 'Shoulder session '.($index + 1).'.',
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);
                $this->attachExercises((int) $session->id, $exerciseIds, $at);
            }
        }

        return $sessionIds;
    }

    /**
     * @param  list<int>  $exerciseIds
     */
    private function attachExercises(int $sessionId, array $exerciseIds, Carbon $at): void
    {
        foreach (array_slice($exerciseIds, 0, 2) as $exerciseId) {
            DB::table('session_exercise')->insert([
                'session_id' => $sessionId,
                'exercise_id' => $exerciseId,
                'sets' => 3,
                'reps' => 12,
                'duration_seconds' => null,
                'eequipment' => null,
                'notes' => null,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }

    /**
     * @param  list<int>  $sessionIds
     */
    private function seedAppointments(
        Patient $patient,
        ?Injury $activeInjury,
        ?Injury $closedInjury,
        int $therapistUserId,
        array $sessionIds,
    ): void {
        // Only skip if this patient already has appointments (analytics patients may exist later).
        if (AppointmentSchedule::query()
            ->where('therapist_id', $therapistUserId)
            ->where('patient_id', $patient->id)
            ->exists()
        ) {
            return;
        }

        $completedSessionId = $sessionIds[2] ?? ($sessionIds[0] ?? null);

        // Deliberately in different months — not the same fortnight.
        $appointments = [
            [
                'date' => '2026-01-22',
                'time' => '10:00:00',
                'duration' => 45,
                'type' => AppointmentType::Initial,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Initial shoulder evaluation.',
                'injury' => $closedInjury,
            ],
            [
                'date' => '2026-02-18',
                'time' => '11:00:00',
                'duration' => 45,
                'type' => AppointmentType::FollowUp,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Shoulder follow-up — good compliance.',
                'injury' => $closedInjury,
            ],
            [
                'date' => '2026-03-18',
                'time' => '09:30:00',
                'duration' => 30,
                'type' => AppointmentType::Discharge,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Shoulder case discharge visit.',
                'injury' => $closedInjury,
            ],
            [
                'date' => '2026-05-14',
                'time' => '10:00:00',
                'duration' => 60,
                'type' => AppointmentType::Initial,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Initial lower-back evaluation.',
                'injury' => $activeInjury,
            ],
            [
                'date' => '2026-06-10',
                'time' => '14:00:00',
                'duration' => 45,
                'type' => AppointmentType::FollowUp,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Completed session — good compliance.',
                'injury' => $activeInjury,
                'workout_session_id' => $completedSessionId,
            ],
            [
                'date' => '2026-06-24',
                'time' => '16:00:00',
                'duration' => 45,
                'type' => AppointmentType::FollowUp,
                'status' => AppointmentStatus::Missed,
                'notes' => 'Patient did not attend.',
                'injury' => $activeInjury,
            ],
            [
                'date' => '2026-07-08',
                'time' => '09:00:00',
                'duration' => 45,
                'type' => AppointmentType::ReAssessment,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Reassess ROM and pain levels.',
                'injury' => $activeInjury,
            ],
            [
                'date' => '2026-07-22',
                'time' => '10:00:00',
                'duration' => 45,
                'type' => AppointmentType::FollowUp,
                'status' => AppointmentStatus::Scheduled,
                'notes' => 'Follow-up for lower back progress.',
                'injury' => $activeInjury,
            ],
            [
                'date' => '2026-07-25',
                'time' => '14:30:00',
                'duration' => 60,
                'type' => AppointmentType::FollowUp,
                'status' => AppointmentStatus::Scheduled,
                'notes' => 'Same-day follow-up slot for calendar demo.',
                'injury' => $activeInjury,
            ],
        ];

        foreach ($appointments as $row) {
            /** @var Injury|null $injury */
            $injury = $row['injury'];

            AppointmentSchedule::query()->create([
                'therapist_id' => $therapistUserId,
                'patient_id' => $patient->id,
                'injury_id' => $injury?->id,
                'date' => $row['date'],
                'time' => $row['time'],
                'duration' => $row['duration'],
                'type' => $row['type'],
                'status' => $row['status'],
                'notes' => $row['notes'],
                'workout_session_id' => $row['workout_session_id'] ?? null,
                'created_at' => Carbon::parse($row['date']),
                'updated_at' => Carbon::parse($row['date']),
            ]);
        }
    }

    /**
     * @param  list<int>  $sessionIds
     */
    private function seedFormEntries(
        User $patientUser,
        User $therapistUser,
        ?Injury $injury,
        array $sessionIds,
    ): void {
        if (FormEntry::query()->where('patient_user_id', $patientUser->id)->exists()) {
            return;
        }

        $patientTemplate = Template::query()
            ->where('type', TemplateType::System->value)
            ->where('level', TemplateLevel::Patient->value)
            ->first();

        if ($patientTemplate !== null) {
            $fields = $patientTemplate->fields()->orderBy('order_indx')->get();
            $filledAt = Carbon::parse('2026-01-20');
            $entry = FormEntry::query()->create([
                'template_id' => $patientTemplate->id,
                'patient_user_id' => $patientUser->id,
                'injury_id' => null,
                'session_id' => null,
                'therapist_id' => $therapistUser->id,
                'assigned_at' => $filledAt,
                'filled_at' => $filledAt,
            ]);

            foreach ($fields as $field) {
                FormAnswer::query()->create([
                    'form_entry_id' => $entry->id,
                    'template_field_id' => $field->id,
                    'value' => match ($field->field_key) {
                        'chief_complaint' => 'Persistent lower back pain when sitting.',
                        'pain_onset' => '6 weeks ago',
                        'previous_treatment' => 'Over-the-counter NSAIDs with partial relief.',
                        default => 'Demo answer',
                    },
                ]);
            }
        }

        if ($injury !== null) {
            $caseTemplate = Template::query()
                ->where('type', TemplateType::System->value)
                ->where('level', TemplateLevel::Case->value)
                ->first();

            if ($caseTemplate !== null) {
                $fields = $caseTemplate->fields()->orderBy('order_indx')->get();
                $filledAt = Carbon::parse('2026-05-14');
                $entry = FormEntry::query()->create([
                    'template_id' => $caseTemplate->id,
                    'patient_user_id' => $patientUser->id,
                    'injury_id' => $injury->id,
                    'session_id' => null,
                    'therapist_id' => $therapistUser->id,
                    'assigned_at' => $filledAt,
                    'filled_at' => $filledAt,
                ]);

                foreach ($fields as $field) {
                    FormAnswer::query()->create([
                        'form_entry_id' => $entry->id,
                        'template_field_id' => $field->id,
                        'value' => match ($field->field_key) {
                            'diagnosis' => 'Lumbar disc herniation',
                            'pain_level' => '6',
                            'goals' => 'Return to desk work without pain.',
                            default => 'Demo answer',
                        },
                    ]);
                }
            }
        }

        $sessionId = $sessionIds[0] ?? null;

        if ($sessionId !== null) {
            $sessionTemplate = Template::query()
                ->where('type', TemplateType::System->value)
                ->where('level', TemplateLevel::Session->value)
                ->first();

            if ($sessionTemplate !== null) {
                $fields = $sessionTemplate->fields()->orderBy('order_indx')->get();
                $filledAt = Carbon::parse('2026-05-20');
                $entry = FormEntry::query()->create([
                    'template_id' => $sessionTemplate->id,
                    'patient_user_id' => $patientUser->id,
                    'injury_id' => null,
                    'session_id' => $sessionId,
                    'therapist_id' => $therapistUser->id,
                    'assigned_at' => $filledAt,
                    'filled_at' => $filledAt,
                ]);

                foreach ($fields as $field) {
                    FormAnswer::query()->create([
                        'form_entry_id' => $entry->id,
                        'template_field_id' => $field->id,
                        'value' => match ($field->field_key) {
                            'exercises' => 'Cat-Cow, Bird Dog, Glute Bridge',
                            'response' => 'Improved',
                            'next_plan' => 'Progress to side plank holds.',
                            default => 'Demo answer',
                        },
                    ]);
                }
            }
        }
    }

    /**
     * Light clinical coverage for patient2 / patient3 so Patients + Cases pages are not empty shells.
     *
     * @param  list<int>  $exerciseIds
     */
    private function seedSecondaryDemoPatients(User $therapistUser, array $exerciseIds): void
    {
        $specs = [
            'patient2@example.com' => [
                'case_open' => '2026-02-10',
                'case_title' => 'Left Knee Rehabilitation',
                'diagnose' => 'Patellofemoral pain syndrome',
                'body_area' => 'Knee',
                'severity' => 'mild',
                'status' => 'active',
                'sessions' => ['2026-02-24', '2026-03-24', '2026-05-12', '2026-07-07'],
                'appointments' => [
                    ['2026-02-10', '09:00:00', AppointmentType::Initial, AppointmentStatus::Completed],
                    ['2026-04-15', '11:00:00', AppointmentType::FollowUp, AppointmentStatus::Completed],
                    ['2026-07-21', '15:00:00', AppointmentType::FollowUp, AppointmentStatus::Scheduled],
                ],
            ],
            'patient3@example.com' => [
                'case_open' => '2026-04-02',
                'case_title' => 'Cervical Mobility Program',
                'diagnose' => 'Cervical spondylosis',
                'body_area' => 'Neck',
                'severity' => 'moderate',
                'status' => 'active',
                'sessions' => ['2026-04-16', '2026-05-28', '2026-07-09'],
                'appointments' => [
                    ['2026-04-02', '13:00:00', AppointmentType::Initial, AppointmentStatus::Completed],
                    ['2026-06-05', '10:30:00', AppointmentType::FollowUp, AppointmentStatus::Missed],
                    ['2026-07-23', '16:00:00', AppointmentType::ReAssessment, AppointmentStatus::Scheduled],
                ],
            ],
        ];

        foreach ($specs as $email => $spec) {
            $patientUser = User::query()->where('email', $email)->first();
            if ($patientUser === null) {
                continue;
            }

            $patient = Patient::query()
                ->where('user_id', $patientUser->id)
                ->where('therapist_id', $therapistUser->id)
                ->first();

            if ($patient === null) {
                continue;
            }

            $injury = Injury::query()
                ->where('user_id', $patientUser->id)
                ->where('therapist_id', $therapistUser->id)
                ->first();

            if ($injury === null) {
                $opened = Carbon::parse($spec['case_open']);
                $injury = Injury::query()->create([
                    'user_id' => $patientUser->id,
                    'therapist_id' => $therapistUser->id,
                    'title' => $spec['case_title'],
                    'diagnose' => $spec['diagnose'],
                    'injury_type' => 'Chronic',
                    'body_area' => $spec['body_area'],
                    'severity' => $spec['severity'],
                    'cause' => 'Demo secondary patient case.',
                    'injury_date' => $opened->toDateString(),
                    'end_date' => null,
                    'status' => $spec['status'],
                    'notes' => 'Seeded for physio panel testing.',
                    'created_at' => $opened,
                    'updated_at' => $opened,
                ]);
            }

            if (! InjuryPhysicalAssessment::query()->where('injury_id', $injury->id)->exists()) {
                InjuryPhysicalAssessment::query()->create([
                    'injury_id' => $injury->id,
                    'pain_level' => 5,
                    'inspection' => 'Mild compensatory patterns.',
                    'palpation' => 'Localized tenderness.',
                    'rom_data' => ['flexion' => 'restricted'],
                    'strength_data' => ['affected' => '4/5'],
                    'functional_limitations' => 'Activity-related discomfort.',
                    'created_at' => Carbon::parse($spec['case_open'])->addDay(),
                    'updated_at' => Carbon::parse($spec['case_open'])->addDay(),
                ]);
            }

            if (! WorkoutSession::query()->where('injury_id', $injury->id)->exists()) {
                foreach ($spec['sessions'] as $index => $date) {
                    $at = Carbon::parse($date);
                    $session = WorkoutSession::query()->create([
                        'injury_id' => $injury->id,
                        'therapist_id' => $therapistUser->id,
                        'session_date' => $at->toDateString(),
                        'pain_level_before' => 6 - min(3, $index),
                        'pain_level_after' => 4 - min(2, $index),
                        'duration_minutes' => 45,
                        'notes' => 'Secondary demo session '.($index + 1).'.',
                        'created_at' => $at,
                        'updated_at' => $at,
                    ]);
                    $this->attachExercises((int) $session->id, $exerciseIds, $at);
                }
            }

            if (! AppointmentSchedule::query()->where('patient_id', $patient->id)->exists()) {
                foreach ($spec['appointments'] as $index => [$date, $time, $type, $status]) {
                    $at = Carbon::parse($date);
                    AppointmentSchedule::query()->create([
                        'therapist_id' => $therapistUser->id,
                        'patient_id' => $patient->id,
                        'injury_id' => $injury->id,
                        'date' => $at->toDateString(),
                        'time' => $time,
                        'duration' => 45,
                        'type' => $type,
                        'status' => $status,
                        'notes' => 'Secondary demo appointment.',
                        'created_at' => $at,
                        'updated_at' => $at,
                    ]);
                }
            }
        }
    }

    private function seedPhysioNotifications(User $therapistUser, User $patientUser): void
    {
        if (Notification::query()->where('to_user_id', $therapistUser->id)->exists()) {
            return;
        }

        $entries = [
            [
                'title' => 'New patient assigned',
                'message' => 'Sarah Demo has been added to your patient list.',
                'type' => 'patient_assigned',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => Carbon::parse('2026-01-15'),
            ],
            [
                'title' => 'Appointment reminder',
                'message' => 'Follow-up session with Sarah Demo on Jul 25 at 14:30.',
                'type' => 'appointment_reminder',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => Carbon::parse('2026-07-24')->setTime(8, 0),
            ],
            [
                'title' => 'Missed appointment',
                'message' => 'Sarah Demo missed their scheduled session on Jun 24.',
                'type' => 'appointment_missed',
                'status' => 'read',
                'read_at' => Carbon::parse('2026-06-26'),
                'created_at' => Carbon::parse('2026-06-24'),
            ],
            [
                'title' => 'Case reassessment due',
                'message' => 'Lower Back Rehabilitation is due for reassessment.',
                'type' => 'assessment_due',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => Carbon::parse('2026-07-10'),
            ],
        ];

        foreach ($entries as $entry) {
            Notification::query()->create([
                'from_user_id' => $patientUser->id,
                'to_user_id' => $therapistUser->id,
                'user_id' => $therapistUser->id,
                'title' => $entry['title'],
                'message' => $entry['message'],
                'body' => $entry['message'],
                'type' => $entry['type'],
                'status' => $entry['status'],
                'read_at' => $entry['read_at'],
                'created_at' => $entry['created_at'],
                'updated_at' => $entry['created_at'],
            ]);
        }
    }

    private function seedAdminNotifications(User $patientUser): void
    {
        $admin = User::query()->where('email', 'admin@example.com')->first();

        if ($admin === null) {
            return;
        }

        if (Notification::query()->where('to_user_id', $admin->id)->exists()) {
            return;
        }

        $entries = [
            [
                'title' => 'New therapist registered',
                'message' => 'Physio Demo completed onboarding.',
                'type' => 'therapist_registered',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => Carbon::parse('2026-01-08'),
            ],
            [
                'title' => 'Subscription payment received',
                'message' => 'Starter plan payment from Physio Demo.',
                'type' => 'payment_received',
                'status' => 'read',
                'read_at' => Carbon::parse('2026-02-05'),
                'created_at' => Carbon::parse('2026-02-01'),
            ],
            [
                'title' => 'Storage usage alert',
                'message' => 'Therapist storage approaching quota threshold.',
                'type' => 'storage_warning',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => Carbon::parse('2026-07-18'),
            ],
        ];

        foreach ($entries as $entry) {
            Notification::query()->create([
                'from_user_id' => $patientUser->id,
                'to_user_id' => $admin->id,
                'user_id' => $admin->id,
                'title' => $entry['title'],
                'message' => $entry['message'],
                'body' => $entry['message'],
                'type' => $entry['type'],
                'status' => $entry['status'],
                'read_at' => $entry['read_at'],
                'created_at' => $entry['created_at'],
                'updated_at' => $entry['created_at'],
            ]);
        }
    }
}
