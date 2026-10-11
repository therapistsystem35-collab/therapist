<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysData;
use App\Domains\Subscriptions\DTO\GrantReferralGiftData;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Repositories\TherapistRepository;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Admin therapist plan / manual-days / referral-gift assignment.
 *
 * Host must expose `$therapistId`, `$therapistUserId`, `$assignPlanWithOptionalExtraDaysAction`,
 * `$subscriptionAssignmentService`, `$grantReferralGiftAction`, `$discountRepository`, `$planRepository`,
 * and `loadTherapist()`.
 */
trait ManagesAdminTherapistSubscription
{
    public int $subscriptionTableVersion = 0;

    /** @var array<string, mixed> */
    public array $planSubscriptionData = [
        'plan_id' => '',
        'duration_months' => '',
        'custom_discount_percent' => null,
        'include_discount' => '0',
        'discount_id' => '',
        'extra_days' => null,
        'extra_days_notes' => null,
    ];

    /** @var array<string, mixed> */
    public array $manualDaysData = [
        'days' => '',
        'notes' => '',
    ];

    /** @var array<string, mixed> */
    public array $referralGiftData = [
        'notes' => '',
    ];

    protected function validateAdminTherapistSubscriptionRealtime(string $propertyName): void
    {
        if (str_starts_with($propertyName, 'manualDaysData.')) {
            $this->validateOnly($propertyName, $this->manualDaysRules(), $this->manualDaysMessages());
        }

        if (str_starts_with($propertyName, 'referralGiftData.')) {
            $this->validateOnly($propertyName, $this->referralGiftRules(), $this->referralGiftMessages());
        }
    }

    public function resetPlanSubscriptionForm(): void
    {
        $this->resetValidation();
        $this->reset('planSubscriptionData');
    }

    public function resetManualDaysForm(): void
    {
        $this->resetValidation();
        $this->reset('manualDaysData');
    }

    public function resetReferralGiftForm(): void
    {
        $this->resetValidation();
        $this->reset('referralGiftData');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitPlanSubscription(array $data): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            return;
        }

        $profile = app(TherapistRepository::class)->findById((int) $this->therapistId);
        $this->authorize('assignPlan', $profile);
        $this->authorize('assignForTherapist', Subscription::class);

        $this->planSubscriptionData = $data;

        if (($this->planSubscriptionData['extra_days'] ?? '') === '') {
            $this->planSubscriptionData['extra_days'] = null;
        }

        if (($this->planSubscriptionData['extra_days_notes'] ?? '') === '') {
            $this->planSubscriptionData['extra_days_notes'] = null;
        }

        if (($this->planSubscriptionData['custom_discount_percent'] ?? '') === '') {
            $this->planSubscriptionData['custom_discount_percent'] = null;
        }

        $validator = Validator::make(
            ['planSubscriptionData' => $this->planSubscriptionData],
            $this->planSubscriptionRules(),
            $this->planSubscriptionMessages(),
        );

        if ($validator->fails()) {
            $this->failPlanSubscription($validator->errors()->first());

            return;
        }

