<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function referralTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

function referralCaseUrl(int $patientId, int $caseId): string
{
    return '/api/physio/patients/'.rawurlencode(EncryptedId::encode($patientId))
        .'/cases/'.rawurlencode(EncryptedId::encode($caseId));
}

function referralPayload(array $overrides = []): array
{
    return array_merge([
        'caseReferralEdit_reffered_by' => 'dr. case referrer',
        'caseReferralEdit_referred_date' => now()->subDays(3)->toDateString(),
        'caseReferralEdit_note' => 'Case chief complaint',
        'caseReferralEdit_pmh' => 'Case PMH',
        'caseReferralEdit_family_history' => 'Case family history',
        'caseReferralEdit_general_health_status' => 'Case GHS',
        'caseReferralEdit_referral_medication' => 'Case medication',
        'caseReferralEdit_diagnosis' => 'Case referral diagnosis',
    ], $overrides);
}

it('reads and writes the referral on the case and leaves the patient untouched', function (): void {
    $owner = referralTherapist();
    $patient = makePatient((int) $owner->id);
    $patient->forceFill([
        'reffered_by' => 'Legacy Referrer',
        'note' => 'Legacy chief complaint',
        'pmh' => 'Legacy PMH',
        'family_history' => 'Legacy family',
        'referral_medication' => 'Legacy medication',
        'diagnosis' => 'Legacy diagnosis',
    ])->save();
    $case = Injury::factory()->forPatient($patient)->create(['injury_date' => now()->subMonth()->toDateString()]);
    $url = referralCaseUrl((int) $patient->id, (int) $case->id);
    $this->actingAs($owner);

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.referral_form.reffered_by', null)
        ->assertJsonPath('data.referral_form.diagnosis', null);

    $this->putJson($url.'/referral', referralPayload())
        ->assertOk()
        ->assertJsonPath('data.updated', true);

    $fresh = $case->fresh();
    expect($fresh->referred_by_dr)->toBe('Dr. Case Referrer')
        ->and($fresh->date_of_referral?->format('Y-m-d'))->toBe(now()->subDays(3)->toDateString())
        ->and($fresh->chief_complaint)->toBe('Case chief complaint')
        ->and($fresh->past_medical_history)->toBe('Case PMH')
        ->and($fresh->family_history)->toBe('Case family history')
        ->and($fresh->general_health_status)->toBe('Case GHS')
        ->and($fresh->referral_medication)->toBe('Case medication')
        ->and($fresh->referral_diagnosis)->toBe('Case referral diagnosis');

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.referral_form.reffered_by', 'Dr. Case Referrer')
        ->assertJsonPath('data.referral_form.note', 'Case chief complaint')
        ->assertJsonPath('data.referral_form.family_history', 'Case family history')
        ->assertJsonPath('data.referral_form.referral_medication', 'Case medication')
        ->assertJsonPath('data.referral_form.diagnosis', 'Case referral diagnosis')
        ->assertJsonCount(8, 'data.referral');

    $patient->refresh();
    expect($patient->reffered_by)->toBe('Legacy Referrer')
        ->and($patient->note)->toBe('Legacy chief complaint')
        ->and($patient->pmh)->toBe('Legacy PMH')
        ->and($patient->family_history)->toBe('Legacy family')
        ->and($patient->referral_medication)->toBe('Legacy medication')
        ->and($patient->diagnosis)->toBe('Legacy diagnosis');

    assertRawColumnEncrypted('injuries', (int) $case->id, 'referral_diagnosis', 'Case referral diagnosis');
    assertRawColumnEncrypted('injuries', (int) $case->id, 'family_history', 'Case family history');
    assertRawColumnEncrypted('injuries', (int) $case->id, 'referral_medication', 'Case medication');
});

it('keeps the activities when saving the referral and the referral when saving activities', function (): void {
    $owner = referralTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'activities_personal' => 'Walks daily',
        'referral_diagnosis' => 'Old referral diagnosis',
    ]);
    $url = referralCaseUrl((int) $patient->id, (int) $case->id);
    $this->actingAs($owner);

    $this->putJson($url.'/referral', referralPayload())->assertOk();
    expect($case->fresh()->activities_personal)->toBe('Walks daily');

    $this->putJson($url.'/activities', ['caseActivitiesEdit_activities_work' => 'Desk job'])->assertOk();
    $fresh = $case->fresh();
    expect($fresh->referral_diagnosis)->toBe('Case referral diagnosis')
        ->and($fresh->family_history)->toBe('Case family history')
        ->and($fresh->referral_medication)->toBe('Case medication')
        ->and($fresh->activities_work)->toBe('Desk job');
});

