<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\MedicalHistory;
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
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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
            ->where('status', 'active')
            ->first();

        $this->seedClinicalHistory($patientUser);
        $this->seedPhysicalAssessment($activeInjury);
        $exerciseIds = $this->resolveExerciseIds($therapistUser);
        $sessionIds = $this->seedSessions($activeInjury, (int) $therapistUser->id, $exerciseIds);
        $this->seedAppointments($patient, $activeInjury, (int) $therapistUser->id, $sessionIds);
        $this->seedFormEntries($patientUser, $therapistUser, $activeInjury, $sessionIds);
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
                'since' => now()->subYears(3)->toDateString(),
                'notes' => 'Well controlled with lifestyle changes.',
            ]);
        }

        if (! MedicationHistory::query()->where('user_id', $patientUser->id)->exists()) {
            MedicationHistory::query()->create([
                'user_id' => $patientUser->id,
                'medicationm_name' => 'Ibuprofen',
                'dosage' => '400mg',
                'frequency' => 'As needed',
                'start_date' => now()->subWeeks(6)->toDateString(),
                'end_date' => null,
            ]);
        }

        if (! SurgicalHistory::query()->where('user_id', $patientUser->id)->exists()) {
            SurgicalHistory::query()->create([
                'user_id' => $patientUser->id,
                'surgery_name' => 'Appendectomy',
                'surgery_date' => now()->subYears(10)->toDateString(),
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

    private function seedPhysicalAssessment(?Injury $injury): void
    {
        if ($injury === null) {
            return;
        }

        if (InjuryPhysicalAssessment::query()->where('injury_id', $injury->id)->exists()) {
            return;
        }

        InjuryPhysicalAssessment::query()->create([
            'injury_id' => $injury->id,
            'pain_level' => 6,
            'inspection' => 'Antalgic posture with reduced lumbar lordosis.',
            'palpation' => 'Tenderness over L4-L5 paraspinals.',
            'rom_data' => [
                'flexion' => '60°',
                'extension' => '15°',
                'lateral_flexion' => '20° each side',
            ],
            'strength_data' => [
                'core' => '3/5',
                'glutes' => '4/5',
            ],
            'medications_for_problem' => 'Ibuprofen PRN',
            'functional_limitations' => 'Difficulty sitting > 30 minutes.',
            'sensory_motor_reflexes' => 'DTRs intact bilaterally.',
            'ergo_gait' => 'Normal gait pattern.',
        ]);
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
    private function seedSessions(?Injury $injury, int $therapistUserId, array $exerciseIds): array
    {
        if ($injury === null) {
            return [];
        }

        if (WorkoutSession::query()->where('injury_id', $injury->id)->exists()) {
            return WorkoutSession::query()
                ->where('injury_id', $injury->id)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        $sessionDates = [
            ['date' => now()->subWeeks(5), 'before' => 7, 'after' => 6],
            ['date' => now()->subWeeks(4), 'before' => 6, 'after' => 5],
            ['date' => now()->subWeeks(2), 'before' => 5, 'after' => 4],
            ['date' => now()->subDays(5), 'before' => 4, 'after' => 3],
        ];

        $sessionIds = [];

        foreach ($sessionDates as $index => $row) {
            $session = WorkoutSession::query()->create([
                'injury_id' => $injury->id,
                'therapist_id' => $therapistUserId,
                'session_date' => $row['date']->toDateString(),
                'pain_level_before' => $row['before'],
                'pain_level_after' => $row['after'],
                'progression_evaluation' => 'Steady improvement in mobility.',
                'duration_minutes' => 45,
                'notes' => 'Session '.($index + 1).' — core stability focus.',
            ]);

            $sessionIds[] = (int) $session->id;

            foreach (array_slice($exerciseIds, 0, 2) as $exerciseId) {
                DB::table('session_exercise')->insert([
                    'session_id' => $session->id,
                    'exercise_id' => $exerciseId,
                    'sets' => 3,
                    'reps' => 12,
                    'duration_seconds' => null,
                    'eequipment' => null,
                    'notes' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $sessionIds;
    }

    /**
     * @param  list<int>  $sessionIds
     */
    private function seedAppointments(
        Patient $patient,
        ?Injury $injury,
        int $therapistUserId,
        array $sessionIds,
    ): void {
        if (AppointmentSchedule::query()->where('therapist_id', $therapistUserId)->exists()) {
            return;
        }

        $today = Carbon::today();
        $completedSessionId = $sessionIds[2] ?? null;

        $appointments = [
            [
                'date' => $today->toDateString(),
                'time' => '10:00:00',
                'duration' => 45,
                'type' => AppointmentType::FollowUp,
                'status' => AppointmentStatus::Scheduled,
                'notes' => 'Follow-up for lower back progress.',
            ],
            [
                'date' => $today->copy()->addDays(2)->toDateString(),
                'time' => '14:30:00',
                'duration' => 60,
                'type' => AppointmentType::ReAssessment,
                'status' => AppointmentStatus::Scheduled,
                'notes' => 'Reassess ROM and pain levels.',
            ],
            [
                'date' => $today->copy()->subDays(5)->toDateString(),
                'time' => '09:00:00',
                'duration' => 45,
                'type' => AppointmentType::FollowUp,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Completed session — good compliance.',
                'workout_session_id' => $completedSessionId,
            ],
            [
                'date' => $today->copy()->subDays(10)->toDateString(),
                'time' => '11:00:00',
                'duration' => 30,
                'type' => AppointmentType::Initial,
                'status' => AppointmentStatus::Completed,
                'notes' => 'Initial evaluation completed.',
            ],
            [
                'date' => $today->copy()->subDays(3)->toDateString(),
                'time' => '16:00:00',
                'duration' => 45,
                'type' => AppointmentType::FollowUp,
                'status' => AppointmentStatus::Missed,
                'notes' => 'Patient did not attend.',
            ],
        ];

        foreach ($appointments as $row) {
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
            $entry = FormEntry::query()->create([
                'template_id' => $patientTemplate->id,
                'patient_user_id' => $patientUser->id,
                'injury_id' => null,
                'session_id' => null,
                'therapist_id' => $therapistUser->id,
                'filled_at' => now()->subMonths(2),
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
                $entry = FormEntry::query()->create([
                    'template_id' => $caseTemplate->id,
                    'patient_user_id' => $patientUser->id,
                    'injury_id' => $injury->id,
                    'session_id' => null,
                    'therapist_id' => $therapistUser->id,
                    'filled_at' => now()->subWeeks(6),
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
                $entry = FormEntry::query()->create([
                    'template_id' => $sessionTemplate->id,
                    'patient_user_id' => $patientUser->id,
                    'injury_id' => null,
                    'session_id' => $sessionId,
                    'therapist_id' => $therapistUser->id,
                    'filled_at' => now()->subWeeks(5),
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
                'created_at' => now()->subMonths(2),
            ],
            [
                'title' => 'Appointment reminder',
                'message' => 'Follow-up session with Sarah Demo today at 10:00.',
                'type' => 'appointment_reminder',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => now()->subHours(3),
            ],
            [
                'title' => 'Missed appointment',
                'message' => 'Sarah Demo missed their scheduled session.',
                'type' => 'appointment_missed',
                'status' => 'read',
                'read_at' => now()->subDays(2),
                'created_at' => now()->subDays(3),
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
                'created_at' => now()->subWeek(),
            ],
            [
                'title' => 'Subscription payment received',
                'message' => 'Starter plan payment from Physio Demo.',
                'type' => 'payment_received',
                'status' => 'read',
                'read_at' => now()->subDays(5),
                'created_at' => now()->subWeeks(2),
            ],
            [
                'title' => 'Storage usage alert',
                'message' => 'Therapist storage approaching quota threshold.',
                'type' => 'storage_warning',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => now()->subDay(),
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
