<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\SubscriptionExpiryNotificationRunResult;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Jobs\SendSubscriptionExpiryWhatsAppJob;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Support\SubscriptionExpiryNotificationWindow;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Subscription expiry lifecycle: in-app notices, auto-grace, WhatsApp queue/send.
 */
final class SubscriptionExpiryService
{
    public const GRACE_DAYS = 3;

    public const GRACE_NOTES = 'Auto grace: subscription expiry approaching (scheduled job)';

    public function __construct(
        private readonly TherapistSubscriptionAssignmentService $assignmentService,
        private readonly NotificationService $notificationService,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly AuditLogService $auditLogService,
        private readonly FeatureAccessService $featureAccessService,
        private readonly IMessageChannel $messageChannel,
        private readonly AdminSettingService $adminSettingService,
    ) {}

    // -------------------------------------------------------------------------
    // In-app expiry notifications (7d / 1d / expired)
    // -------------------------------------------------------------------------

    public function sendNotifications(): SubscriptionExpiryNotificationRunResult
    {
        $settings = AdminSetting::query()->find(1);

        if ($settings !== null && ! $settings->expiry_reminders) {
            return new SubscriptionExpiryNotificationRunResult(
                skipped: true,
                skipReason: 'Expiry reminders are disabled. Skipping.',
                notified: 0,
            );
        }

        $adminUser = User::query()->where('role', UserRole::Admin->value)->first();

        if ($adminUser === null) {
            return new SubscriptionExpiryNotificationRunResult(
                skipped: true,
                skipReason: 'No admin user found. Skipping.',
                notified: 0,
            );
        }

        $profiles = TherapistProfile::query()
            ->whereNotNull('subscription_ends_at')
            ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))
            ->with('user')
            ->get();

        $notified = 0;

        foreach ($profiles as $profile) {
            $user = $profile->user;

            if ($user === null || $profile->subscription_ends_at === null) {
                continue;
            }

            $type = SubscriptionExpiryNotificationWindow::resolveNotificationType($profile->subscription_ends_at);

            if ($type === null) {
                continue;
            }

            if ($type === SubscriptionExpiryNotificationWindow::TYPE_EXPIRED) {
                $this->markPlanExpiredIfNeeded($user);
            }

            $therapistName = $this->resolveTherapistName($user);
            $expiryDate = $profile->subscription_ends_at->format('Y-m-d');
            $messages = $this->buildExpiryWindowMessages($type, $therapistName, $expiryDate, $profile->subscription_ends_at);

            if ($this->createExpiryNotificationIfNotDuplicate(
                toUserId: (int) $user->id,
                type: $type,
                fromUserId: (int) $adminUser->id,
                title: $messages['therapist']['title'],
                message: $messages['therapist']['message'],
            )) {
                $notified++;
            }

            if ($this->createExpiryNotificationIfNotDuplicate(
                toUserId: (int) $adminUser->id,
                type: $type,
                fromUserId: (int) $adminUser->id,
                title: $messages['admin']['title'],
                message: $messages['admin']['message'],
                distinctByMessage: true,
            )) {
                $notified++;
            }
        }

        return new SubscriptionExpiryNotificationRunResult(
            skipped: false,
            skipReason: null,
            notified: $notified,
        );
    }

    // -------------------------------------------------------------------------
    // Auto grace (today / tomorrow expiry)
    // -------------------------------------------------------------------------

    /**
     * Auto grace is granted once per plan subscription, enforced by a partial unique index
     * on add_validity_days (therapist_id, subscription_id) WHERE source = 'auto_grace'.
     *
     * @return array{processed: int, skipped: int}
     */
    public function processGrace(int $adminUserId): array
    {
        $profiles = TherapistProfile::query()
            ->whereNotNull('subscription_ends_at')
            ->where(function ($query): void {
                $query->whereDate('subscription_ends_at', today())
                    ->orWhereDate('subscription_ends_at', today()->addDay());
            })
            ->whereHas('user', fn ($q) => $q->whereNull('blocked_at'))
            ->with('user')
            ->get();

        $processed = 0;
        $skipped = 0;

        foreach ($profiles as $profile) {
            $user = $profile->user;

            if ($user === null || $profile->subscription_ends_at === null) {
                $skipped++;

                continue;
            }

            $planSubscription = $this->resolveGraceEligiblePlanSubscription((int) $user->id);

            if ($planSubscription === null || $this->graceAlreadyGranted((int) $user->id, (int) $planSubscription->id)) {
                $skipped++;

                continue;
            }

            $expiryDate = $profile->subscription_ends_at->copy();
            $therapistName = $this->resolveTherapistName($user);

            try {
                $this->assignmentService->assignManualDays(new AssignManualDaysSubscriptionData(
                    therapistProfileId: (int) $profile->id,
                    therapistUserId: (int) $profile->user_id,
                    days: self::GRACE_DAYS,
                    notes: self::GRACE_NOTES,
                    isGrace: true,
                    source: AddValidityDaySource::AutoGrace,
                    subscriptionId: (int) $planSubscription->id,
                ));
            } catch (UniqueConstraintViolationException) {
                // A concurrent run granted this subscription between the check and the write.
                // assignManualDays runs in a transaction, so nothing from this attempt persisted.
                $skipped++;

                continue;
            }

            $messages = $this->buildGraceMessages($expiryDate, $therapistName);

            if (! $this->graceNotificationAlreadySentToday((int) $user->id)) {
                $this->notificationService->create(new CreateNotificationData(
                    type: SystemNotificationType::SUB_RENEWAL_GRACE,
                    toUserId: (int) $user->id,
                    fromUserId: $adminUserId,
                    title: $messages['therapist']['title'],
                    message: $messages['therapist']['message'],
                ));
            }

            if (! $this->adminGraceNotificationAlreadySentToday($adminUserId, $messages['admin']['message'])) {
                $this->notificationService->create(new CreateNotificationData(
                    type: SystemNotificationType::SUB_RENEWAL_GRACE,
                    toUserId: $adminUserId,
                    fromUserId: $adminUserId,
                    title: $messages['admin']['title'],
                    message: $messages['admin']['message'],
                ));
            }

            $processed++;
        }

        return ['processed' => $processed, 'skipped' => $skipped];
    }

    // -------------------------------------------------------------------------
    // WhatsApp: queue + send
    // -------------------------------------------------------------------------

    /**
     * @return array{skipped: bool, skip_reason: ?string, queued: int}
     */
    public function queueWhatsAppMessages(): array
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
                $this->recordWhatsAppDispatchFailure($delivery, $failure);
            }
        }

        return [
            'skipped' => false,
            'skip_reason' => null,
            'queued' => $queued,
        ];
    }

    public function sendWhatsAppIfStillDue(int $deliveryId): void
    {
        $claimed = SubscriptionExpiryWhatsAppDelivery::query()
            ->whereKey($deliveryId)
            ->where('status', SubscriptionExpiryWhatsAppDelivery::STATUS_QUEUED)
            ->update([
                'status' => SubscriptionExpiryWhatsAppDelivery::STATUS_PROCESSING,
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return;
        }

        $delivery = SubscriptionExpiryWhatsAppDelivery::query()
            ->with('therapistProfile.user')
            ->find($deliveryId);

        $profile = $delivery?->therapistProfile;
        $user = $profile?->user;
        $endsAt = $profile?->subscription_ends_at;
        $capturedEndsAt = $delivery?->captured_subscription_ends_at;
        $now = now();

        // Re-read the live profile end date. A grace extension or renewal after
        // queueing must skip — never send from the stale captured timestamp alone.

        if ($delivery === null
            || $profile === null
            || $user === null
            || $endsAt === null
            || $capturedEndsAt === null
            || $user->blocked_at !== null
            || ! $endsAt->equalTo($capturedEndsAt)
            || ! $endsAt->gt($now)
            || ! $endsAt->lt($now->copy()->addHours(24))
            || ! $endsAt->isTomorrow()) {
            $this->markWhatsAppStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED);

            return;
        }

        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            $this->markWhatsAppStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED);

            return;
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            $this->markWhatsAppStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED);
            $this->auditWhatsAppSkipBestEffort($user, $capturedEndsAt, $deliveryId, $phone);

            return;
        }

        $therapistName = $this->resolveTherapistName($user);

        // Past-tense expired notice. Twilio: {{1}} = therapist display name. Meta
        // subscription_expiry: {{1}} English half, {{2}} the same name for the Arabic half.
        try {
            $this->messageChannel->send(new MessageData(
                to: $phone,
                body: '',
                variables: ['1' => $therapistName],
                contentSid: trim((string) config('services.twilio.whatsapp_subscription_expiry_template')),
                therapistId: (int) $user->id,
                userId: (int) $user->id,
                template: new WhatsAppTemplateMessage(WhatsAppTemplate::SubscriptionExpiry, 'en', [$therapistName, $therapistName]),
                context: new MessageContext(MessageContext::USER, (int) $user->id),
            ));
        } catch (WhatsAppSendDeferred $deferred) {
            // Nothing went out: queued again so the delayed retry can claim it and re-check it is still due.
            $this->markWhatsAppStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_QUEUED);

            throw $deferred;
        }

        $this->markWhatsAppStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_SENT, sent: true);

        try {
            $this->auditLogService->log(
                'therapist.subscription_expiry_whatsapp_sent',
                $user,
                null,
                [],
                [
                    'subscription_ends_at' => $capturedEndsAt->toIso8601String(),
                    'channel' => 'whatsapp',
                    'template' => $this->whatsAppTemplateName(),
                    'phone_last4' => substr($phone, -4),
                ],
            );
        } catch (Throwable $auditFailure) {
            $this->logWhatsAppInfoBestEffort(
                'therapist.subscription_expiry_whatsapp_audit_failed',
                $deliveryId,
                $auditFailure,
            );
        }
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * The template the bound provider sends: the Meta name, or the Twilio Content Template name.
     */
    private function whatsAppTemplateName(): string
    {
        return WhatsAppProvider::isMeta()
            ? WhatsAppTemplate::SubscriptionExpiry->metaName()
            : 'theralink_subscription_expiry';
    }

    private function markPlanExpiredIfNeeded(User $user): void
    {
        $planId = Subscription::query()
            ->where('therapist_id', (int) $user->id)
            ->latest('id')
            ->value('plan_id');

        $latestPlanSubscription = $this->subscriptionRepository
            ->findLatestPlanSubscriptionForTherapist((int) $user->id);

        if ($latestPlanSubscription !== null
            && $latestPlanSubscription->status !== SubscriptionStatus::Expired) {
            $this->subscriptionRepository->markExpired($latestPlanSubscription);

            $this->auditLogService->log(
                'subscription.expired_by_scheduler',
                $latestPlanSubscription,
                null,
                [],
                [
                    'therapist_user_id' => (int) $user->id,
                    'plan_id' => $planId !== null ? (int) $planId : null,
                    'subscription_id' => (int) $latestPlanSubscription->id,
                ],
            );
        }

        Log::warning('Subscription: plan expired', [
            'therapist_user_id' => (int) $user->id,
            'plan_id' => $planId !== null ? (int) $planId : null,
        ]);
    }

    /**
     * @return array{
     *     therapist: array{title: string, message: string},
     *     admin: array{title: string, message: string}
     * }
     */
    private function buildExpiryWindowMessages(string $type, string $therapistName, string $expiryDate, Carbon $endsAt): array
    {
        if ($type === 'subscription_expiry_7d') {
            $daysUntilExpiry = SubscriptionExpiryNotificationWindow::daysUntilExpiry($endsAt);

            return [
                'therapist' => [
                    'title' => "Subscription Expiring in {$daysUntilExpiry} Days",
                    'message' => "Your subscription expires in {$daysUntilExpiry} days on {$expiryDate}.",
                ],
                'admin' => [
                    'title' => 'Therapist Should Renew Plan',
                    'message' => "{$therapistName} should renew their subscription plan — it expires in {$daysUntilExpiry} days on {$expiryDate}.",
                ],
            ];
        }

        return match ($type) {
            'subscription_expiry_1d' => [
                'therapist' => [
                    'title' => 'Subscription Expiring Tomorrow',
                    'message' => "Your subscription expires tomorrow ({$expiryDate}). Renew now to avoid losing access.",
                ],
                'admin' => [
                    'title' => 'Therapist Should Renew Plan',
                    'message' => "{$therapistName} should renew their subscription plan — it expires tomorrow ({$expiryDate}).",
                ],
            ],
            'subscription_expired' => [
                'therapist' => [
                    'title' => 'Subscription Expired',
                    'message' => "Your subscription expired on {$expiryDate}. Contact your administrator.",
                ],
                'admin' => [
                    'title' => 'Therapist Plan Expired',
                    'message' => "{$therapistName}'s subscription plan expired on {$expiryDate}. Follow up so they can renew.",
                ],
            ],
            default => throw new InvalidArgumentException("Unknown subscription notification type: {$type}"),
        };
    }

    private function createExpiryNotificationIfNotDuplicate(
        int $toUserId,
        string $type,
        int $fromUserId,
        string $title,
        string $message,
        bool $distinctByMessage = false,
    ): bool {
        $query = Notification::query()
            ->where('to_user_id', $toUserId)
            ->where('type', $type)
            ->where('created_at', '>=', today());

        if ($distinctByMessage) {
            $query->where('message', $message);
        }

        if ($query->exists()) {
            return false;
        }

        Notification::query()->create([
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'status' => 'unread',
        ]);

        return true;
    }

    /**
     * The therapist's latest plan subscription when it may receive auto grace: a paid plan
     * (not the free trial) that has not been cancelled. Null means no auto grace.
     */
    private function resolveGraceEligiblePlanSubscription(int $therapistUserId): ?Subscription
    {
        $subscription = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist($therapistUserId);

        if ($subscription === null
            || $subscription->plan === null
            || $subscription->plan->is_free_trial
            || $subscription->status === SubscriptionStatus::Cancelled) {
            return null;
        }

        return $subscription;
    }

    private function graceAlreadyGranted(int $therapistUserId, int $subscriptionId): bool
    {
        return AddValidityDay::query()
            ->where('therapist_id', $therapistUserId)
            ->where('source', AddValidityDaySource::AutoGrace->value)
            ->where('subscription_id', $subscriptionId)
            ->exists();
    }

    private function graceNotificationAlreadySentToday(int $therapistUserId): bool
    {
        return Notification::query()
            ->where('to_user_id', $therapistUserId)
            ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
            ->where('created_at', '>=', today())
            ->exists();
    }

    private function adminGraceNotificationAlreadySentToday(int $adminUserId, string $message): bool
    {
        return Notification::query()
            ->where('to_user_id', $adminUserId)
            ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
            ->where('message', $message)
            ->where('created_at', '>=', today())
            ->exists();
    }

    /**
     * @return array{
     *     therapist: array{title: string, message: string},
     *     admin: array{title: string, message: string}
     * }
     */
    private function buildGraceMessages(Carbon $endsAt, string $therapistName): array
    {
        $expiryDate = $endsAt->format('Y-m-d');

        if ($endsAt->isToday()) {
            return [
                'therapist' => [
                    'title' => 'Subscription Expiring Today',
                    'message' => "Your subscription expires today ({$expiryDate}). We added 3 grace days — please renew to keep access.",
                ],
                'admin' => [
                    'title' => 'Therapist Should Renew Plan',
                    'message' => "{$therapistName} should renew their subscription plan — it expires today ({$expiryDate}). 3 grace days were added automatically.",
                ],
            ];
        }

        return [
            'therapist' => [
                'title' => 'Subscription Expiring Tomorrow',
                'message' => "Your subscription expires tomorrow ({$expiryDate}). We added 3 grace days — please renew to keep access.",
            ],
            'admin' => [
                'title' => 'Therapist Should Renew Plan',
                'message' => "{$therapistName} should renew their subscription plan — it expires tomorrow ({$expiryDate}). 3 grace days were added automatically.",
            ],
        ];
    }

    private function resolveTherapistName(User $user): string
    {
        $name = trim(((string) $user->first_name).' '.((string) $user->last_name));

        return $name !== '' ? $name : 'Therapist';
    }

    private function recordWhatsAppDispatchFailure(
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

    private function markWhatsAppStatus(int $deliveryId, string $status, bool $sent = false): void
    {
        SubscriptionExpiryWhatsAppDelivery::query()
            ->whereKey($deliveryId)
            ->update([
                'status' => $status,
                'sent_at' => $sent ? now() : null,
                'failed_at' => $status === SubscriptionExpiryWhatsAppDelivery::STATUS_FAILED
                    ? now()
                    : null,
                'updated_at' => now(),
            ]);
    }

    private function auditWhatsAppSkipBestEffort(
        User $user,
        Carbon $capturedEndsAt,
        int $deliveryId,
        string $phone,
    ): void {
        try {
            $this->auditLogService->log(
                'therapist.subscription_expiry_whatsapp_skipped_reminders_disabled',
                $user,
                null,
                [],
                [
                    'delivery_id' => $deliveryId,
                    'subscription_ends_at' => $capturedEndsAt->toIso8601String(),
                    'channel' => 'whatsapp',
                    'template' => $this->whatsAppTemplateName(),
                    'phone_last4' => substr($phone, -4),
                ],
            );
        } catch (Throwable $auditFailure) {
            $this->logWhatsAppInfoBestEffort(
                'therapist.subscription_expiry_whatsapp_skip_audit_failed',
                $deliveryId,
                $auditFailure,
            );
        }
    }

    private function logWhatsAppInfoBestEffort(string $event, int $deliveryId, Throwable $failure): void
    {
        try {
            SystemErrorReporter::report($event, 'info', [
                'delivery_id' => $deliveryId,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ], $failure);
        } catch (Throwable) {
            // Logging must never escape the queued delivery boundary.
        }
    }
}