it('validates the referral like Filament', function (): void {
    $owner = referralTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $url = referralCaseUrl((int) $patient->id, (int) $case->id);
    $this->actingAs($owner);

    $this->putJson($url.'/referral', [
        'caseReferralEdit_reffered_by' => str_repeat('a', 256),
        'caseReferralEdit_referred_date' => now()->addDay()->toDateString(),
        'caseReferralEdit_note' => str_repeat('a', 5001),
        'caseReferralEdit_pmh' => str_repeat('a', 5001),
        'caseReferralEdit_family_history' => str_repeat('a', 5001),
        'caseReferralEdit_general_health_status' => str_repeat('a', 5001),
        'caseReferralEdit_referral_medication' => str_repeat('a', 5001),
        'caseReferralEdit_diagnosis' => str_repeat('a', 5001),
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'caseReferralEdit_reffered_by', 'caseReferralEdit_referred_date', 'caseReferralEdit_note',
        'caseReferralEdit_pmh', 'caseReferralEdit_family_history', 'caseReferralEdit_general_health_status',
        'caseReferralEdit_referral_medication', 'caseReferralEdit_diagnosis',
    ]);

    $this->putJson($url.'/referral', [])->assertOk();
});

it('refuses the referral write on a closed case and to another therapist', function (): void {
    $owner = referralTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create(['injury_date' => now()->subMonth()->toDateString()]);
    $url = referralCaseUrl((int) $patient->id, (int) $case->id);

    $this->putJson($url.'/referral', referralPayload())->assertUnauthorized();
    $this->actingAs(referralTherapist())->putJson($url.'/referral', referralPayload())->assertForbidden();
    expect($case->fresh()->referral_diagnosis)->toBeNull();

    $this->actingAs($owner)->postJson($url.'/close', ['closeCaseForm_end_date' => now()->toDateString()])->assertOk();
    $this->putJson($url.'/referral', referralPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['case']);
    expect($case->fresh()->referral_diagnosis)->toBeNull();
});

it('exposes pain progression and the case ordinal of each session', function (): void {
    $owner = referralTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create(['injury_date' => now()->subMonth()->toDateString()]);
    $late = WorkoutSession::factory()->create([
        'injury_id' => $case->id, 'therapist_id' => $owner->id,
        'session_date' => now()->subDays(2)->toDateString(), 'pain_level_before' => 5, 'pain_level_after' => 3,
    ]);
    $early = WorkoutSession::factory()->create([
        'injury_id' => $case->id, 'therapist_id' => $owner->id,
        'session_date' => now()->subDays(9)->toDateString(), 'pain_level_before' => 8, 'pain_level_after' => 6,
    ]);
    $url = referralCaseUrl((int) $patient->id, (int) $case->id);
    $this->actingAs($owner);

    $response = $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.pain_progression.hasChart', true)
        ->assertJsonPath('data.pain_progression.totalSessions', 2)
        ->assertJsonPath('data.pain_progression.sessionsWithPainData', 2)
        ->assertJsonPath('data.pain_progression.points.0.ordinal', 1)
        ->assertJsonPath('data.pain_progression.points.0.before', 8)
        ->assertJsonPath('data.pain_progression.points.1.after', 3)
        ->assertJsonStructure(['data' => ['pain_progression' => ['points' => [['label', 'ordinal', 'before', 'after', 'progression']]]]]);

    $byId = collect($response->json('data.sessions'))->keyBy(static fn (array $row): int => EncryptedId::decode($row['id']));
    expect($byId[(int) $early->id]['case_ordinal'])->toBe(1)
        ->and($byId[(int) $late->id]['case_ordinal'])->toBe(2);

    $this->getJson($url.'/sessions/'.rawurlencode(EncryptedId::encode((int) $early->id)))
        ->assertOk()->assertJsonPath('data.case_ordinal', 1);
    $this->getJson($url.'/sessions/'.rawurlencode(EncryptedId::encode((int) $late->id)))
        ->assertOk()->assertJsonPath('data.case_ordinal', 2);
});
