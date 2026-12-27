<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Actions\MarkAddonPaymentPaidAction;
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

/**
 * @return array{TherapistAddon, Carbon}
 */
function renewalCycleAddon(): array
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addYear(),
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

    return [$addon, $periodEnd];
}

it('does not renew again from the renewal that paid for the current period', function (): void {
    Carbon::setTestNow('2026-07-01 07:00:00');

    [$addon] = renewalCycleAddon();

    $used = $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now()->subMonth(),
        'notes' => 'Renewal period — marked paid',
    ]);
    $addon->forceFill(['last_renewal_payment_id' => $used->id])->save();

    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();

    expect($addon->fresh()->status)->toBe(AddonStatus::Expired);

    Carbon::setTestNow();
});

it('backfills the renewal already used by the current period', function (): void {
    Carbon::setTestNow('2026-07-01 07:00:00');

    [$addon] = renewalCycleAddon();

    $before = $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now()->subMonths(2),
        'notes' => 'Renewal period — marked paid',
    ]);
    $before->forceFill(['created_at' => $addon->started_at->copy()->subDay()])->save();
    $during = $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
        'notes' => 'Renewal period — marked paid',
    ]);

    $migration = require database_path('migrations/2026_12_27_000002_add_last_renewal_payment_id_to_therapist_addons.php');
    $migration->down();
    $migration->up();

    expect((int) $addon->fresh()->last_renewal_payment_id)->toBe((int) $before->id);

    // The one raised during the current period still pays for the next.
    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();

    expect((int) $addon->fresh()->last_renewal_payment_id)->toBe((int) $during->id)
        ->and($addon->fresh()->status)->toBe(AddonStatus::Active);

    Carbon::setTestNow();
});

it('needs a new paid renewal for every period', function (): void {
    Carbon::setTestNow('2026-07-01 07:00:00');

    [$addon, $periodEnd] = renewalCycleAddon();

    $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
        'notes' => 'Renewal period — marked paid',
    ]);

    // Period 1 → renewed by the paid renewal, and one pending payment raised for the next period.
    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();
    // A second run the same day changes nothing.
    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();

    $addon->refresh();
    expect($addon->status)->toBe(AddonStatus::Active)
        ->and($addon->current_period_ends_at->toDateTimeString())->toBe($periodEnd->copy()->addMonth()->toDateTimeString())
        ->and($addon->payments()->where('status', PaymentStatus::Pending)->count())->toBe(1);

    // Period 2 ends with the new renewal still unpaid: the old paid one no longer counts.
    Carbon::setTestNow($periodEnd->copy()->addMonth()->addHour());
    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();

    expect($addon->fresh()->status)->toBe(AddonStatus::Expired)
        ->and($addon->fresh()->current_period_ends_at->toDateTimeString())->toBe($periodEnd->copy()->addMonth()->toDateTimeString());

    Carbon::setTestNow();
});

it('renews the next period once its own renewal is marked paid', function (): void {
    Carbon::setTestNow('2026-07-01 07:00:00');

    [$addon, $periodEnd] = renewalCycleAddon();

    $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
        'notes' => 'Renewal period — marked paid',
    ]);

    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();

    $pending = $addon->payments()->where('status', PaymentStatus::Pending)->sole();
    app(MarkAddonPaymentPaidAction::class)->execute($pending);

    Carbon::setTestNow($periodEnd->copy()->addMonth()->addHour());
    $this->artisan('theralink:process-addon-expiry')->assertSuccessful();

    $addon->refresh();
    expect($addon->status)->toBe(AddonStatus::Active)
        ->and($addon->current_period_ends_at->toDateTimeString())->toBe($periodEnd->copy()->addMonths(2)->toDateTimeString());

    Carbon::setTestNow();
});
