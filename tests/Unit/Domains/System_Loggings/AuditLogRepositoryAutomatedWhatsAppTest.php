<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\System_Loggings\Models\AuditLog;
use Carbon\Carbon;

function createPlatformWhatsAppAudit(string $action, Carbon $createdAt): AuditLog
{
    $log = AuditLog::query()->create([
        'action' => $action,
        'entity_type' => 'App\Domains\Patients\Models\Patient',
        'entity_id' => 1,
    ]);
    $log->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

    return $log->fresh();
}

describe('AuditLogRepository::countAutomatedWhatsAppMessagesSince', function (): void {
    it('counts only in-scope actions within the rolling window', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));
        $since = now()->subDay();

        createPlatformWhatsAppAudit('patient.portal_activation_sent', now()->subHours(2));
        createPlatformWhatsAppAudit('reminder.sent', now()->subHours(6));
        createPlatformWhatsAppAudit('patient.portal_activation_sent', now()->subHours(25));
        createPlatformWhatsAppAudit('patient.portal_activation_resent', now()->subHours(1));
        createPlatformWhatsAppAudit('therapist.activation_message_sent', now()->subHours(1));

        $counts = app(IAuditLogRepository::class)->countAutomatedWhatsAppMessagesSince($since);

        expect($counts)->toBe([
            'activation' => 1,
            'reminders' => 1,
            'total' => 2,
        ]);

        Carbon::setTestNow();
    });

    it('includes rows exactly on the since boundary and excludes rows just before', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));
        $since = now()->subDay();

        createPlatformWhatsAppAudit('patient.portal_activation_sent', $since->copy());
        createPlatformWhatsAppAudit('reminder.sent', $since->copy()->addSecond());
        createPlatformWhatsAppAudit('patient.portal_activation_sent', $since->copy()->subSecond());

        $counts = app(IAuditLogRepository::class)->countAutomatedWhatsAppMessagesSince($since);

        expect($counts['activation'])->toBe(1)
            ->and($counts['reminders'])->toBe(1)
            ->and($counts['total'])->toBe(2);

        Carbon::setTestNow();
    });

    it('returns zeros when no matching audit rows exist', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));

        $counts = app(IAuditLogRepository::class)->countAutomatedWhatsAppMessagesSince(now()->subDay());

        expect($counts)->toBe([
            'activation' => 0,
            'reminders' => 0,
            'total' => 0,
        ]);

        Carbon::setTestNow();
    });
});
