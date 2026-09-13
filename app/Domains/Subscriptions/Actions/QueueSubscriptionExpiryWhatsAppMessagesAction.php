<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Subscriptions\Jobs\SendSubscriptionExpiryWhatsAppJob;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Throwable;

final class QueueSubscriptionExpiryWhatsAppMessagesAction
{
    public function __construct(
        private readonly FeatureAccessService $featureAccessService,
    ) {}

    /**
     * @return array{skipped: bool, skip_reason: ?string, queued: int}
     */
    public function execute(): array
    {
        $settings = AdminSetting::query()->find(1);

        if ($settings !== null && ! $settings->expiry_reminders) {
            return [
                'skipped' => true,
                'skip_reason' => 'Expiry reminders are disabled. Skipping.',
                'queued' => 0,
            ];
        }

        $now = now();
        $profiles = TherapistProfile::query()
            ->where('subscription_ends_at', '>', $now)
            ->where('subscription_ends_at', '<', $now->copy()->addHours(24))
            ->whereDate('subscription_ends_at', $now->copy()->addDay()->toDateString())
            ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))
            ->get();

        $queued = 0;

        foreach ($profiles as $profile) {
            $endsAt = $profile->subscription_ends_at;

            if ($endsAt === null) {
                continue;
            }

            $user = $profile->user;

            if ($user instanceof User && TherapistSubscriptionGuard::isLockedOut($user)) {
                continue;
            }

            if (! $this->featureAccessService->hasAutomation((int) $profile->user_id)) {
                continue;
            }

            $inserted = SubscriptionExpiryWhatsAppDelivery::query()->insertOrIgnore([
                'therapist_profile_id' => (int) $profile->id,
                'captured_subscription_ends_at' => $endsAt,
                'status' => SubscriptionExpiryWhatsAppDelivery::STATUS_QUEUED,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted !== 1) {
                continue;
            }

            $delivery = SubscriptionExpiryWhatsAppDelivery::query()
                ->where('therapist_profile_id', (int) $profile->id)
                ->where('captured_subscription_ends_at', $endsAt)
                ->firstOrFail();

            try {
                SendSubscriptionExpiryWhatsAppJob::dispatch((int) $delivery->id);
                $queued++;
            } catch (Throwable $failure) {
                $this->recordDispatchFailure($delivery, $failure);
            }
        }

        return [
            'skipped' => false,
            'skip_reason' => null,
            'queued' => $queued,
        ];
    }

    private function recordDispatchFailure(
        SubscriptionExpiryWhatsAppDelivery $delivery,
        Throwable $failure,
    ): void {
        try {
            $delivery->forceFill([
                'status' => SubscriptionExpiryWhatsAppDelivery::STATUS_FAILED,
                'failed_at' => now(),
            ])->save();
        } catch (Throwable) {
            // State tracking must not stop other therapists from being processed.
        }

        try {
            SystemErrorReporter::report('therapist.subscription_expiry_whatsapp_dispatch_failed', 'error', [
                'delivery_id' => (int) $delivery->id,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ], $failure);
        } catch (Throwable) {
            // Logging must not stop other therapists from being processed.
        }
    }
}
