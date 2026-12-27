<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Actions;

use App\Core\Support\PaymentMutationDedupGuard;
use App\Domains\Subscriptions\Addons\DTO\PurchaseTherapistAddonData;
use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Addons\Repositories\AddonCatalogRepository;
use App\Domains\Subscriptions\Addons\Repositories\AddonPaymentRepository;
use App\Domains\Subscriptions\Addons\Repositories\TherapistAddonRepository;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use DomainException;
use Illuminate\Support\Facades\DB;

final class PurchaseTherapistAddonAction
{
    public function __construct(
        private readonly AddonCatalogRepository $catalogRepository,
        private readonly TherapistAddonRepository $therapistAddonRepository,
        private readonly AddonPaymentRepository $paymentRepository,
        private readonly PaymentMutationDedupGuard $paymentMutationDedupGuard,
    ) {}

    public function execute(PurchaseTherapistAddonData $data): TherapistAddon
    {
        $catalog = $this->catalogRepository->findActiveByKey($data->addonKey);

        if ($catalog === null) {
            throw new DomainException('This add-on is not available.');
        }

        $existing = $this->therapistAddonRepository->findActiveForTherapistAndKey(
            $data->therapistUserId,
            $data->addonKey,
        );

        if ($existing !== null) {
            throw new DomainException('You already have an active subscription for this add-on.');
        }

        $this->paymentMutationDedupGuard->guard(
            mutationType: 'addon-purchase',
            actorId: $data->therapistUserId,
            targetKey: $data->addonKey,
            amount: (float) $catalog->price,
        );

        $startedAt = now();
        $periodEndsAt = $startedAt->copy()->addMonth();

        return DB::transaction(function () use ($data, $catalog, $startedAt, $periodEndsAt): TherapistAddon {
            // Serialise purchases per therapist and check again under the lock: the check above runs
            // before it, and the dedup guard only covers a 15 second window.
            $this->therapistAddonRepository->lockPurchasesForTherapist($data->therapistUserId);

            if ($this->therapistAddonRepository->findActiveForTherapistAndKey($data->therapistUserId, $data->addonKey) !== null) {
                throw new DomainException('You already have an active subscription for this add-on.');
            }

            $addon = $this->therapistAddonRepository->create([
                'therapist_id' => $data->therapistUserId,
                'addon_catalog_id' => (int) $catalog->id,
                'status' => AddonStatus::Active,
                'auto_renew' => true,
                'started_at' => $startedAt,
                'current_period_ends_at' => $periodEndsAt,
                'cancelled_at' => null,
                'activated_by' => $data->activatedByUserId,
                'expiry_popup_acknowledged_at' => null,
            ]);

            $this->paymentRepository->create([
                'therapist_addon_id' => (int) $addon->id,
                'amount' => (float) $catalog->price,
                'currency' => 'USD',
                'payment_provider' => 'manual',
                'transaction_id' => null,
                'status' => $data->markInitialPaymentPaid ? PaymentStatus::Paid : PaymentStatus::Pending,
                'paid_at' => $data->markInitialPaymentPaid ? now() : null,
                'failed_at' => null,
                'invoice_number' => null,
                'provider_response' => null,
                'notes' => $data->markInitialPaymentPaid
                    ? 'Marked paid on activation'
                    : 'Awaiting manual payment confirmation',
            ]);

            return $addon->refresh();
        });
    }
}
