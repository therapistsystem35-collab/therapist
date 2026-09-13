<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Filament\Concerns\MapsTherapistDuplicateUserFields;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Admin Therapists create (+ list-page updateTherapist for Pest) and plans payload.
 *
 * Shared by {@see \App\Filament\Admin\Livewire\AdminTherapistCreateModal}
 * (production) and {@see \App\Filament\Admin\Pages\Therapist\Therapists}
 * (Pest test bridge / dual-host, Phase 13 pattern).
 *
 * Host must expose via boot(): `$createAction`, `$updateAction`,
 * `$therapistRepository`, `$discountRepository`, `$planRepository`.
 */
trait ManagesAdminTherapistCreate
{
    use MapsTherapistDuplicateUserFields;

    public array $createData = [
        'email' => '',
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'phone' => '',
        'date_of_birth' => '',
        'type' => '',
        'license_nb' => '',
        'clinic_address' => '',
        'plan_id' => '',
        'duration_months' => '',
        'custom_discount_percent' => null,
        'include_discount' => '0',
        'discount_id' => '',
        'password' => '',
        'password_confirmation' => '',
    ];

    protected function rules(): array
    {
        return TherapistValidationRules::createRules();
    }

    protected function messages(): array
    {
        return TherapistValidationRules::createMessages();
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->reset('createData');
    }

