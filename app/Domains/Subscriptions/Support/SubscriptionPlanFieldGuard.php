<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Exceptions\InvalidSubscriptionPlanDataException;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

final class SubscriptionPlanFieldGuard
{
    /**
     * @return array<string, int|float>
     */
    public static function constraints(): array
    {
        return [
            'name_min' => 3,
            'name_max' => 120,
            'desc_max' => 1000,
            'price_min' => 0,
            'price_lt' => 5000,
            'max_patients_lt' => 5000,
            'max_storage_mb_max' => 102400,
            'duration_days_min' => 1,
            'duration_days_max' => 1000,
        ];
    }

    /**
     * @return list<string>
     */
    public static function billingPeriodFieldNames(): array
    {
        return ['has_1_month', 'has_3_month', 'has_6_month', 'has_12_month'];
    }

    public static function billingPeriodRequiredMessage(): string
    {
        return 'Enable at least one billing period, or set Duration in days.';
    }

    public static function hasAnyBillingPeriod(
        bool $has1Month,
        bool $has3Month,
        bool $has6Month,
        bool $has12Month,
    ): bool {
        return $has1Month || $has3Month || $has6Month || $has12Month;
    }

    public static function hasDurationDays(?int $durationDays): bool
    {
        return $durationDays !== null && $durationDays > 0;
    }

    /**
     * Plans may define duration via month billing periods and/or duration_days.
     */
    public static function hasDurationConfigured(
        bool $has1Month,
        bool $has3Month,
        bool $has6Month,
        bool $has12Month,
        ?int $durationDays = null,
    ): bool {
        return self::hasAnyBillingPeriod($has1Month, $has3Month, $has6Month, $has12Month)
            || self::hasDurationDays($durationDays);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function payloadHasBillingPeriod(array $payload): bool
    {
        return self::hasAnyBillingPeriod(
            self::payloadBool($payload, 'has_1_month'),
            self::payloadBool($payload, 'has_3_month'),
            self::payloadBool($payload, 'has_6_month'),
            self::payloadBool($payload, 'has_12_month'),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function payloadDurationDays(array $payload): ?int
    {
        $raw = $payload['duration_days'] ?? $payload['extra_days'] ?? null;

        if ($raw === null || $raw === '') {
            return null;
        }

        $days = (int) $raw;

        return $days > 0 ? $days : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function payloadHasDuration(array $payload): bool
    {
        return self::hasDurationConfigured(
            self::payloadBool($payload, 'has_1_month'),
            self::payloadBool($payload, 'has_3_month'),
            self::payloadBool($payload, 'has_6_month'),
            self::payloadBool($payload, 'has_12_month'),
            self::payloadDurationDays($payload),
        );
    }

    public function assertValidCreate(CreateSubscriptionPlanDTO $dto): void
    {
        $this->assertSharedFields(
            name: $dto->name,
            price: $dto->price,
            maxPatients: $dto->maxPatients,
            maxStorageMb: $dto->maxStorageMb,
            desc: $dto->desc,
            has1Month: $dto->has1Month,
            has3Month: $dto->has3Month,
            has6Month: $dto->has6Month,
            has12Month: $dto->has12Month,
            durationDays: $dto->durationDays,
        );

        if (SubscriptionPlan::query()->where('name', $dto->name)->exists()) {
            throw new InvalidSubscriptionPlanDataException('A subscription plan with this name already exists.');
        }
    }

    public function assertValidUpdate(UpdateSubscriptionPlanDTO $dto, int $planId): void
    {
        $this->assertSharedFields(
            name: $dto->name,
            price: $dto->price,
            maxPatients: $dto->maxPatients,
            maxStorageMb: $dto->maxStorageMb,
            desc: $dto->desc,
            has1Month: $dto->has1Month,
            has3Month: $dto->has3Month,
            has6Month: $dto->has6Month,
            has12Month: $dto->has12Month,
            durationDays: $dto->durationDays,
        );

        if (SubscriptionPlan::query()
            ->where('name', $dto->name)
            ->where('id', '!=', $planId)
            ->exists()) {
            throw new InvalidSubscriptionPlanDataException('A subscription plan with this name already exists.');
        }
    }

    private function assertSharedFields(
        string $name,
        float $price,
        int $maxPatients,
        int $maxStorageMb,
        ?string $desc,
        bool $has1Month,
        bool $has3Month,
        bool $has6Month,
        bool $has12Month,
        ?int $durationDays = null,
    ): void {
        $constraints = self::constraints();

        $trimmedName = trim($name);

        if ($trimmedName === '') {
            throw new InvalidSubscriptionPlanDataException('Plan name is required.');
        }

        if (mb_strlen($trimmedName) < $constraints['name_min'] || mb_strlen($trimmedName) > $constraints['name_max']) {
            throw new InvalidSubscriptionPlanDataException('Plan name must be between 3 and 120 characters.');
        }

        if ($price < $constraints['price_min'] || $price >= $constraints['price_lt']) {
            throw new InvalidSubscriptionPlanDataException('Plan price must be between 0 and 4999.99.');
        }

        if ($maxPatients < 0 || $maxPatients >= $constraints['max_patients_lt']) {
            throw new InvalidSubscriptionPlanDataException('Max patients must be between 0 and 4999.');
        }

        if ($maxStorageMb < 0 || $maxStorageMb > $constraints['max_storage_mb_max']) {
            throw new InvalidSubscriptionPlanDataException('Max storage must be between 0 and 102400 MB.');
        }

        if ($desc !== null && mb_strlen($desc) > $constraints['desc_max']) {
            throw new InvalidSubscriptionPlanDataException('Description must not exceed 1000 characters.');
        }

        if ($durationDays !== null && (
            $durationDays < $constraints['duration_days_min']
            || $durationDays > $constraints['duration_days_max']
        )) {
            throw new InvalidSubscriptionPlanDataException('Duration in days must be between 1 and 1000.');
        }

        if (! self::hasDurationConfigured($has1Month, $has3Month, $has6Month, $has12Month, $durationDays)) {
            throw new InvalidSubscriptionPlanDataException(self::billingPeriodRequiredMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function payloadBool(array $payload, string $key): bool
    {
        if (! array_key_exists($key, $payload)) {
            return false;
        }

        $value = $payload[$key];

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
