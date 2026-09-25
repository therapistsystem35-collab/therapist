<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Services;

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Interface\Repositories\IAddonPaymentRepository;
use App\Domains\Subscriptions\Addons\Interface\Repositories\ITherapistAddonRepository;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Notifications\DTOs\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

final class AddonExpiryProcessingService
{
    public function __construct(
        private readonly ITherapistAddonRepository $therapistAddonRepository,
        private readonly IAddonPaymentRepository $paymentRepository,
        private readonly INotificationRepository $notificationRepository,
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
            if ($this->attemptAutoRenewal($addon)) {
                $counts['renewed']++;

                continue;
            }

            $this->therapistAddonRepository->update($addon, [
                'status' => AddonStatus::Expired,
            ]);
            $counts['expired']++;
        }

        return $counts;
    }

    private function attemptAutoRenewal(TherapistAddon $addon): bool
    {
        if (! $addon->auto_renew || $addon->cancelled_at !== null) {
            return false;
        }

        $renewalPayment = $addon->payments()
            ->where('status', PaymentStatus::Paid)
            ->where('notes', 'Renewal period — marked paid')
            ->orderByDesc('id')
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
            'notes' => 'Renewal period — awaiting manual payment confirmation',
        ]);

        return true;
    }

    private function ensureRenewalPendingPayment(TherapistAddon $addon): void
    {
        $exists = $addon->payments()
            ->where('status', PaymentStatus::Pending)
            ->where('notes', 'Renewal period — awaiting manual payment confirmation')
            ->exists();

        if ($exists) {
            return;
        }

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
            'notes' => 'Renewal period — awaiting manual payment confirmation',
        ]);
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

        $this->notificationRepository->create(new CreateNotificationData(
            type: SystemNotificationType::ADDON_EXPIRY_1D,
            toUserId: $therapistUserId,
            fromUserId: $adminUserId > 0 ? $adminUserId : $therapistUserId,
            title: 'Add-on expiring tomorrow',
            message: "Your {$addonName} add-on expires tomorrow ({$endsAtLabel}). Renew to keep access.",
        ));

        return true;
    }
}
