<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

/**
 * @param  array<string, mixed>  $patientOverrides
 * @return array{patientUser: User, patient: Patient, therapistUser: User}
 */
function patientHomeContext(array $patientOverrides = []): array
{
    $therapistUser = User::factory()->therapist()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'phone' => '+9617'.random_int(1000000, 9999999),
        'email' => 'jane-home-'.uniqid().'@example.com',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
        'first_name' => 'Alex',
        'last_name' => 'Patient',
        'phone' => '+96170'.random_int(100000, 999999),
    ]);

    $patient = Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved,
    ], $patientOverrides));

    return compact('patientUser', 'patient', 'therapistUser');
}

function patientHomeUrl(int $patientId, string $action): string
{
    return '/api/patient/relationships/'.rawurlencode(EncryptedId::encode($patientId)).'/'.$action;
}

describe('patient home API', function (): void {
    it('returns 401 for guests and 403 for a therapist', function (): void {
        $this->getJson('/api/patient/home')->assertUnauthorized();

        $this->actingAs(User::factory()->therapist()->create())
            ->getJson('/api/patient/home')
            ->assertForbidden();
    });

    it('returns the care team and hides declined relationships from the grid', function (): void {
        ['patientUser' => $patientUser, 'patient' => $approved] = patientHomeContext();
        $otherTherapist = User::factory()->therapist()->create([
            'first_name' => 'Sam',
            'last_name' => 'Hidden',
            'phone' => '+96172222000',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherTherapist->id]);
        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $otherTherapist->id,
            'reports_access_status' => PatientReportsAccessStatus::Declined,
        ]);

        $response = $this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk();

        $response->assertJsonPath('data.stats.therapists', 1)
            ->assertJsonPath('data.relationships.0.therapist.name', 'Jane Doe')
            ->assertJsonPath('data.relationships.0.status', 'approved')
            ->assertJsonPath('data.guardian', null)
            ->assertJsonStructure(['data' => [
                'guardian',
                'notices',
                'canBook',
                'stats' => ['therapists', 'active', 'files'],
                'relationships' => [[
                    'encryptedId',
                    'status',
                    'therapist' => ['name', 'type', 'phone', 'phoneDisplay', 'email'],
                    'isActive',
                    'caseCount',
                    'countdownValue',
                    'countdownUnit',
                    'expired',
                ]],
            ]]);

        expect($response->json('data.relationships.0.personKey'))->toBeString()
            ->toBe($response->json('data.people.0.key'))
            ->and($response->json('data.relationships'))->toHaveCount(1)
            ->and(EncryptedId::decode($response->json('data.relationships.0.encryptedId')))->toBe((int) $approved->id);
    });

    it('approves a pending relationship and refuses another patient', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientHomeContext([
            'reports_access_status' => PatientReportsAccessStatus::Pending,
            'pending_since' => now(),
        ]);
        ['patient' => $other] = patientHomeContext([
            'reports_access_status' => PatientReportsAccessStatus::Pending,
            'pending_since' => now(),
        ]);

        $this->actingAs($patientUser)
            ->postJson(patientHomeUrl((int) $patient->id, 'approve'))
            ->assertOk()
            ->assertJsonPath('data.relationships.0.status', 'approved');

        expect($patient->fresh()->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);

        $this->actingAs($patientUser)
            ->postJson(patientHomeUrl((int) $other->id, 'approve'))
            ->assertForbidden();
    });

    it('declines a pending relationship so it leaves the grid', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientHomeContext([
            'reports_access_status' => PatientReportsAccessStatus::Pending,
            'pending_since' => now(),
        ]);

        $this->actingAs($patientUser)
            ->postJson(patientHomeUrl((int) $patient->id, 'decline'))
            ->assertOk()
            ->assertJsonPath('data.updated', true);

        expect($patient->fresh()->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);

        $this->actingAs($patientUser)
            ->getJson('/api/patient/home')
            ->assertOk()
            ->assertJsonPath('data.stats.therapists', 0)
            ->assertJsonCount(0, 'data.relationships');
    });

    it('marks a stale pending relationship as expired', function (): void {
        ['patientUser' => $patientUser] = patientHomeContext([
            'reports_access_status' => PatientReportsAccessStatus::Pending,
            'pending_since' => now()->subDays(8),
        ]);

        $this->actingAs($patientUser)
            ->getJson('/api/patient/home')
            ->assertOk()
            ->assertJsonPath('data.relationships.0.expired', true)
            ->assertJsonPath('data.relationships.0.countdownValue', null)
            ->assertJsonPath('data.relationships.0.countdownUnit', null);
    });

    it('sends the time left on a pending relationship as a raw value and unit', function (): void {
        ['patientUser' => $patientUser] = patientHomeContext([
            'reports_access_status' => PatientReportsAccessStatus::Pending,
            'pending_since' => now()->subDays(5)->subHours(2),
        ]);

        $this->actingAs($patientUser)
            ->getJson('/api/patient/home')
            ->assertOk()
            ->assertJsonPath('data.relationships.0.expired', false)
            ->assertJsonPath('data.relationships.0.countdownValue', 46)
            ->assertJsonPath('data.relationships.0.countdownUnit', 'hour');
    });

    it('dismisses a care-team notice for the owning patient and refuses another patient', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient, 'therapistUser' => $therapistUser] = patientHomeContext();
        ['patient' => $other] = patientHomeContext();

        Notification::query()->create([
            'from_user_id' => $therapistUser->id,
            'to_user_id' => $patientUser->id,
            'title' => 'New therapist on your care team',
            'message' => 'Dr. Jane Doe has been added to your care team.',
            'type' => 'therapist_linked',
            'status' => 'unread',
        ]);

        $this->actingAs($patientUser)
            ->getJson('/api/patient/home')
            ->assertOk()
            ->assertJsonCount(1, 'data.notices')
            ->assertJsonPath('data.notices.0.title', 'New therapist on your care team');

        $this->actingAs($patientUser)
            ->postJson(patientHomeUrl((int) $patient->id, 'dismiss-notice'))
            ->assertOk()
            ->assertJsonPath('data.updated', true);

        expect($patient->fresh()->care_team_notice_dismissed_at)->not->toBeNull();

        $this->actingAs($patientUser)
            ->getJson('/api/patient/home')
            ->assertOk()
            ->assertJsonCount(0, 'data.notices');

        $this->actingAs($patientUser)
            ->postJson(patientHomeUrl((int) $other->id, 'dismiss-notice'))
            ->assertOk();

        expect($other->fresh()->care_team_notice_dismissed_at)->toBeNull();
    });
});