        $result = $this->assignPlanWithOptionalExtraDaysAction->execute(
            new AssignPlanSubscriptionWithOptionalExtraDaysData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                formData: $this->planSubscriptionData,
            ),
        );

        if (! $result->succeeded) {
            $this->failPlanSubscription($result->errorMessage);

            return;
        }

        $this->resetPlanSubscriptionForm();
        $this->subscriptionTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-subscriptions-changed');
        $this->dispatch('therapist-subscription-updated');

        if ($result->extraDaysFailed) {
            Notification::make()
                ->title('Subscription assigned, but extra days failed')
                ->body('The plan was assigned successfully, but the optional extra days could not be added. You can retry via Add days.')
                ->warning()
                ->send();
        } else {
            Notification::make()
                ->title('Subscription assigned successfully')
                ->success()
                ->send();
        }

        $this->dispatch('close-plan-subscription-modal');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitManualDays(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            $this->failManualDaysSubscription('Therapist context is missing. Please reload the page and try again.');

            return;
        }

        $profile = app(TherapistRepository::class)->findById((int) $this->therapistId);
        $this->authorize('assignPlan', $profile);
        $this->authorize('assignForTherapist', Subscription::class);

        // Accept values pushed directly from the form so submission does not depend on
        // wire:model sync timing; fall back to the bound state when nothing is passed.
        if ($data !== []) {
            $this->manualDaysData = array_merge($this->manualDaysData, [
                'days' => $data['days'] ?? ($this->manualDaysData['days'] ?? ''),
                'notes' => $data['notes'] ?? ($this->manualDaysData['notes'] ?? ''),
            ]);
        }

        try {
            $this->validate($this->manualDaysRules(), $this->manualDaysMessages());
        } catch (ValidationException $exception) {
            $this->failManualDaysSubscription(
                collect($exception->errors())->flatten()->first()
                    ?? 'Please correct the errors and try again.',
            );

            return;
        }

        try {
            $this->subscriptionAssignmentService->assignManualDays(new AssignManualDaysSubscriptionData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                days: (int) $this->manualDaysData['days'],
                notes: trim((string) ($this->manualDaysData['notes'] ?? '')) !== ''
                    ? trim((string) $this->manualDaysData['notes'])
                    : null,
                source: AddValidityDaySource::Manual,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            $this->failManualDaysSubscription(
                $throwable instanceof \DomainException
                    ? $throwable->getMessage()
                    : 'Could not add subscription days. Please try again.',
            );

            return;
        }

        $this->resetManualDaysForm();
        $this->subscriptionTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-subscriptions-changed');
        $this->dispatch('therapist-subscription-updated');

        Notification::make()
            ->title('Subscription days added successfully')
            ->success()
            ->send();

        $this->dispatch('close-manual-days-subscription-modal');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitReferralGift(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            $this->failReferralGiftSubmission('Therapist context is missing. Please reload the page and try again.');

            return;
        }

        $profile = app(TherapistRepository::class)->findById((int) $this->therapistId);
        $this->authorize('assignPlan', $profile);
        $this->authorize('assignForTherapist', Subscription::class);

        if ($data !== []) {
            $this->referralGiftData = array_merge($this->referralGiftData, [
                'notes' => $data['notes'] ?? ($this->referralGiftData['notes'] ?? ''),
            ]);
        }

        try {
            $this->validate($this->referralGiftRules(), $this->referralGiftMessages());
        } catch (ValidationException $exception) {
            $this->failReferralGiftSubmission(
                collect($exception->errors())->flatten()->first()
                    ?? 'Please correct the errors and try again.',
            );

            return;
        }

        $adminUserId = auth()->id();

        if ($adminUserId === null) {
            $this->failReferralGiftSubmission('Your admin session expired. Please sign in again.');

            return;
        }

        try {
            $this->grantReferralGiftAction->execute(new GrantReferralGiftData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                adminUserId: (int) $adminUserId,
                notes: trim((string) ($this->referralGiftData['notes'] ?? '')) !== ''
                    ? trim((string) $this->referralGiftData['notes'])
                    : null,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            $this->failReferralGiftSubmission(
                $throwable instanceof \DomainException
                    ? $throwable->getMessage()
                    : 'Could not send the referral gift. Please try again.',
            );

            return;
        }

        $this->resetReferralGiftForm();
        $this->subscriptionTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-subscriptions-changed');
        $this->dispatch('therapist-subscription-updated');

        Notification::make()
            ->title('Referral gift sent successfully')
            ->success()
            ->send();

        $this->dispatch('close-referral-gift-modal');
    }

    /**
     * @return Collection<int, SubscriptionPlanModel>
     */
    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        return $this->planRepository->listAll(isActive: true);
    }

    /**
     * Human-readable list of the durations a discount applies to (e.g. "1, 3 & 6 months").
     *
     * @param  list<int>  $months
     */
    private function formatDiscountDurations(array $months): string
    {
        if ($months === []) {
            return 'No durations';
        }

        $labels = array_map(
            static fn (int $value): string => $value === 1 ? '1 month' : $value.' months',
            $months,
        );

        if (count($labels) === 1) {
            return $labels[0];
        }

        $last = array_pop($labels);

        return implode(', ', $labels).' & '.$last;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getPlansPayloadProperty(): array
    {
        $plans = $this->selectableSubscriptionPlans;
        $planIds = $plans->map(fn ($plan): int => (int) $plan->id)->values()->all();
        $discountsByPlanId = $this->discountRepository->findActiveForPlanIds($planIds);

        $payload = [];

        foreach ($plans as $plan) {
            $discount = $discountsByPlanId[(int) $plan->id] ?? null;
            $discountPayload = null;

            if ($discount !== null) {
                $isPercentage = $discount->discount_type === DiscountType::Percentage;
                $value = (float) $discount->discount_value;
                $valueLabel = $isPercentage
                    ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%'
                    : '$'.(($value === floor($value)) ? number_format($value, 0) : number_format($value, 2));

                $discountDurations = [];

                foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
                    if (SubscriptionPlanPricing::discountAppliesToPeriod($discount, $months)) {
                        $discountDurations[] = $months;
                    }
                }

                $discountPayload = [
                    'id' => (int) $discount->id,
                    'type' => $isPercentage ? 'percentage' : 'fixed',
                    'value' => $value,
                    'label' => $valueLabel.' off',
                    'desc' => $valueLabel.' off'
                        .($discount->expiry_date !== null ? ' · valid until '.$discount->expiry_date->format('Y-m-d') : ''),
                    'durations' => $discountDurations,
                    'durations_label' => $this->formatDiscountDurations($discountDurations),
                ];
            }

            $durations = [];

            foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
                if (SubscriptionPlanPricing::planSupportsPeriod($plan, $months)) {
                    $durations[] = $months;
                }
            }

            $payload[(string) $plan->id] = [
                'id' => (int) $plan->id,
                'name' => (string) $plan->name,
                'price' => (float) $plan->price,
                'durations' => $durations,
                'duration_days' => $plan->duration_days !== null && (int) $plan->duration_days > 0
                    ? (int) $plan->duration_days
                    : null,
                'allows_custom' => SubscriptionPlanPricing::supportsCustomTerms($plan),
                'discount' => $discountPayload,
            ];
        }

        return $payload;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function planSubscriptionRules(): array
    {
        return [
            'planSubscriptionData.plan_id' => [
                'required',
                'integer',
                'exists:subscription_plans,id',
            ],
            'planSubscriptionData.duration_months' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $raw = (string) $value;

                    if (preg_match('/^d:([1-9]\d{0,3})$/', $raw, $matches) === 1) {
                        $days = (int) $matches[1];

                        if ($days < 1 || $days > 1000) {
                            $fail('Invalid duration selected.');
                        }

                        return;
                    }

                    if (preg_match('/^c:(\d{1,2})$/', $raw, $matches) === 1) {
                        if (! SubscriptionPlanPricing::isValidCustomMonths((int) $matches[1])) {
                            $fail('Custom duration must be between 1 and 12 months.');
                        }

                        return;
                    }

                    if (! in_array($raw, ['1', '12'], true)) {
                        $fail('Invalid duration selected.');
                    }
                },
            ],
            'planSubscriptionData.custom_discount_percent' => [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ],
            'planSubscriptionData.include_discount' => [
                'nullable',
                'in:0,1',
            ],
            'planSubscriptionData.discount_id' => [
                'nullable',
                'integer',
                'exists:discount_subscription_plans,id',
            ],
            'planSubscriptionData.extra_days' => [
                'nullable',
                'integer',
                'min:1',
                'max:1000',
            ],
            'planSubscriptionData.extra_days_notes' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function planSubscriptionMessages(): array
    {
        return [
            'planSubscriptionData.plan_id.required' => 'Please select a subscription plan.',
            'planSubscriptionData.plan_id.exists' => 'Selected plan is invalid.',
            'planSubscriptionData.duration_months.required' => 'Please select a subscription duration.',
            'planSubscriptionData.duration_months.in' => 'Invalid duration selected.',
            'planSubscriptionData.custom_discount_percent.numeric' => 'Custom discount must be a number.',
            'planSubscriptionData.custom_discount_percent.min' => 'Custom discount cannot be negative.',
            'planSubscriptionData.custom_discount_percent.max' => 'Custom discount cannot exceed 100 percent.',
            'planSubscriptionData.discount_id.exists' => 'The selected discount is invalid.',
            'planSubscriptionData.extra_days.integer' => 'Extra days must be a whole number.',
            'planSubscriptionData.extra_days.min' => 'Extra days must be at least 1.',
            'planSubscriptionData.extra_days.max' => 'Extra days cannot exceed 1000.',
            'planSubscriptionData.extra_days_notes.max' => 'Notes must not exceed 500 characters.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function manualDaysRules(): array
    {
        return [
            'manualDaysData.days' => [
                'required',
                'integer',
                'min:1',
                'max:1000',
            ],
            'manualDaysData.notes' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function manualDaysMessages(): array
    {
        return [
            'manualDaysData.days.required' => 'Enter the number of days to add.',
            'manualDaysData.days.integer' => 'Days must be a whole number.',
            'manualDaysData.days.min' => 'Add at least 1 day.',
            'manualDaysData.days.max' => 'Days cannot exceed 1000.',
            'manualDaysData.notes.max' => 'Notes must not exceed 500 characters.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function referralGiftRules(): array
    {
        return [
            'referralGiftData.notes' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function referralGiftMessages(): array
    {
        return [
            'referralGiftData.notes.max' => 'Notes must not exceed 500 characters.',
        ];
    }

    private function notifySubscriptionFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not update subscription')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    private function failPlanSubscription(?string $message = null): void
    {
        $this->notifySubscriptionFailed($message);
        $this->dispatch('close-plan-subscription-modal');
    }

    private function failManualDaysSubscription(?string $message = null): void
    {
        $this->notifySubscriptionFailed($message);
        $this->dispatch('close-manual-days-subscription-modal');
    }

    private function failReferralGiftSubmission(?string $message = null): void
    {
        $this->notifySubscriptionFailed($message);
        $this->dispatch('close-referral-gift-modal');
    }
}
