<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Audit\Support\ActivityLabels;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadAudit;

it('stores the value of an AuditAction case', function (): void {
    $log = app(AuditLogService::class)->log(AuditAction::BookingRequestDetailsEdited);

    expect($log->fresh()->action)->toBe('booking_request.details_edited');
});

// The frozen Leads page writes its actions as strings. They must still be AuditAction values.
it('knows every action the Leads page writes', function (string $action): void {
    expect(AuditAction::tryFrom($action))->not->toBeNull();
})->with([
    TherapistLeadAudit::IMPORTED,
    TherapistLeadAudit::BULK_UPDATED,
    TherapistLeadAudit::BULK_DELETED,
    TherapistLeadAudit::EXPORTED,
    TherapistLeadAudit::DELETED,
]);

it('labels an action from its case, and an unknown one from its value', function (): void {
    $labels = app(ActivityLabels::class);

    expect($labels->actionLabel('booking_strike.added'))->toBe('No-show Recorded')
        ->and($labels->actionLabel('reminder.sent'))->toBe('Reminder Sent')
        ->and($labels->actionLabel('custom.deep_audit_event'))->toBe('Custom Deep Audit Event');
});
