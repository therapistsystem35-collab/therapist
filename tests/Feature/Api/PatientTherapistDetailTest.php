<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

/**
 * @param  array<string, mixed>  $patientOverrides
 * @return array{patientUser: User, patient: Patient, therapistUser: User}
 */
function patientTherapistContext(array $patientOverrides = []): array
{
    $therapistUser = User::factory()->therapist()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'phone' => '+9617'.random_int(1000000, 9999999),
        'email' => 'jane-td-'.uniqid().'@example.com',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
        'phone' => '+96170'.random_int(100000, 999999),
    ]);
    $patient = Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved,
        'file_no' => 'TL-'.random_int(100000, 999999),
    ], $patientOverrides));

    return compact('patientUser', 'patient', 'therapistUser');
}

function patientTherapistUrl(int $patientId): string
{
    return '/api/patient/relationships/'.rawurlencode(EncryptedId::encode($patientId));
}

describe('patient therapist detail API', function (): void {
    it('returns 401 for guests and 403 for a therapist', function (): void {
        $this->getJson('/api/patient/relationships/'.rawurlencode(EncryptedId::encode(1)))->assertUnauthorized();

        $this->actingAs(User::factory()->therapist()->create())
            ->getJson(patientTherapistUrl(1))
            ->assertForbidden();
    });

    it('returns the therapist and their cases for an approved relationship', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientTherapistContext();
        $case = Injury::factory()->forPatient($patient)->create([
            'title' => 'Left shoulder',
            'status' => 'active',
            'injury_date' => '2026-01-15',
        ]);
        WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $patient->therapist_id,
            'session_date' => '2026-03-02',
        ]);

        $response = $this->actingAs($patientUser)
            ->getJson(patientTherapistUrl((int) $patient->id))
            ->assertOk()
            ->assertJsonPath('data.pageTitle', 'Jane Doe')
            ->assertJsonPath('data.therapist.name', 'Jane Doe')
            ->assertJsonPath('data.therapist.type', 'Physical Therapist')
            ->assertJsonPath('data.fileNo', $patient->file_no)
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.cases.0.title', 'Left shoulder')
            ->assertJsonPath('data.cases.0.status', 'active')
            ->assertJsonPath('data.cases.0.injuryDate', 'Jan 15, 2026')
            ->assertJsonPath('data.cases.0.sessionCount', 1)
            ->assertJsonPath('data.cases.0.latestSessionDate', 'Mar 2, 2026')
            ->assertJsonStructure(['data' => [
                'pageTitle',
                'therapist' => ['name', 'type', 'phone', 'phoneDisplay', 'email'],
                'fileNo',
                'isActive',
                'cases' => [['encryptedId', 'title', 'status', 'injuryDate', 'endDate', 'sessionCount', 'latestSessionDate']],
            ]]);

        expect(EncryptedId::decode($response->json('data.cases.0.encryptedId')))->toBe((int) $case->id)
            ->and($response->json('data.cases.0'))->not->toHaveKey('id');
    });

    it('keeps an on hold case on hold and the relationship active', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientTherapistContext();
        Injury::factory()->forPatient($patient)->create(['status' => 'on_hold']);

        $this->actingAs($patientUser)
            ->getJson(patientTherapistUrl((int) $patient->id))
            ->assertOk()
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.cases.0.status', 'on_hold');
    });

    it('refuses a relationship that is not approved and a case that belongs to someone else', function (): void {
        ['patientUser' => $patientUser, 'patient' => $pending] = patientTherapistContext([
            'reports_access_status' => PatientReportsAccessStatus::Pending,
        ]);
        ['patient' => $other] = patientTherapistContext();

        $this->actingAs($patientUser)->getJson(patientTherapistUrl((int) $pending->id))->assertForbidden();
        $this->actingAs($patientUser)->getJson(patientTherapistUrl((int) $other->id))->assertForbidden();
        $this->actingAs($patientUser)->getJson('/api/patient/relationships/not-an-id')->assertNotFound();
    });
});
