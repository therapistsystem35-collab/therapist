<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Requests;

/**
 * Plan assignment, manual days, and referral-note rules for the admin JSON API.
 *
 * An empty prefix yields flat request keys; a prefix nests them
 * (`planSubscriptionData`, `manualDaysData`, `referralGiftData`).
 */
final class SubscriptionAssignmentRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function plan(string $prefix = 'planSubscriptionData'): array
    {
        return [
            self::key($prefix, 'plan_id') => ['required', 'integer', 'exists:subscription_plans,id'],
            self::key($prefix, 'duration_months') => ['required', 'string', SubscriptionDurationRules::rejectInvalidToken()],
            self::key($prefix, 'custom_discount_percent') => ['nullable', 'numeric', 'min:0', 'max:100'],
            self::key($prefix, 'include_discount') => ['nullable', 'in:0,1'],
            self::key($prefix, 'discount_id') => ['nullable', 'integer', 'exists:discount_subscription_plans,id'],
            self::key($prefix, 'keep_remaining_days') => ['nullable', 'in:0,1'],
            self::key($prefix, 'extra_days') => ['nullable', 'integer', 'min:1', 'max:1000'],
            self::key($prefix, 'extra_days_notes') => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function planMessages(string $prefix = 'planSubscriptionData'): array
    {
        return [
            self::key($prefix, 'plan_id.required') => 'Please select a subscription plan.',
            self::key($prefix, 'plan_id.exists') => 'Selected plan is invalid.',
            self::key($prefix, 'duration_months.required') => 'Please select a subscription duration.',
            self::key($prefix, 'duration_months.in') => 'Invalid duration selected.',
            self::key($prefix, 'custom_discount_percent.numeric') => 'Custom discount must be a number.',
            self::key($prefix, 'custom_discount_percent.min') => 'Custom discount cannot be negative.',
            self::key($prefix, 'custom_discount_percent.max') => 'Custom discount cannot exceed 100 percent.',
            self::key($prefix, 'discount_id.exists') => 'The selected discount is invalid.',
            self::key($prefix, 'extra_days.integer') => 'Extra days must be a whole number.',
            self::key($prefix, 'extra_days.min') => 'Extra days must be at least 1.',
            self::key($prefix, 'extra_days.max') => 'Extra days cannot exceed 1000.',
            self::key($prefix, 'extra_days_notes.max') => 'Notes must not exceed 500 characters.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function manualDays(string $prefix = 'manualDaysData'): array
    {
        return [
            self::key($prefix, 'days') => ['required', 'integer', 'min:1', 'max:1000'],
            self::key($prefix, 'notes') => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function manualDaysMessages(string $prefix = 'manualDaysData'): array
    {
        return [
            self::key($prefix, 'days.required') => 'Enter the number of days to add.',
            self::key($prefix, 'days.integer') => 'Days must be a whole number.',
            self::key($prefix, 'days.min') => 'Add at least 1 day.',
            self::key($prefix, 'days.max') => 'Days cannot exceed 1000.',
            self::key($prefix, 'notes.max') => 'Notes must not exceed 500 characters.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function referralNotes(string $prefix = 'referralGiftData'): array
    {
        return [
            self::key($prefix, 'notes') => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function referralNotesMessages(string $prefix = 'referralGiftData'): array
    {
        return [
            self::key($prefix, 'notes.max') => 'Notes must not exceed 500 characters.',
        ];
    }

    private static function key(string $prefix, string $field): string
    {
        return $prefix === '' ? $field : $prefix.'.'.$field;
    }
}
