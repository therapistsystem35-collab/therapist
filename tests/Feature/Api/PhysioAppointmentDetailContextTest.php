<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function contextTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id, 'currency' => 'USD']);

    return $user;
}

/**
 * @return array{0: User, 1: AppointmentSchedule, 2: string, 3: Patient}
 */
function contextFixture(string $date = '2026-11-10'): array
{
    $owner = contextTherapist();
    $patient = makePatient((int) $owner->id);
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => $patient->id,
        'guest_patient_name' => null,
        'injury_id' => null,
        'date' => $date,
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    return [$owner, $appointment, '/api/physio/calendar/appointments/'.rawurlencode(EncryptedId::encode((int) $appointment->id)).'/context', $patient];
}

function contextSession(User $therapist, int $patientUserId, string $date, ?string $title = null): WorkoutSession
{
    $injury = Injury::factory()->create(array_filter([
        'user_id' => $patientUserId,
        'therapist_id' => $therapist->id,
        'title' => $title,
    ]));

    return WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->id,
        'session_date' => $date,
    ]);
}

it('rejects a guest and hides another therapist\'s appointment', function (): void {
    [, , $url] = contextFixture();

    $this->getJson($url)->assertUnauthorized();
    $this->actingAs(contextTherapist())->getJson($url)->assertNotFound();
});

it('answers the context shape', function (): void {
    [$owner, , $url] = contextFixture();

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonStructure(['data' => ['last_session', 'day_sessions', 'day_paid', 'day_paid_total_label']])
        ->assertJsonPath('data.last_session', null)
        ->assertJsonPath('data.day_sessions', [])
        ->assertJsonPath('data.day_paid', false)
        ->assertJsonPath('data.day_paid_total_label', null);
});

it('scopes the last session to the acting therapist', function (): void {
    [$owner, , $url, $patient] = contextFixture();
    $other = contextTherapist();

    contextSession($owner, (int) $patient->user_id, '2026-10-01');
    contextSession($other, (int) $patient->user_id, '2026-11-01');

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.last_session.date', '2026-10-01')
        ->assertJsonPath('data.last_session.date_label', 'Oct 01, 2026');
});

it('lists only this therapist\'s sessions of the appointment day, in id order', function (): void {
    [$owner, , $url, $patient] = contextFixture('2026-11-10');
    $other = contextTherapist();

    $first = contextSession($owner, (int) $patient->user_id, '2026-11-10', 'Knee');
    $second = contextSession($owner, (int) $patient->user_id, '2026-11-10', 'Shoulder');
    contextSession($owner, (int) $patient->user_id, '2026-11-09', 'Other day');
    contextSession($other, (int) $patient->user_id, '2026-11-10', 'Other therapist');

    $response = $this->actingAs($owner)->getJson($url)->assertOk();

    $daySessions = array_map(
        fn (array $row): array => ['id' => EncryptedId::decode($row['id']), 'case_title' => $row['case_title']],
        $response->json('data.day_sessions'),
    );

    expect($daySessions)->toBe([
        ['id' => (int) $first->id, 'case_title' => 'Knee'],
        ['id' => (int) $second->id, 'case_title' => 'Shoulder'],
    ]);
});

it('reports whether the day is paid', function (): void {
    $this->seed(TransactionCategorySeeder::class);
    [$owner, , $url, $patient] = contextFixture('2026-11-10');
    contextSession($owner, (int) $patient->user_id, '2026-11-10');

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.day_paid', false)
        ->assertJsonPath('data.day_paid_total_label', null);

    $category = TransactionCategory::query()->whereNull('therapist_id')->where('name', 'Session Fees')->firstOrFail();
    app(TransactionService::class)->createTransaction(
        new CreateTransactionData(
            transactionCategoryId: (int) $category->id,
            type: TransactionType::Income,
            description: 'Session fee',
            amount: 50.0,
            transactionDate: '2026-11-10',
            patientId: (int) $patient->id,
            sessionDate: '2026-11-10',
        ),
        (int) $owner->id,
    );

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.day_paid', true)
        ->assertJsonPath('data.day_paid_total_label', '$50.00');
});

it('returns an empty context for a guest walk-in', function (): void {
    $owner = contextTherapist();
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => null,
        'guest_patient_name' => 'Walk In',
        'injury_id' => null,
        'date' => '2026-11-10',
    ]);
    $url = '/api/physio/calendar/appointments/'.rawurlencode(EncryptedId::encode((int) $appointment->id)).'/context';

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.last_session', null)
        ->assertJsonPath('data.day_sessions', [])
        ->assertJsonPath('data.day_paid', false);
});
