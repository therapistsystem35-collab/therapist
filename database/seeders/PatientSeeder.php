<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Support\ByteFormatter;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PatientSeeder extends Seeder
{
    public const DEMO_PATIENT_EMAIL = 'patient1@example.com';

    /**
     * @var list<array{
     *     email: string,
     *     first_name: string,
     *     last_name: string,
     *     phone: string,
     *     date_of_birth: string,
     *     gender: string,
     *     file_no: string,
     *     first_visit_date: string,
     *     with_demo_data: bool
     * }>
     */
    private const DEMO_PATIENTS = [
        [
            'email' => 'patient1@example.com',
            'first_name' => 'Sarah',
            'last_name' => 'Demo',
            'phone' => '+96170000001',
            'date_of_birth' => '1992-06-15',
            'gender' => 'female',
            'file_no' => 'DEMO-P001',
            'first_visit_date' => '2026-01-15',
            'with_demo_data' => true,
        ],
        [
            'email' => 'patient2@example.com',
            'first_name' => 'James',
            'last_name' => 'Demo',
            'phone' => '+96170000002',
            'date_of_birth' => '1988-03-22',
            'gender' => 'male',
            'file_no' => 'DEMO-P002',
            'first_visit_date' => '2026-02-10',
            'with_demo_data' => false,
        ],
        [
            'email' => 'patient3@example.com',
            'first_name' => 'Emma',
            'last_name' => 'Demo',
            'phone' => '+96170000003',
            'date_of_birth' => '1995-11-08',
            'gender' => 'female',
            'file_no' => 'DEMO-P003',
            'first_visit_date' => '2026-04-02',
            'with_demo_data' => false,
        ],
    ];

    /**
     * Seed demo patient accounts for local development.
     *
     * Requires {@see DemoTherapistAccountSeeder} to run first.
     *
     * - Patient portal: /patient-dashboard
     * - Credentials: patient1@example.com … patient3@example.com / password
     */
    public function run(): void
    {
        $therapistUser = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapistUser === null) {
            $this->command?->warn(
                'Demo therapist "'.DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL.'" not found. Run DemoTherapistAccountSeeder first.',
            );

            return;
        }

        $therapistUserId = (int) $therapistUser->id;

        foreach (self::DEMO_PATIENTS as $demoPatient) {
            $this->seedPatient($demoPatient, $therapistUserId);
        }

        $this->command?->info('Seeded '.count(self::DEMO_PATIENTS).' patient accounts (password: password).');
    }

    /**
     * @param array{
     *     email: string,
     *     first_name: string,
     *     last_name: string,
     *     phone: string,
     *     date_of_birth: string,
     *     gender: string,
     *     file_no: string,
     *     first_visit_date: string,
     *     with_demo_data: bool
     * } $demoPatient
     */
    private function seedPatient(array $demoPatient, int $therapistUserId): void
    {
        $claimedAt = Carbon::parse($demoPatient['first_visit_date'])->addDays(2);

        $patientUser = User::updateOrCreate(
            ['email' => $demoPatient['email']],
            [
                'first_name' => $demoPatient['first_name'],
                'middle_name' => null,
                'last_name' => $demoPatient['last_name'],
                'phone' => $demoPatient['phone'],
                'date_of_birth' => $demoPatient['date_of_birth'],
                'gender' => $demoPatient['gender'],
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'is_active' => true,
                'account_claimed_at' => $claimedAt,
            ],
        );

        app(UserService::class)->assignRole($patientUser, UserRole::Patient);

        $patient = Patient::firstOrCreate(
            ['user_id' => $patientUser->id, 'therapist_id' => $therapistUserId],
            [
                'file_no' => $demoPatient['file_no'],
                'first_visit_date' => $demoPatient['first_visit_date'],
                'is_active' => true,
                'is_clinic_patient' => true,
                'is_private_patient' => false,
                'reports_access_status' => PatientReportsAccessStatus::Approved->value,
            ],
        );

        if ($patient->first_visit_date === null) {
            $patient->forceFill([
                'first_visit_date' => $demoPatient['first_visit_date'],
            ])->save();
        }

        if (! $patient->is_clinic_patient) {
            $patient->forceFill([
                'is_clinic_patient' => true,
                'is_private_patient' => false,
            ])->save();
        }

        if ($patient->reports_access_status !== PatientReportsAccessStatus::Approved) {
            $patient->forceFill([
                'reports_access_status' => PatientReportsAccessStatus::Approved->value,
            ])->save();
        }

        if (! $demoPatient['with_demo_data']) {
            return;
        }

        $this->seedCases($patientUser, $therapistUserId);
        $this->seedDocuments($patientUser, $therapistUserId);
        $this->seedNotifications($patientUser, $therapistUserId);
        $this->seedChild($patientUser, $therapistUserId);
    }

    /**
     * patient1 is also the guardian (mother) of a child under the same therapist, so her account shows
     * both her own care and her child's. The child has no login: no email, no phone, random password.
     */
    private function seedChild(User $guardianUser, int $therapistUserId): void
    {
        $childUser = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $guardianUser->id)
            ->with('patient.user')
            ->get()
            ->map(fn (GuardianPatient $link): ?User => $link->patient?->user)
            ->first(fn (?User $user): bool => $user !== null && $user->first_name === 'Lina' && $user->last_name === 'Demo');

        if ($childUser === null) {
            $childUser = User::query()->create([
                'first_name' => 'Lina',
                'middle_name' => null,
                'last_name' => 'Demo',
                'email' => null,
                'phone' => null,
                'date_of_birth' => '2018-04-10',
                'gender' => 'female',
                'password' => Hash::make(Str::password(40)),
                'is_active' => true,
            ]);

            app(UserService::class)->assignRole($childUser, UserRole::Patient);
        }

        $childPatient = Patient::firstOrCreate(
            ['user_id' => $childUser->id, 'therapist_id' => $therapistUserId],
            [
                'file_no' => 'DEMO-P001-C1',
                'first_visit_date' => '2026-03-05',
                'is_active' => true,
                'is_clinic_patient' => true,
                'is_private_patient' => false,
                'reports_access_status' => PatientReportsAccessStatus::Approved->value,
            ],
        );

        GuardianPatient::query()->firstOrCreate(
            ['guardian_user_id' => $guardianUser->id, 'patient_id' => $childPatient->id, 'revoked_at' => null],
            ['relationship' => 'mother'],
        );

        if (! Injury::query()->where('user_id', $childUser->id)->exists()) {
            $opened = Carbon::parse('2026-03-05');

            Injury::query()->create([
                'user_id' => $childUser->id,
                'therapist_id' => $therapistUserId,
                'title' => 'Ankle Sprain Recovery',
                'diagnose' => 'Grade I lateral ankle sprain',
                'injury_type' => 'Acute',
                'body_area' => 'Ankle',
                'severity' => 'mild',
                'cause' => 'Twisted ankle playing football at school',
                'injury_date' => $opened->toDateString(),
                'end_date' => null,
                'status' => 'active',
                'notes' => 'Balance and strengthening exercises at home.',
                'created_at' => $opened,
                'updated_at' => $opened,
            ]);
        }
    }

    private function seedCases(User $patientUser, int $therapistUserId): void
    {
        if (Injury::query()->where('user_id', $patientUser->id)->exists()) {
            return;
        }

        // Shoulder case in Jan–Mar; back case from May → ongoing (separate periods).
        $shoulderOpened = Carbon::parse('2026-01-22');
        $shoulderClosed = Carbon::parse('2026-03-25');
        $backOpened = Carbon::parse('2026-05-12');

        Injury::query()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistUserId,
            'title' => 'Right Shoulder Recovery',
            'diagnose' => 'Rotator cuff strain',
            'injury_type' => 'Acute',
            'body_area' => 'Shoulder',
            'severity' => 'mild',
            'cause' => 'Overhead lifting injury',
            'injury_date' => $shoulderOpened->toDateString(),
            'end_date' => $shoulderClosed->toDateString(),
            'status' => 'closed',
            'notes' => 'Completed full range-of-motion protocol.',
            'created_at' => $shoulderOpened,
            'updated_at' => $shoulderClosed,
        ]);

        Injury::query()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistUserId,
            'title' => 'Lower Back Rehabilitation',
            'diagnose' => 'Lumbar disc herniation',
            'injury_type' => 'Chronic',
            'body_area' => 'Lower Back',
            'severity' => 'moderate',
            'cause' => 'Prolonged desk work with poor posture',
            'injury_date' => $backOpened->toDateString(),
            'end_date' => null,
            'status' => 'active',
            'notes' => 'Focus on core stability and mobility exercises.',
            'created_at' => $backOpened,
            'updated_at' => $backOpened,
        ]);
    }

    private function seedDocuments(User $patientUser, int $therapistUserId): void
    {
        if (PatientDocument::query()->where('user_id', $patientUser->id)->exists()) {
            return;
        }

        $documents = [
            [
                'file_name' => 'lumbar-mri-report.pdf',
                'file_type' => 'pdf',
                'file_size' => 245_760,
                'category' => 'MRI',
                'hash' => 'demo-patient1-lumbar-mri',
            ],
            [
                'file_name' => 'shoulder-xray.jpg',
                'file_type' => 'jpg',
                'file_size' => 512_000,
                'category' => 'X-Ray',
                'hash' => 'demo-patient1-shoulder-xray',
            ],
            [
                'file_name' => 'gp-referral-letter.pdf',
                'file_type' => 'pdf',
                'file_size' => 98_304,
                'category' => 'Referral Letter',
                'hash' => 'demo-patient1-referral',
            ],
        ];

        foreach ($documents as $document) {
            PatientDocument::query()->create([
                'user_id' => $patientUser->id,
                'uploaded_by' => $therapistUserId,
                'file_path' => "patients/{$patientUser->id}/{$document['file_name']}",
                'file_name' => $document['file_name'],
                'file_type' => $document['file_type'],
                'file_size' => $document['file_size'],
                'formatted_file_size' => ByteFormatter::format($document['file_size']),
                'file_hash' => hash('sha256', $document['hash']),
                'category' => $document['category'],
            ]);
        }
    }

    private function seedNotifications(User $patientUser, int $therapistUserId): void
    {
        if (Notification::query()->where('to_user_id', $patientUser->id)->exists()) {
            return;
        }

        $therapistUser = User::query()->find($therapistUserId);
        $therapistName = trim(collect([$therapistUser?->first_name, $therapistUser?->last_name])->filter()->implode(' '));
        $therapistName = $therapistName !== '' ? $therapistName : 'Physio Demo';

        $entries = [
            [
                'title' => 'New therapist on your care team',
                'message' => "Dr. {$therapistName} has been added to your care team.",
                'body' => "Dr. {$therapistName} has been added to your care team.",
                'type' => 'therapist_linked',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => Carbon::parse('2026-01-17'),
            ],
            [
                'title' => 'Exercise plan assigned',
                'message' => 'Your therapist assigned a new home exercise plan for Lower Back Rehabilitation.',
                'body' => 'Your therapist assigned a new home exercise plan for Lower Back Rehabilitation.',
                'type' => 'physio_exercise_plan_assigned',
                'status' => 'unread',
                'read_at' => null,
                'created_at' => Carbon::parse('2026-05-20'),
            ],
            [
                'title' => 'Session completed',
                'message' => 'Your session on Jul 15, 2026 has been recorded.',
                'body' => 'Your session on Jul 15, 2026 has been recorded.',
                'type' => 'physio_session_completed',
                'status' => 'read',
                'read_at' => Carbon::parse('2026-07-16'),
                'created_at' => Carbon::parse('2026-07-15'),
            ],
            [
                'title' => 'Reports access approved',
                'message' => 'You approved file sharing with '.$therapistName.'.',
                'body' => 'You approved file sharing with '.$therapistName.'.',
                'type' => 'reports_access_request',
                'status' => 'read',
                'read_at' => Carbon::parse('2026-02-20'),
                'created_at' => Carbon::parse('2026-02-15'),
            ],
            [
                'title' => 'Case closed',
                'message' => 'Your Right Shoulder Recovery case has been marked as closed.',
                'body' => 'Your Right Shoulder Recovery case has been marked as closed.',
                'type' => 'case_closed',
                'status' => 'read',
                'read_at' => Carbon::parse('2026-03-26'),
                'created_at' => Carbon::parse('2026-03-25'),
            ],
        ];

        foreach ($entries as $entry) {
            Notification::query()->create([
                'from_user_id' => $therapistUserId,
                'to_user_id' => $patientUser->id,
                'user_id' => $patientUser->id,
                'title' => $entry['title'],
                'message' => $entry['message'],
                'body' => $entry['body'],
                'type' => $entry['type'],
                'status' => $entry['status'],
                'read_at' => $entry['read_at'],
                'created_at' => $entry['created_at'],
                'updated_at' => $entry['created_at'],
            ]);
        }
    }
}
