<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Repositories;

use App\Domains\Subscriptions\History\EndDateChange;
use App\Domains\Subscriptions\History\EndDateChangeReason;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class WhishPaymentIntentRepository
{
    public function findByExternalId(string $externalId): ?WhishPaymentIntent
    {
        return WhishPaymentIntent::query()->where('external_id', $externalId)->first();
    }

    public function latest(): ?WhishPaymentIntent
    {
        return WhishPaymentIntent::query()->latest('id')->first();
    }

    /** @return Collection<int, WhishPaymentIntent> */
    public function recent(int $limit): Collection
    {
        return WhishPaymentIntent::query()->latest('id')->limit($limit)->get();
    }

    /**
     * Unconfirmed subscription links of one therapist that no newer link has replaced, newest first.
     *
     * @return Collection<int, WhishPaymentIntent>
     */
    public function openSubscriptionIntentsFor(int $userId): Collection
    {
        return $this->unconfirmedSubscriptionIntents()
            ->where('initiated_by_user_id', $userId)
            ->latest('id')
            ->get()
            ->reject(static fn (WhishPaymentIntent $intent): bool => isset($intent->context['superseded_at']))
            ->values();
    }

    /** @return Collection<int, WhishPaymentIntent> Every link still waiting for an answer, oldest first. */
    public function allUnconfirmedSubscriptionIntents(): Collection
    {
        return $this->unconfirmedSubscriptionIntents()->orderBy('id')->get();
    }

    /** @return Collection<int, WhishPaymentIntent> */
    public function confirmedSubscriptionIntentsWithoutReceiptSince(Carbon $since): Collection
    {
        return WhishPaymentIntent::query()
            ->where('purpose', WhishPaymentPurpose::Subscription)
            ->where('status', WhishPaymentIntentStatus::Success)
            ->whereNotNull('payment_id')
            ->whereNull('context->notified->receipt_mail')
            ->where('updated_at', '>=', $since)
            ->whereHas('payment.subscription.therapist', static fn (Builder $query) => $query->whereNotNull('email')->where('email', '!=', ''))
            ->get();
    }

    /** Another checkout of this therapist whose payment was applied after `$intent` was created. */
    public function findSubscriptionFulfilledSinceCreationOf(WhishPaymentIntent $intent): ?WhishPaymentIntent
    {
        return WhishPaymentIntent::query()
            ->where('purpose', WhishPaymentPurpose::Subscription)
            ->where('initiated_by_user_id', $intent->initiated_by_user_id)
            ->where('status', WhishPaymentIntentStatus::Success)
            ->whereKeyNot($intent->id)
            ->whereHas('payment', static fn (Builder $query) => $query->where('paid_at', '>=', $intent->created_at))
            ->first();
    }

    /** Whether an admin assigned this therapist a plan after `$intent` was created. Added days are not a plan change. */
    public function planAssignedByAdminSince(WhishPaymentIntent $intent): bool
    {
        return EndDateChange::query()
            ->where('therapist_user_id', $intent->initiated_by_user_id)
            ->where('reason', EndDateChangeReason::ADMIN_PLAN)
            ->where('created_at', '>=', $intent->created_at)
            ->exists();
    }

    /** @return Collection<int, WhishPaymentIntent> Open admin tasks: flagged and never applied, newest first. */
    public function needingReview(int $limit = 50): Collection
    {
        return WhishPaymentIntent::query()
            ->where('purpose', WhishPaymentPurpose::Subscription)
            ->where('status', '!=', WhishPaymentIntentStatus::Success)
            ->whereNotNull('context->needs_review')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /** @return Builder<WhishPaymentIntent> */
    private function unconfirmedSubscriptionIntents(): Builder
    {
        return WhishPaymentIntent::query()
            ->where('purpose', WhishPaymentPurpose::Subscription)
            ->whereIn('status', [WhishPaymentIntentStatus::Created, WhishPaymentIntentStatus::Pending]);
    }
}