    /**
     * Set password + confirmation together so generate-password is one morph.
     */
    public function setGeneratedPassword(string $password): void
    {
        $this->createData['password'] = $password;
        $this->createData['password_confirmation'] = $password;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitNewTherapist(array $data): void
    {
        $this->authorize('create', TherapistProfile::class);

        $this->createData = $data;
        $this->createData['email'] = trim((string) ($this->createData['email'] ?? ''));
        $this->createData['date_of_birth'] = trim((string) ($this->createData['date_of_birth'] ?? ''));
        $this->createData['type'] = trim((string) ($this->createData['type'] ?? ''));
        $this->createData['phone'] = app(PhoneE164Normalizer::class)->format(
            (string) ($this->createData['phone'] ?? ''),
        ) ?? '';

        if (($this->createData['custom_discount_percent'] ?? '') === '') {
            $this->createData['custom_discount_percent'] = null;
        }

        $validator = Validator::make(
            ['createData' => $this->createData],
            $this->rules(),
            $this->messages(),
        );

        if ($validator->fails()) {
            $this->setErrorBag($validator->getMessageBag()->getMessages());
            $this->notifyCreateTherapistFailed($validator->errors()->first());

            return;
        }

        $planId = (int) $this->createData['plan_id'];
        $plan = $this->planRepository->find($planId);

        if ($plan === null) {
            $this->notifyCreateTherapistFailed('Selected plan is invalid.');

            return;
        }

        if (! $plan->is_active) {
            $this->notifyCreateTherapistFailed('The selected subscription plan is not active.');

            return;
        }

        $allowedDurations = self::planDurations($plan);
        $rawDuration = (string) ($this->createData['duration_months'] ?? '');
        $usingDays = str_starts_with($rawDuration, 'd:');
        $usingCustom = str_starts_with($rawDuration, 'c:');
        $durationMonths = ($usingDays || $usingCustom) ? 0 : (int) $rawDuration;

        if ($usingDays) {
            $durationDays = (int) substr($rawDuration, 2);

            if ((int) ($plan->duration_days ?? 0) !== $durationDays) {
                $this->notifyCreateTherapistFailed('The selected duration is not available for this plan.');

                return;
            }
        } elseif ($usingCustom) {
            if (! SubscriptionPlanPricing::supportsCustomTerms($plan)) {
                $this->notifyCreateTherapistFailed('Custom terms are not available for this plan.');

                return;
            }

            if (! SubscriptionPlanPricing::isValidCustomMonths((int) substr($rawDuration, 2))) {
                $this->notifyCreateTherapistFailed('Custom duration must be between 1 and 12 months.');

                return;
            }

            $customPercent = round((float) ($this->createData['custom_discount_percent'] ?? 0), 2);

            if (! SubscriptionPlanPricing::isValidCustomPercent($customPercent)) {
                $this->notifyCreateTherapistFailed('Custom discount must be between 0 and 100 percent.');

                return;
            }

            $this->createData['custom_discount_percent'] = $customPercent;
        } elseif (! in_array($durationMonths, $allowedDurations, true)) {
            $this->notifyCreateTherapistFailed('The selected duration is not available for this plan.');

            return;
        }

        // Resolve the discount server-side so a client cannot inject an arbitrary id.
        $this->createData['discount_id'] = '';
        $includeDiscount = in_array((string) ($this->createData['include_discount'] ?? '0'), ['1', 'true'], true);

        if ($usingCustom) {
            // Custom terms carry their own discount — the catalog toggle never applies.
            $this->createData['include_discount'] = '0';
            $includeDiscount = false;
        }

        if ($includeDiscount) {
            if ($usingDays) {
                $this->notifyCreateTherapistFailed('Discounts apply to month billing periods only.');

                return;
            }

            $eligibleDiscount = $this->discountRepository->findActiveForPlan($planId);

            if ($eligibleDiscount === null) {
                $this->notifyCreateTherapistFailed('No active discount is available for this plan.');

                return;
            }

            if (! SubscriptionPlanPricing::discountAppliesToPeriod($eligibleDiscount, $durationMonths)) {
                $this->notifyCreateTherapistFailed('The active discount does not apply to the selected duration.');

                return;
            }

            $this->createData['discount_id'] = (string) $eligibleDiscount->id;
        }

        try {
            $dto = CreateTherapistDTO::fromArray($this->createData);
            $passwordBlank = trim((string) ($this->createData['password'] ?? '')) === '';

            $this->createAction->execute($dto);
        } catch (UniqueConstraintViolationException $exception) {
            $this->notifyCreateTherapistFailed($this->duplicateUserFieldMessage($exception));

            return;
        } catch (InvalidTherapistDataException $exception) {
            $this->notifyCreateTherapistFailed($exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            report($throwable);

            $this->notifyCreateTherapistFailed(
                'An unexpected error occurred while creating the therapist. Please try again.',
            );

            return;
        }

        Notification::make()
            ->title('Therapist created successfully')
            ->body($passwordBlank
                ? 'An activation link will be sent by WhatsApp so the therapist can set their password.'
                : null)
            ->success()
            ->send();

        $this->refreshAdminTherapistDirectory();
        $this->closeCreateTherapistModal();
    }

    protected function closeCreateTherapistModal(): void
    {
        $this->dispatch('close-create-therapist-modal');
    }

    protected function notifyCreateTherapistFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not create therapist')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    protected function notifyUpdateTherapistFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not update therapist')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    // ── Called from edit form submit ──
    public function updateTherapist(int $therapistId, array $data): void
    {
        $profile = $this->therapistRepository->find($therapistId);

        if ($profile === null) {
            Notification::make()
                ->title('Could not update therapist')
                ->body('Therapist not found.')
                ->danger()
                ->send();

            return;
        }

        $this->authorize('update', $profile);

        $payload = array_merge(
            [
                'first_name' => '',
                'middle_name' => '',
                'last_name' => '',
                'email' => '',
                'phone' => '',
                'date_of_birth' => '',
                'type' => '',
                'license_nb' => '',
                'clinic_address' => '',
                'password' => '',
                'password_confirmation' => '',
            ],
            array_intersect_key($data, array_flip([
                'first_name',
                'middle_name',
                'last_name',
                'email',
                'phone',
                'date_of_birth',
                'type',
                'license_nb',
                'clinic_address',
                'password',
                'password_confirmation',
            ])),
        );

        $payload['email'] = trim((string) ($payload['email'] ?? ''));
        $payload['date_of_birth'] = trim((string) ($payload['date_of_birth'] ?? ''));
        $payload['phone'] = app(PhoneE164Normalizer::class)->format($payload['phone']) ?? '';

        $validator = Validator::make(
            ['editData' => $payload],
            TherapistValidationRules::editRules((int) $profile->user_id),
            TherapistValidationRules::editMessages(),
        );

        if ($validator->fails()) {
            Notification::make()
                ->title('Could not update therapist')
                ->body($validator->errors()->first())
                ->danger()
                ->send();

            return;
        }

        $dto = UpdateTherapistDTO::fromArray($payload);

        try {
            $this->updateAction->execute($therapistId, $dto);
        } catch (InvalidTherapistDataException $exception) {
            $this->notifyUpdateTherapistFailed($exception->getMessage());

            return;
        } catch (UniqueConstraintViolationException $exception) {
            $this->notifyUpdateTherapistFailed($this->duplicateUserFieldMessage($exception));

            return;
        } catch (Throwable $throwable) {
            report($throwable);

            $this->notifyUpdateTherapistFailed(
                'An unexpected error occurred while updating the therapist. Please try again.',
            );

            return;
        }

        Notification::make()
            ->title('Therapist updated')
            ->success()
            ->send();
    }

    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        return $this->planRepository->listAll(isActive: true);
    }

    /**
     * @return list<int>
     */
    protected static function planDurations(SubscriptionPlanModel $plan): array
    {
        $durations = [];

        if ($plan->has_1_month) {
            $durations[] = 1;
        }
        if ($plan->has_12_month) {
            $durations[] = 12;
        }

        return $durations;
    }

    /**
     * Plan options for the create form: available durations + the single
     * active, non-expired discount (if any) per plan.
     *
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
                ];
            }

            $payload[(string) $plan->id] = [
                'id' => (int) $plan->id,
                'price' => (float) $plan->price,
                'durations' => self::planDurations($plan),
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
     * Notify the parent directory to re-query. Dual-host (Pest): also
     * resetPage when this trait is hosted by the Therapists page itself.
     */
    protected function refreshAdminTherapistDirectory(): void
    {
        $this->dispatch('admin-therapist-directory-changed');

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

}
