<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;

it('converts form storage GB to persistence MB', function (): void {
    expect(SubscriptionPlanFormMapper::normalizeStorageFields([
        'name' => 'Pro',
        'max_storage_gb' => 2,
    ]))->toBe([
        'name' => 'Pro',
        'max_storage_mb' => 2048,
    ]);
});

it('normalizes empty duration days to null and strips legacy keys', function (): void {
    expect(SubscriptionPlanFormMapper::normalizeDurationDaysFields([
        'duration_days' => '',
        'extra_days' => 3,
        'extra_days_notes' => 'legacy',
        'therapist_profile_id' => 9,
        'therapist_label' => 'x',
    ]))->toBe([
        'duration_days' => null,
    ]);
});

it('builds duration day validation rules for a form prefix', function (): void {
    expect(SubscriptionPlanFormMapper::durationDaysRulesFor('editData'))
        ->toHaveKey('editData.duration_days')
        ->and(SubscriptionPlanFormMapper::durationDaysRulesFor('editData')['editData.duration_days'])
        ->toContain('nullable', 'integer');
});
