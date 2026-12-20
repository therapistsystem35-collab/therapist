<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\History\EndDateChangeReason;
use Illuminate\Support\Facades\DB;

/**
 * Read only check of the seven money rules over the whole database. Each violation is one line;
 * an empty list means every rule holds. Rules 1, 5 and 6 read the end date history, so they cover
 * changes made since that table exists.
 */
final class SubscriptionMoneyCheck
{
    /** @return array<int, list<string>> rule number => violations */
    public function violations(): array
    {
        $violations = array_fill_keys(range(1, 7), []);

        $changes = DB::table('subscription_end_date_changes')->orderBy('therapist_user_id')->orderBy('id')->get();
        $intents = DB::table('whish_payment_intents')->where('purpose', 'subscription')->get()->keyBy('id');
        $payments = DB::table('payments')->get()->keyBy('id');

        foreach ($changes as $change) {
            $back = $change->old_ends_at !== null && $change->new_ends_at !== null && $change->new_ends_at < $change->old_ends_at;
            $label = "history #{$change->id} therapist {$change->therapist_user_id} {$change->old_ends_at} -> {$change->new_ends_at} ({$change->reason})";

            if ($change->reason === EndDateChangeReason::UNSPECIFIED) {
                $violations[1][] = "{$label}: no payment and no admin action";
            }

            if ($change->reason === EndDateChangeReason::WHISH_PAYMENT) {
                $intent = $intents->get($change->whish_payment_intent_id);

                if ($intent === null || $intent->status !== 'success') {
                    $violations[1][] = "{$label}: no confirmed Whish payment";
                }
            }

            if ($change->reason === EndDateChangeReason::DEMO_PAYMENT && app()->isProduction()) {
                $violations[1][] = "{$label}: demo payment in production";
            }

            if ($back && $change->reason !== EndDateChangeReason::ADMIN_PLAN) {
                $violations[5][] = "{$label}: moved backwards";
            }
        }

        foreach ($intents as $intent) {
            $context = (array) json_decode((string) $intent->context, true);
            $applied = $changes->where('whish_payment_intent_id', $intent->id)->count();

            if (isset($context['paid_confirmed_at']) && $intent->status !== 'success' && ! isset($context['needs_review'])) {
                $violations[2][] = "{$intent->external_id}: paid, no days and no refund task";
            }

            if ($intent->status === 'success' && ($intent->payment_id === null || $applied !== 1)) {
                $violations[2][] = "{$intent->external_id}: marked successful with {$applied} end date change(s)";
            }

            if ($intent->status === 'success' && (bool) config('subscriptions.whish_require_amount_currency', true)
                && ! (bool) ($context['amount_verified'] ?? false)) {
                $violations[4][] = "{$intent->external_id}: days applied without verified amount and currency";
            }

            if ($applied > 1) {
                $violations[3][] = "{$intent->external_id}: added days {$applied} times";
            }

            $payment = $intent->payment_id !== null ? $payments->get($intent->payment_id) : null;

            if ($payment !== null && round((float) $payment->amount, 2) !== round((float) $intent->amount, 2)) {
                $violations[4][] = "{$intent->external_id}: recorded {$payment->amount}, charged {$intent->amount}";
            }

            if ($payment !== null && strcasecmp((string) $payment->currency, (string) $intent->currency) !== 0) {
                $violations[4][] = "{$intent->external_id}: recorded currency {$payment->currency}, charged currency {$intent->currency}";
            }

            $expected = $context['expected_amount'] ?? null;

            if ($expected !== null && round((float) $expected, 2) !== round((float) $intent->amount, 2)) {
                $violations[4][] = "{$intent->external_id}: charged {$intent->amount}, server price {$expected}";
            }
        }

        foreach ($changes->groupBy('therapist_user_id') as $userId => $rows) {
            $previous = null;

            foreach ($rows as $row) {
                if ($previous !== null && $previous->new_ends_at !== $row->old_ends_at) {
                    $violations[6][] = "therapist {$userId}: change between history #{$previous->id} and #{$row->id} has no row";
                }

                $previous = $row;
            }

            $current = DB::table('therapist_profiles')->where('user_id', $userId)->value('subscription_ends_at');

            if ($previous !== null && $current !== $previous->new_ends_at) {
                $violations[6][] = "therapist {$userId}: end date {$current} has no history row";
            }
        }

        $confirmed = $intents->where('status', 'success')->pluck('payment_id')->filter()->all();
        $counted = $payments->filter(static fn (object $payment): bool => $payment->status === 'paid'
            && $payment->payment_provider !== 'demo'
            && (float) $payment->amount > 0);

        foreach ($counted as $payment) {
            if (! in_array($payment->id, $confirmed, false)) {
                $violations[7][] = "payment #{$payment->id} ({$payment->payment_provider} {$payment->amount}) counts as revenue without a confirmed Whish payment";
            }
        }

        foreach (array_diff($confirmed, $counted->keys()->all()) as $missing) {
            $violations[7][] = "payment #{$missing}: confirmed by Whish but not counted as revenue";
        }

        return $violations;
    }
}
