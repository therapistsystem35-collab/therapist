<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Services;

use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\Mail\SubscriptionReceiptMail;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Services\PaymentReceiptService;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the therapist, once per payment and reason, that money arrived but their plan did not change.
 * The "already told" mark lives on the intent, so clearing the inbox does not repeat it.
 */
final class WhishPaymentNotifier
{
    public const string NOT_APPLIED = 'payment_not_applied';

    public const string ACTIVATION_FAILED = 'activation_failed';

    public const string PLAN_CHANGED = 'payment_plan_changed';

    public const string STATUS_UNKNOWN = 'payment_status_unknown';

    public const string AMOUNT_UNVERIFIED = 'payment_amount_unverified';

    /**
     * In-app confirmation and the receipt email, each once. A failure to queue the email is reported
     * and left unmarked, so the re-check job sends it later; it never fails the payment.
     */
    public function confirm(WhishPaymentIntent $intent): void
    {
        try {
            DB::transaction(function () use ($intent): void {
                $locked = WhishPaymentIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();
                $context = $locked->context ?? [];
                $user = User::query()->find((int) $locked->initiated_by_user_id);
                $payment = Payment::query()->find((int) $locked->payment_id);

                if ($user === null || $payment === null) {
                    return;
                }

                $locale = PublicLocale::normalize($user->locale ?: (string) config('app.locale'));

                if (! isset($context['notified']['confirmed'])) {
                    $receipt = app(PaymentReceiptService::class)->props($payment, $locale);
                    $message = __('subscription.notice.confirmed.message', [
                        'plan' => $receipt['planName'],
                        'amount' => $receipt['amount'],
                        'date' => $receipt['newEndDate'],
                        'reference' => $receipt['reference'],
                    ], $locale);

                    Notification::query()->create([
                        'from_user_id' => (int) $user->id,
                        'to_user_id' => (int) $user->id,
                        'user_id' => (int) $user->id,
                        'title' => __('subscription.notice.confirmed.title', [], $locale),
                        'message' => $message,
                        'body' => $message,
                        'type' => SystemNotificationType::SUB_RENEWAL_GRACE->value,
                        'severity' => 'success',
                        'status' => 'unread',
                        'metadata' => ['external_id' => $locked->external_id],
                    ]);

                    $context['notified']['confirmed'] = now()->toIso8601String();
                    $locked->forceFill(['context' => $context])->save();
                }
            });

            $this->sendReceipt($intent);
        } catch (Throwable $exception) {
            report($exception);
        }

        $intent->refresh();
    }

    private function sendReceipt(WhishPaymentIntent $intent): void
    {
        DB::transaction(function () use ($intent): void {
            $locked = WhishPaymentIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();
            $context = $locked->context ?? [];
            $user = User::query()->find((int) $locked->initiated_by_user_id);

            if ($user === null || blank($user->email) || $locked->payment_id === null || isset($context['notified']['receipt_mail'])) {
                return;
            }

            $locale = PublicLocale::normalize($user->locale ?: (string) config('app.locale'));
            Mail::to($user->email)->queue(new SubscriptionReceiptMail((int) $locked->payment_id, $locale));

            $context['notified']['receipt_mail'] = now()->toIso8601String();
            $locked->forceFill(['context' => $context])->save();
        });
    }

    /** Tells the therapist, and raises the refund / manual check task for every admin. */
    public function tellOnce(WhishPaymentIntent $intent, string $reason): void
    {
        $this->raiseAdminTask($intent, $reason);

        DB::transaction(function () use ($intent, $reason): void {
            $locked = WhishPaymentIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();
            $context = $locked->context ?? [];
            $user = User::query()->find((int) $locked->initiated_by_user_id);

            if ($user === null || isset($context['notified'][$reason])) {
                return;
            }

            $locale = PublicLocale::normalize($user->locale ?: (string) config('app.locale'));
            $message = __("subscription.notice.{$reason}.message", ['reference' => $locked->external_id], $locale);

            Notification::query()->create([
                'from_user_id' => (int) $user->id,
                'to_user_id' => (int) $user->id,
                'user_id' => (int) $user->id,
                'title' => __("subscription.notice.{$reason}.title", [], $locale),
                'message' => $message,
                'body' => $message,
                // The renewal type keeps it in the inbox's System tab.
                'type' => SystemNotificationType::SUB_RENEWAL_GRACE->value,
                'severity' => 'danger',
                'status' => 'unread',
                'metadata' => ['external_id' => $locked->external_id],
            ]);

            $context['notified'][$reason] = now()->toIso8601String();
            $locked->forceFill(['context' => $context])->save();
        });

        $intent->refresh();
    }

    /** The refund or manual check task for every admin, once per payment. */
    public function raiseAdminTask(WhishPaymentIntent $intent, string $reason): void
    {
        DB::transaction(function () use ($intent, $reason): void {
            $locked = WhishPaymentIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();
            $context = $locked->context ?? [];

            if (isset($context['needs_review'])) {
                return;
            }

            $therapist = User::query()->find((int) $locked->initiated_by_user_id);

            foreach (User::query()->where('role', 'admin')->where('is_active', true)->get() as $admin) {
                $locale = PublicLocale::normalize($admin->locale ?: (string) config('app.locale'));
                // An unknown status is not a payment, and the task must not say it is.
                $task = $reason === self::STATUS_UNKNOWN ? 'admin_unknown' : 'admin_review';
                $message = __("subscription.notice.{$task}.message", [
                    'reference' => $locked->external_id,
                    'amount' => $locked->amount.' '.$locked->currency,
                    'name' => trim(($therapist?->first_name ?? '').' '.($therapist?->last_name ?? '')),
                ], $locale);

                Notification::query()->create([
                    'from_user_id' => (int) $admin->id,
                    'to_user_id' => (int) $admin->id,
                    'user_id' => (int) $admin->id,
                    'title' => __("subscription.notice.{$task}.title", [], $locale),
                    'message' => $message,
                    'body' => $message,
                    'type' => SystemNotificationType::SUB_RENEWAL_GRACE->value,
                    'severity' => 'danger',
                    'status' => 'unread',
                    'metadata' => ['external_id' => $locked->external_id, 'reason' => $reason],
                ]);
            }

            $context['needs_review'] = ['reason' => $reason, 'at' => now()->toIso8601String()];
            $locked->forceFill(['context' => $context])->save();
        });
    }
}
