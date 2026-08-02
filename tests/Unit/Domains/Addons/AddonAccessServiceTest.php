<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Addons\Services\AddonAccessService;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

function addonAccessTherapist(): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    return $user;
}

function addonCatalog(): AddonCatalog
{
    return AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'sample'],
        ['name' => 'Sample Add-on', 'price' => 15.00, 'is_active' => true],
    );
}

it('grants access when addon is active and in period regardless of payment status', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = addonAccessTherapist();
    $catalog = addonCatalog();
    $service = app(AddonAccessService::class);

    expect($service->hasActiveAddon((int) $user->id, 'sample'))->toBeFalse();

    TherapistAddon::query()->create([
        'therapist_id' => $user->id,
        'addon_catalog_id' => $catalog->id,
        'status' => AddonStatus::Active,
        'auto_renew' => true,
        'started_at' => now(),
        'current_period_ends_at' => now()->addMonth(),
        'activated_by' => $user->id,
    ]);

    expect($service->hasActiveAddon((int) $user->id, 'sample'))->toBeTrue();

    Carbon::setTestNow();
});

it('denies access when addon period has ended', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = addonAccessTherapist();
    $catalog = addonCatalog();
    $service = app(AddonAccessService::class);

    $addon = TherapistAddon::query()->create([
        'therapist_id' => $user->id,
        'addon_catalog_id' => $catalog->id,
        'status' => AddonStatus::Active,
        'auto_renew' => true,
        'started_at' => now()->subMonths(2),
        'current_period_ends_at' => now()->subDay(),
        'activated_by' => $user->id,
    ]);

    $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now()->subMonths(2),
    ]);

    expect($service->hasActiveAddon((int) $user->id, 'sample'))->toBeFalse();

    Carbon::setTestNow();
});
