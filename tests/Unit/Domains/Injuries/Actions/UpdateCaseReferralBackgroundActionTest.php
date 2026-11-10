<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Injuries\Actions\UpdateCaseReferralBackgroundAction;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Users\Models\User;

it('updates case-scoped activities without changing dormant injury referral columns or patient referral fields', function (): void {
    $patient = makePatient();
    $patient->forceFill([
        'reffered_by' => 'Legacy Referrer',
        'note' => 'Legacy chief complaint',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Dormant injury referrer',
        'chief_complaint' => 'Dormant injury complaint',
        'activities_personal' => null,
        'activities_work' => null,
        'activities_devices' => null,
    ]);

    $updated = app(UpdateCaseReferralBackgroundAction::class)->execute(
        $case,
        new UpdateCaseReferralBackgroundData(
            referredByDr: $case->referred_by_dr,
            dateOfReferral: $case->date_of_referral?->format('Y-m-d'),
            chiefComplaint: $case->chief_complaint,
            pastMedicalHistory: $case->past_medical_history,
            generalHealthStatus: $case->general_health_status,
            activitiesPersonal: 'Case-specific personal activities',
            activitiesWork: 'Case-specific work activities',
            activitiesLeisure: null,
            activitiesDevices: 'Case-specific devices',
            referralDiagnosis: $case->referral_diagnosis,
            familyHistory: $case->family_history,
            referralMedication: $case->referral_medication,
        ),
        actorUserId: 123,
    );

    expect($updated->activities_personal)->toBe('Case-specific personal activities')
        ->and($updated->referred_by_dr)->toBe('Dormant injury referrer')
        ->and($updated->chief_complaint)->toBe('Dormant injury complaint');

    $patient->refresh();

    expect($patient->reffered_by)->toBe('Legacy Referrer')
        ->and($patient->note)->toBe('Legacy chief complaint');
});

it('updates case-scoped referral and background fields without touching legacy patient columns', function (): void {
    $patient = makePatient();
    $patient->forceFill([
        'reffered_by' => 'Legacy Referrer',
        'referred_date' => '2026-01-10',
        'note' => 'Legacy chief complaint',
        'pmh' => 'Legacy PMH',
        'general_health_status' => 'Legacy GHS',
        'activities_personal' => 'Legacy personal activities',
        'activities_work' => 'Legacy work activities',
        'activities_devices' => 'Legacy devices',
        'diagnosis' => 'Legacy diagnosis',
        'family_history' => 'Legacy family history',
        'referral_medication' => 'Legacy medication',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => null,
        'date_of_referral' => null,
        'chief_complaint' => null,
        'past_medical_history' => null,
        'general_health_status' => null,
        'activities_personal' => null,
        'activities_work' => null,
        'activities_devices' => null,
    ]);

    $updated = app(UpdateCaseReferralBackgroundAction::class)->execute(
        $case,
        new UpdateCaseReferralBackgroundData(
            referredByDr: 'Dr. Case',
            dateOfReferral: '2026-08-15',
            chiefComplaint: 'Case-specific chief complaint',
            pastMedicalHistory: 'Case-specific PMH',
            generalHealthStatus: 'Case-specific GHS',
            activitiesPersonal: 'Case-specific personal activities',
            activitiesWork: 'Case-specific work activities',
            activitiesLeisure: 'Case-specific leisure activities',
            activitiesDevices: 'Case-specific devices',
            referralDiagnosis: 'Case-specific referral diagnosis',
            familyHistory: 'Case-specific family history',
            referralMedication: 'Case-specific referral medication',
        ),
        actorUserId: 123,
    );

    expect($updated->referred_by_dr)->toBe('Dr. Case')
        ->and($updated->referral_diagnosis)->toBe('Case-specific referral diagnosis')
        ->and($updated->family_history)->toBe('Case-specific family history')
        ->and($updated->referral_medication)->toBe('Case-specific referral medication')
        ->and($updated->date_of_referral?->format('Y-m-d'))->toBe('2026-08-15')
        ->and($updated->chief_complaint)->toBe('Case-specific chief complaint')
        ->and($updated->past_medical_history)->toBe('Case-specific PMH')
        ->and($updated->general_health_status)->toBe('Case-specific GHS')
        ->and($updated->activities_personal)->toBe('Case-specific personal activities')
        ->and($updated->activities_work)->toBe('Case-specific work activities')
        ->and($updated->activities_leisure)->toBe('Case-specific leisure activities')
        ->and($updated->activities_devices)->toBe('Case-specific devices');

    $patient->refresh();

    expect($patient->reffered_by)->toBe('Legacy Referrer')
        ->and($patient->referred_date?->format('Y-m-d'))->toBe('2026-01-10')
        ->and($patient->note)->toBe('Legacy chief complaint')
        ->and($patient->pmh)->toBe('Legacy PMH')
        ->and($patient->general_health_status)->toBe('Legacy GHS')
        ->and($patient->activities_personal)->toBe('Legacy personal activities')
        ->and($patient->activities_work)->toBe('Legacy work activities')
        ->and($patient->activities_devices)->toBe('Legacy devices')
        ->and($patient->diagnosis)->toBe('Legacy diagnosis')
        ->and($patient->family_history)->toBe('Legacy family history')
        ->and($patient->referral_medication)->toBe('Legacy medication');

    assertRawColumnEncrypted('injuries', (int) $updated->id, 'chief_complaint', 'Case-specific chief complaint');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'past_medical_history', 'Case-specific PMH');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'general_health_status', 'Case-specific GHS');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'activities_personal', 'Case-specific personal activities');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'activities_work', 'Case-specific work activities');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'activities_leisure', 'Case-specific leisure activities');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'activities_devices', 'Case-specific devices');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'referral_diagnosis', 'Case-specific referral diagnosis');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'family_history', 'Case-specific family history');
    assertRawColumnEncrypted('injuries', (int) $updated->id, 'referral_medication', 'Case-specific referral medication');
});

it('writes an audited referral background update event with redacted field summaries', function (): void {
    $patient = makePatient();
    $case = Injury::factory()->forPatient($patient)->create();
    $actor = User::factory()->create();

    app(UpdateCaseReferralBackgroundAction::class)->execute(
        $case,
        new UpdateCaseReferralBackgroundData(
            referredByDr: 'Dr. Audit',
            dateOfReferral: '2026-08-18',
            chiefComplaint: 'Call me at +96181111222 about this case',
            pastMedicalHistory: null,
            generalHealthStatus: null,
            activitiesPersonal: null,
            activitiesWork: null,
            activitiesLeisure: null,
            activitiesDevices: null,
            referralDiagnosis: 'Referral dx',
            familyHistory: null,
            referralMedication: null,
        ),
        actorUserId: (int) $actor->id,
    );

    $log = AuditLog::query()
        ->where('action', 'injury.referral_background_updated')
        ->where('entity_type', $case->getMorphClass())
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log?->entity_id)->toBe((int) $case->id)
        ->and($log?->user_id)->toBe((int) $actor->id)
        ->and($log?->new_values['changed_fields'] ?? [])->toContain('chief_complaint')
        ->and($log?->new_values['changed_fields'] ?? [])->toContain('referral_diagnosis')
        ->and($log?->new_values['masked_summary']['chief_complaint'] ?? null)->not->toContain('+96181111222');
});
