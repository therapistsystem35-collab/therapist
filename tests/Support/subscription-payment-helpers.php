<?php

declare(strict_types=1);

// Shared by the subscription payment and money rule tests.

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\History\EndDateChangeReason;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/** Whish stand-in: a new link per create call; the status of each external id comes from `$statuses`. */
function fakeWhish(array &$statuses = []): void
{
    $links = 0;
    Http::fake(function ($request) use (&$statuses, &$links) {
        if (str_ends_with($request->url(), '/payment/whish')) {
            return Http::response(['status' => true, 'code' => null, 'data' => ['collectUrl' => 'https://whish.money/pay/'.++$links]]);
        }

        $status = $statuses[$request['externalId']] ?? 'pending';

        $intent = WhishPaymentIntent::query()->where('external_id', $request['externalId'])->first();
        $confirmation = $status === 'success' && $intent !== null
            ? ['amount' => (float) $intent->amount, 'currency' => (string) $intent->currency]
            : [];

        return $status === 'unreachable'
            ? Http::response('down', 502)
            : Http::response(['status' => true, 'code' => null, 'data' => ['collectStatus' => $status, ...$confirmation]]);
    });
}

/** @return array{0: User, 1: TherapistProfile, 2: SubscriptionPlan} */
function payingTherapist(string $endsAt = '2026-07-09 12:00:00', ?string $locale = null): array
{
    $user = User::factory()->therapist()->create(['locale' => $locale]);
    // Like every real therapist, the first end date has a stated reason (money rule 1).
    $profile = EndDateChangeReason::because(
        EndDateChangeReason::ADMIN_NEW_THERAPIST,
        fn () => TherapistProfile::factory()->physicalTherapist()->for($user)->create(['subscription_ends_at' => $endsAt]),
    );
    $plan = payablePlan(25.0);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    return [$user, $profile, $plan];
}

function payablePlan(float $price): SubscriptionPlan
{
    return SubscriptionPlan::factory()->create(['price' => $price, 'is_active' => true, 'has_1_month' => true, 'has_12_month' => true]);
}

function checkout(User $user, SubscriptionPlan $plan, int $months = 1)
{
    return test()->actingAs($user)->postJson('/api/physio/subscription', [
        'plan_id' => EncryptedId::encode((int) $plan->id),
        'duration_months' => $months,
    ]);
}

function pendingIntent(User $user, SubscriptionPlan $plan, string $externalId, int $months = 1): WhishPaymentIntent
{
    return WhishPaymentIntent::query()->create([
        'external_id' => $externalId,
        'purpose' => WhishPaymentPurpose::Subscription,
        'amount' => (float) $plan->price,
        'currency' => 'USD',
        'status' => WhishPaymentIntentStatus::Pending,
        'collect_url' => 'https://whish.money/pay/'.$externalId,
        'initiated_by_user_id' => $user->id,
        'context' => [
            'therapist_profile_id' => (int) $user->therapistProfile->id,
            'therapist_user_id' => (int) $user->id,
            'plan_id' => (int) $plan->id,
            'duration_months' => $months,
        ],
        'event_log' => [],
    ]);
}

function endsAt(TherapistProfile $profile): ?string
{
    return $profile->refresh()->subscription_ends_at?->toDateTimeString();
}

function noticesFor(User $user): Collection
{
    return Notification::query()->where('to_user_id', $user->id)->orderBy('id')->get();
}
