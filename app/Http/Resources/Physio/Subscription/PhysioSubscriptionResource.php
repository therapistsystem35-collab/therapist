<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Subscription;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The physio subscription page: the account and its current plan, usage and trends, the patient
 * capacity line, the plans on offer, the contact link and a Whish checkout flash.
 */
final class PhysioSubscriptionResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $account  TherapistSubscriptionAccountService context
     * @param  array<string, mixed>  $usage
     * @param  array<string, mixed>  $trends
     * @param  list<int>  $periods
     * @param  list<array<string, mixed>>  $plans  TherapistPlanChoicesPresenter plans
     * @param  array{type: string, message: string}|null  $whishFlash
     */
    public function __construct(
        private readonly bool $purchaseEnabled,
        private readonly bool $subscribeLocked,
        private readonly string $subscribeLockedMessage,
        private readonly array $account,
        private readonly array $usage,
        private readonly array $trends,
        private readonly int $extraPatients,
        private readonly array $periods,
        private readonly array $plans,
        private readonly int $maximumYearlySaving,
        private readonly string $contactUrl,
        private readonly ?array $whishFlash,
        private readonly string $checkoutMode,
    ) {
        parent::__construct($account);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'plans_purchase_enabled' => $this->purchaseEnabled,
            'subscribe_locked' => $this->subscribeLocked,
            'subscribe_locked_message' => $this->subscribeLockedMessage,
            'account' => $this->account(),
            'usage' => $this->usage,
            'trends' => $this->trends,
            'patient_capacity' => $this->patientCapacity(),
            'periods' => $this->periods,
            'plans' => $this->plans,
            'maximum_yearly_saving' => $this->maximumYearlySaving,
            'contact_url' => $this->contactUrl,
            'whish_flash' => $this->whishFlash,
            'checkout_mode' => $this->checkoutMode,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function account(): array
    {
        $account = $this->account;
        $planId = $account['current_plan_id'] ?? null;
        $account['current_plan_id'] = is_numeric($planId) ? EncryptedId::encode((int) $planId) : null;

        return $account;
    }

    /**
     * @return array{base: int|null, extra: int, effective: int|null, label: string}
     */
    private function patientCapacity(): array
    {
        $base = isset($this->account['current_plan']['max_patients']) ? (int) $this->account['current_plan']['max_patients'] : null;
        $effective = $this->usage['patients']['max'] ?? null;
        $effective = is_numeric($effective) ? (int) $effective : null;

        return [
            'base' => $base,
            'extra' => $this->extraPatients,
            'effective' => $effective,
            'label' => TherapistUsageFormatter::formatPatientLimitBreakdown(
                $base,
                TherapistUsageFormatter::isUnlimited($base),
                $this->extraPatients,
                $effective,
            ),
        ];
    }
}
