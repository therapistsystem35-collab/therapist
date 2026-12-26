<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Actions;

use App\Domains\Notifications\Repositories\NotificationRepository;
use Illuminate\Support\Carbon;

/**
 * Retention of the in-app notification inbox:
 * - "export ready" notifications go a week after their download link expired (the button is dead by then);
 * - read notifications go after 6 months;
 * - every notification, read or not, goes after 12 months.
 */
final class PruneOldNotificationsAction
{
    public const int READ_KEEP_MONTHS = 6;

    public const int ALL_KEEP_MONTHS = 12;

    public const int EXPIRED_EXPORT_GRACE_DAYS = 7;

    public function __construct(
        private readonly NotificationRepository $notifications,
    ) {}

    /** @return array{expired_exports: int, read: int, old: int} */
    public function execute(?Carbon $now = null): array
    {
        $now = ($now ?? Carbon::now())->copy();

        return [
            'expired_exports' => $this->notifications->deleteExportReadyExpiredBefore($now->copy()->subDays(self::EXPIRED_EXPORT_GRACE_DAYS)),
            'read' => $this->notifications->deleteReadCreatedBefore($now->copy()->subMonthsNoOverflow(self::READ_KEEP_MONTHS)),
            'old' => $this->notifications->deleteCreatedBefore($now->copy()->subMonthsNoOverflow(self::ALL_KEEP_MONTHS)),
        ];
    }
}
