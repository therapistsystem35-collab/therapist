<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Events\System\WhatsAppAdminAlert;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Raises WhatsApp admin alerts in the in-app inbox. An alert with a once-key is raised at most once
 * per window. Best effort: an alert that cannot be raised is reported and never fails a send.
 */
final class WhatsAppAdminAlertService
{
    private const int DEFAULT_ONCE_SECONDS = 86_400;

    public function __construct(private readonly NotificationService $notificationService) {}

    /**
     * @param  array<string, string|int>  $details
     */
    public function raise(
        SystemNotificationType $type,
        array $details = [],
        ?string $onceKey = null,
        int $onceSeconds = self::DEFAULT_ONCE_SECONDS,
    ): void {
        try {
            if ($onceKey !== null && ! Cache::add('whatsapp:alert:'.$onceKey, true, $onceSeconds)) {
                return;
            }

            $adminId = User::query()->where('role', UserRole::Admin->value)->value('id');

            if ($adminId === null) {
                return;
            }

            $this->notificationService->notify(new WhatsAppAdminAlert(
                type: $type,
                adminUserId: (int) $adminId,
                fromUserId: (int) $adminId,
                details: $details,
            ));
        } catch (\Throwable $e) {
            try {
                SystemErrorReporter::report('whatsapp.admin_alert_failed', 'warning', [
                    'type' => $type->value,
                    'exception_class' => $e::class,
                    'message' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
                ], $e);
            } catch (\Throwable) {
                // Logging must never throw.
            }
        }
    }
}
