<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Services;

use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Addons\Repositories\AddonPaymentRepository;
use App\Domains\Subscriptions\Addons\Repositories\TherapistAddonRepository;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AddonExpiryProcessingService
{
    private const string RENEWAL_PENDING_NOTE = 'Renewal period — awaiting manual payment confirmation';

    private const string RENEWAL_PAID_NOTE = 'Renewal period — marked paid';

    public function __construct(
        private readonly TherapistAddonRepository $therapistAddonRepository,
        private readonly AddonPaymentRepository $paymentRepository,
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * @return array{notified: int, expired: int, renewed: int}
     */
    public function process(Carbon $today): array
    {
        $adminUserId = (int) (User::query()->where('role', UserRole::Admin->value)->value('id') ?? 0);

        $counts = ['notified' => 0, 'expired' => 0, 'renewed' => 0];

        foreach ($this->therapistAddonRepository->iterateActiveExpiringOnDate($today->copy()->addDay()->toDateString()) as $addon) {
            if ($this->notifyIfNotDuplicate($addon, $adminUserId)) {
                $counts['notified']++;
            }

            if ($addon->auto_renew) {
                $this->ensureRenewalPendingPayment($addon);
            }
        }

        foreach ($this->therapistAddonRepository->iterateActiveDueForProcessing() as $addon) {
            $outcome = $this->renewOrExpire((int) $addon->id);

            if ($outcome !== null) {
                $counts[$outcome]++;
            }
        }

        return $counts;
    }

    /**
     * Decided under the add-on's row lock, and only while it is still Active and due: a second run
     * (an overlapping scheduler, a manual re-run) sees the period already moved on or the row expired
     * and leaves it alone, so a period is never extended twice and no second pending payment is made.
     *
     * @return 'renewed'|'expired'|null
     */
    private function renewOrExpire(int $addonId): ?string
    {
        return DB::transaction(function () use ($addonId): ?string {
            $addon = $this->therapistAddonRepository->lockById($addonId);

            if ($addon === null
                || $addon->status !== AddonStatus::Active
                || $addon->current_period_ends_at->gt(now())) {
                return null;
            }

            if ($this->attemptAutoRenewal($addon)) {
                return 'renewed';
            }

            $this->therapistAddonRepository->update($addon, [
                'status' => AddonStatus::Expired,
            ]);

            return 'expired';
        });
    }

    /**
     * Must run inside renewOrExpire()'s transaction, on the locked row.
     */
    private function attemptAutoRenewal(TherapistAddon $addon): bool
    {
        if (! $addon->auto_renew || $addon->cancelled_at !== null) {
            return false;
        }

        // Each paid renewal pays for one period: take the oldest one newer than the payment that paid for
        // the current period, and record it. Without that, one paid renewal renewed the add-on forever.
        $renewalPayment = $addon->payments()
            ->where('status', PaymentStatus::Paid)
            ->where('notes', self::RENEWAL_PAID_NOTE)
            ->when(
                $addon->last_renewal_payment_id !== null,
                static fn ($query) => $query->where('id', '>', (int) $addon->last_renewal_payment_id),
            )
            ->orderBy('id')
            ->first();

        if ($renewalPayment === null) {
            return false;
        }

        $nextStart = $addon->current_period_ends_at->copy();
        $nextEnd = $nextStart->copy()->addMonth();

        $this->therapistAddonRepository->update($addon, [
            'started_at' => $nextStart,
            'current_period_ends_at' => $nextEnd,
            'expiry_popup_acknowledged_at' => null,
            'last_renewal_payment_id' => (int) $renewalPayment->id,
        ]);

        $this->paymentRepository->create([
            'therapist_addon_id' => (int) $addon->id,
            'amount' => (float) ($addon->catalog?->price ?? 0),
            'currency' => 'USD',
            'payment_provider' => 'manual',
            'transaction_id' => null,
            'status' => PaymentStatus::Pending,
            'paid_at' => null,
            'failed_at' => null,
            'invoice_number' => null,
            'provider_response' => null,
            'notes' => self::RENEWAL_PENDING_NOTE,
        ]);

        return true;
    }

    private function ensureRenewalPendingPayment(TherapistAddon $addon): void
    {
        DB::transaction(function () use ($addon): void {
            // The row lock makes check-then-create safe against a second run creating its own copy.
            $locked = $this->therapistAddonRepository->lockById((int) $addon->id);

            if ($locked === null) {
                return;
            }

            $exists = $locked->payments()
                ->where('status', PaymentStatus::Pending)
                ->where('notes', self::RENEWAL_PENDING_NOTE)
                ->exists();

            if ($exists) {
                return;
            }

            $this->paymentRepository->create([
                'therapist_addon_id' => (int) $locked->id,
                'amount' => (float) ($addon->catalog?->price ?? 0),
                'currency' => 'USD',
                'payment_provider' => 'manual',
                'transaction_id' => null,
                'status' => PaymentStatus::Pending,
                'paid_at' => null,
                'failed_at' => null,
                'invoice_number' => null,
                'provider_response' => null,
                'notes' => self::RENEWAL_PENDING_NOTE,
            ]);
        });
    }

    private function notifyIfNotDuplicate(TherapistAddon $addon, int $adminUserId): bool
    {
        $therapistUserId = (int) $addon->therapist_id;
        $endsAtLabel = $addon->current_period_ends_at->format('M j, Y');
        $addonName = (string) ($addon->catalog?->name ?? 'Add-on');

        $exists = Notification::query()
            ->where('to_user_id', $therapistUserId)
            ->where('type', SystemNotificationType::ADDON_EXPIRY_1D->value)
            ->where('created_at', '>=', today())
            ->exists();

        if ($exists) {
            return false;
        }

        $this->notificationService->create(new CreateNotificationData(
            type: SystemNotificationType::ADDON_EXPIRY_1D,
            toUserId: $therapistUserId,
            fromUserId: $adminUserId > 0 ? $adminUserId : $therapistUserId,
            title: 'Add-on expiring tomorrow',
            message: "Your {$addonName} add-on expires tomorrow ({$endsAtLabel}). Renew to keep access.",
        ));

        return true;
    }
}
