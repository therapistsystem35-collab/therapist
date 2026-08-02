<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('expires addons when renewal payment is not paid', function (): void {
    Carbon::setTestNow('2026-07-01 07:00:00');

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $catalog = AddonCatalog::query()->updateOrCreate(['addon_key' => 'sample'], [
        'name' => 'Sample Add-on',
        'price' => 15.00,
        'is_active' => true,
    ]);

    $addon = TherapistAddon::query()->create([
        'therapist_id' => $user->id,
        'addon_catalog_id' => $catalog->id,
        'status' => AddonStatus::Active,
        'auto_renew' => true,
        'started_at' => now()->subMonth(),
        'current_period_ends_at' => now()->subHour(),
        'activated_by' => $user->id,
    ]);

    $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now()->subMonth(),
    ]);

    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();

    expect($addon->fresh()->status)->toBe(AddonStatus::Expired);

    Carbon::setTestNow();
});

it('renews addon when paid renewal payment exists', function (): void {
    Carbon::setTestNow('2026-07-01 07:00:00');

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $catalog = AddonCatalog::query()->updateOrCreate(['addon_key' => 'sample'], [
        'name' => 'Sample Add-on',
        'price' => 15.00,
        'is_active' => true,
    ]);

    $periodEnd = now()->subHour();

    $addon = TherapistAddon::query()->create([
        'therapist_id' => $user->id,
        'addon_catalog_id' => $catalog->id,
        'status' => AddonStatus::Active,
        'auto_renew' => true,
        'started_at' => $periodEnd->copy()->subMonth(),
        'current_period_ends_at' => $periodEnd,
        'activated_by' => $user->id,
    ]);

    $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => $periodEnd->copy()->subMonth(),
        'notes' => 'Initial',
    ]);

    $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
        'notes' => 'Renewal period '.chr(226).chr(128).chr(148).' marked paid',
    ]);

    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();

    $addon->refresh();

    expect($addon->status)->toBe(AddonStatus::Active)
        ->and($addon->current_period_ends_at?->gt($periodEnd))->toBeTrue();

    Carbon::setTestNow();
});
