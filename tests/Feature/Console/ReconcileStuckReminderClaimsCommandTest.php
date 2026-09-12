<?php

declare(strict_types=1);

use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\ReconcileStuckReminderClaimsService;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\System_Loggings\Models\AuditLog;

require_once __DIR__.'/../Domains/Appointments/Support/AppointmentReminderTestHelpers.php';

function stuckReminderFailureAudit(AppointmentSchedule $appointment, string $claimToken): AuditLog
{
    return AuditLog::query()->create([
        'action' => ReconcileStuckReminderClaimsService::ACTION_MARK_FAILED_AFTER_DELIVERY,
        'entity_type' => $appointment->getMorphClass(),
        'entity_id' => $appointment->id,
        'new_values' => [
            'claim_token' => $claimToken,
        ],
    ]);
}

it('marks a stuck reminder sent when retry succeeds and audits sweep resolution', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $claimToken = 'stuck-claim-retry-success';

    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $claimToken,
        'reminder_sent_at' => null,
    ]);

    stuckReminderFailureAudit($appointment, $claimToken);

    $this->artisan('theralink:reconcile-stuck-reminder-claims')->assertExitCode(0);

    $appointment->refresh();

    expect($appointment->reminder_sent_at)->not->toBeNull()
        ->and($appointment->reminder_job_id)->toBeNull();

    expect(AuditLog::query()
        ->where('action', ReconcileStuckReminderClaimsService::ACTION_RESOLVED_BY_SWEEP)
        ->where('entity_id', $appointment->id)
        ->whereJsonContains('new_values->claim_token', $claimToken)
        ->exists())->toBeTrue();
});

it('force-clears the claim when retry fails without resending WhatsApp', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $claimToken = 'stuck-claim-retry-fails';
    $appointmentId = 0;

    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $claimToken,
        'reminder_sent_at' => null,
    ]);
    $appointmentId = (int) $appointment->id;

    stuckReminderFailureAudit($appointment, $claimToken);

    $channel = reminderBindRecordingChannel();
    $attemptsBefore = $channel->attempts;

    $realRepository = new AppointmentReminderRepository;
    $repository = Mockery::mock(IAppointmentReminderRepository::class);
    $repository->shouldReceive('markSentIfCurrent')
        ->once()
        ->with($appointmentId, $claimToken)
        ->andReturn(false);
    $repository->shouldReceive('clearJobIdIfMatches')
        ->once()
        ->with($appointmentId, $claimToken)
        ->andReturnUsing(static function (int $id, string $token) use ($realRepository): void {
            $realRepository->clearJobIdIfMatches($id, $token);
        });
    $this->app->instance(IAppointmentReminderRepository::class, $repository);

    $this->artisan('theralink:reconcile-stuck-reminder-claims')->assertExitCode(0);

    $appointment->refresh();

    expect($appointment->reminder_sent_at)->toBeNull()
        ->and($appointment->reminder_job_id)->toBeNull()
        ->and($channel->attempts)->toBe($attemptsBefore);

    expect(AuditLog::query()
        ->where('action', ReconcileStuckReminderClaimsService::ACTION_FORCE_CLEARED_BY_SWEEP)
        ->where('entity_id', $appointmentId)
        ->whereJsonContains('new_values->claim_token', $claimToken)
        ->exists())->toBeTrue();
});

it('does not touch appointments that are not in a stuck claimed state', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);

    $healthy = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => null,
        'reminder_sent_at' => null,
    ]);

    $sent = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => null,
        'reminder_sent_at' => now(),
    ]);

    $this->artisan('theralink:reconcile-stuck-reminder-claims')->assertExitCode(0);

    expect($healthy->fresh()->reminder_job_id)->toBeNull()
        ->and($sent->fresh()->reminder_sent_at)->not->toBeNull();

    expect(AuditLog::query()
        ->whereIn('action', [
            ReconcileStuckReminderClaimsService::ACTION_RESOLVED_BY_SWEEP,
            ReconcileStuckReminderClaimsService::ACTION_FORCE_CLEARED_BY_SWEEP,
        ])
        ->count())->toBe(0);
});

it('resolves a row stuck by a real send after mark failure without a seeded audit', function (): void {
    reminderBootstrapTestClock();

    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);

    reminderBindRecordingChannel();

    $this->app->instance(
        IAppointmentReminderRepository::class,
        reminderRepositoryWithMarkSentResults([false, false, false]),
    );

    try {
        app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);
    } catch (MessageDeliveryException) {
        // expected
    }

    $claimToken = (string) $appointment->fresh()->reminder_job_id;

    expect(AuditLog::query()
        ->where('action', ReconcileStuckReminderClaimsService::ACTION_MARK_FAILED_AFTER_DELIVERY)
        ->where('entity_id', $appointment->id)
        ->whereJsonContains('new_values->claim_token', $claimToken)
        ->exists())->toBeTrue();

    $this->app->forgetInstance(IAppointmentReminderRepository::class);

    $this->artisan('theralink:reconcile-stuck-reminder-claims')->assertExitCode(0);

    $appointment->refresh();

    expect($appointment->reminder_sent_at)->not->toBeNull()
        ->and($appointment->reminder_job_id)->toBeNull();

    expect(AuditLog::query()
        ->where('action', ReconcileStuckReminderClaimsService::ACTION_RESOLVED_BY_SWEEP)
        ->where('entity_id', $appointment->id)
        ->whereJsonContains('new_values->claim_token', $claimToken)
        ->exists())->toBeTrue();
});

it('is safe to run repeatedly when nothing new is stuck', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $claimToken = 'stuck-claim-idempotent';

    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $claimToken,
        'reminder_sent_at' => null,
    ]);

    stuckReminderFailureAudit($appointment, $claimToken);

    $this->artisan('theralink:reconcile-stuck-reminder-claims')->assertExitCode(0);
    $this->artisan('theralink:reconcile-stuck-reminder-claims')->assertExitCode(0);

    $appointment->refresh();

    expect($appointment->reminder_sent_at)->not->toBeNull()
        ->and(AuditLog::query()
            ->where('action', ReconcileStuckReminderClaimsService::ACTION_RESOLVED_BY_SWEEP)
            ->where('entity_id', $appointment->id)
            ->count())->toBe(1);
});