it('no longer carries the booking code on the care team cards: it lives on the profile page (HUS-90)', function (): void {
    ['patientUser' => $patientUser, 'patient' => $patient] = patientHomeContext();
    $code = bookingCodeFor($patient);

    $response = $this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk();

    expect($response->json('data.relationships.0'))->not->toHaveKey('bookingCode')
        ->and((string) $response->getContent())->not->toContain($code)
        ->and((string) $response->getContent())->not->toContain('booking_code');
});

it('carries no booking code and no dependent code on any care team card, guardian or not (HUS-90)', function (): void {
    ['patientUser' => $guardianUser, 'patient' => $own, 'therapistUser' => $therapist] = patientHomeContext();
    $childUser = User::factory()->patient()->create(['first_name' => 'Lina', 'last_name' => 'Patient', 'phone' => null]);
    $child = Patient::factory()->create([
        'user_id' => $childUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved,
    ]);
    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardianUser->id,
        'patient_id' => $child->id,
        'relationship' => 'mother',
    ]);

    $rows = collect($this->actingAs($guardianUser)->getJson('/api/patient/home')->assertOk()->json('data.relationships'))
        ->keyBy(fn (array $row): int => EncryptedId::decode($row['encryptedId']));

    expect($rows[(int) $own->id])->not->toHaveKey('bookingCode')
        ->and($rows[(int) $own->id])->not->toHaveKey('bookingFor')
        ->and($rows[(int) $child->id])->not->toHaveKey('bookingCode')
        ->and($rows[(int) $child->id])->not->toHaveKey('bookingFor');

    // The therapist never reaches the portal home.
    $this->actingAs($therapist)->getJson('/api/patient/home')->assertForbidden();
});
