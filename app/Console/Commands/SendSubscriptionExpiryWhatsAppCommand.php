<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Logging\LogRedactor;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Domains\Subscriptions\Jobs\SendSubscriptionExpiryWhatsAppJob;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Illuminate\Console\Command;
use Throwable;
use App\Core\ExceptionHandling\SystemErrorReporter;

final class SendSubscriptionExpiryWhatsAppCommand extends Command
{
    protected $signature = 'theralink:send-subscription-expiry-whatsapp';

    protected $description = 'Queues therapist WhatsApp alerts for subscriptions expiring in less than 24 hours.';

    public function __construct(
        private readonly IFeatureAccessService $featureAccessService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $settings = AdminSetting::query()->find(1);

        if ($settings !== null && ! $settings->expiry_reminders) {
            $this->info('Expiry reminders are disabled. Skipping.');

            return self::SUCCESS;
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

        $this->info("Queued {$queued} subscription expiry WhatsApp message(s).");

        return self::SUCCESS;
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
