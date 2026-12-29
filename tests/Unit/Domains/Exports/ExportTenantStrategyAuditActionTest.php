<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditAction;
use App\Domains\Exports\Support\ExportTenantStrategy;

/*
 * The export engines build their audit action from the strategy prefix and a suffix. Each pair below is one
 * an engine can reach (ExpireExportsEngine, ReconcileStuckExportsEngine, ExportDownloadUrlEngine and the
 * strategies the Actions pass them); a pair without an AuditAction case would throw inside a queued job.
 */
it('resolves every export audit action an engine can write', function (ExportTenantStrategy $strategy, string $suffix, AuditAction $expected): void {
    expect($strategy->auditAction($suffix))->toBe($expected);
})->with([
    'admin downloaded' => fn () => [ExportTenantStrategy::admin(), 'downloaded', AuditAction::AdminExportDownloaded],
    'admin expired' => fn () => [ExportTenantStrategy::admin(), 'expired', AuditAction::AdminExportExpired],
    'admin expire failed' => fn () => [ExportTenantStrategy::admin(), 'expire_failed', AuditAction::AdminExportExpireFailed],
    'admin failed' => fn () => [ExportTenantStrategy::admin(), 'failed', AuditAction::AdminExportFailed],
    'physio downloaded' => fn () => [ExportTenantStrategy::physio(), 'downloaded', AuditAction::PhysioExportDownloaded],
    'physio expired' => fn () => [ExportTenantStrategy::physio(), 'expired', AuditAction::PhysioExportExpired],
    'physio expire failed' => fn () => [ExportTenantStrategy::physio(), 'expire_failed', AuditAction::PhysioExportExpireFailed],
    'physio failed' => fn () => [ExportTenantStrategy::physio(), 'failed', AuditAction::PhysioExportFailed],
    'therapist downloaded' => fn () => [ExportTenantStrategy::therapist(), 'downloaded', AuditAction::TherapistExportDownloaded],
    'therapist expired' => fn () => [ExportTenantStrategy::therapist(), 'expired', AuditAction::TherapistExportExpired],
    'therapist expire failed' => fn () => [ExportTenantStrategy::therapist(), 'expire_failed', AuditAction::TherapistExportExpireFailed],
    'therapist failed' => fn () => [ExportTenantStrategy::therapist(), 'failed', AuditAction::TherapistExportFailed],
    'patient downloaded' => fn () => [ExportTenantStrategy::patient(), 'downloaded', AuditAction::PatientExportDownloaded],
]);
