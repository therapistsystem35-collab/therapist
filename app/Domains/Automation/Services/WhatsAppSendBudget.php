<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Domains\Automation\DTO\WhatsAppSendDecision;
use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Interface\Repositories\IWhatsAppRecipientWindow;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Settings\Services\AdminSettingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The one budget every outbound WhatsApp message draws from (config/whatsapp.php):
 *
 *  - global per second, minute and hour windows; standard sends leave the urgent reserve free
 *  - a cooldown after Meta throttles the sender, for standard sends
 *  - per number, standard only: one message per gap, and a daily cap
 *  - unique numbers in the last 24 hours against Meta's messaging limit: an admin alert at the
 *    alert percent, and at the pause percent standard sends to a number not already counted wait
 *
 * acquire() checks every rule first and counts the send only when all pass, so a deferred send
 * uses up nothing. Two workers can both pass a check before either counts, so a window may run
 * over by the number of workers; Meta's own limits sit far above these caps.
 */
final class WhatsAppSendBudget
{
    private const string COOLDOWN_KEY = 'whatsapp:send:cooldown';

    private const int DAY_SECONDS = 86_400;

    /** @var array<string, array{0: string, 1: int, 2: WhatsAppDeferralReason}> */
    private const array WINDOWS = [
        'whatsapp:send:second' => ['per_second', 1, WhatsAppDeferralReason::WindowSecond],
        'whatsapp:send:minute' => ['per_minute', 60, WhatsAppDeferralReason::WindowMinute],
        'whatsapp:send:hour' => ['per_hour', 3600, WhatsAppDeferralReason::WindowHour],
    ];

    public function __construct(
        private readonly IWhatsAppRecipientWindow $recipients,
        private readonly AdminSettingService $adminSettingService,
        private readonly WhatsAppAdminAlertService $alerts,
    ) {}

    /**
     * @param  string|null  $recipientHash  null skips the per-number rules and the 24 hour count
     *                                      (an auto-reply, which Meta does not count)
     */
    public function acquire(WhatsAppSendClass $class, ?string $recipientHash): WhatsAppSendDecision
    {
        $standard = $class === WhatsAppSendClass::Standard;

        if ($standard && ($cooldown = $this->cooldownSecondsLeft()) > 0) {
            return WhatsAppSendDecision::defer(WhatsAppDeferralReason::Cooldown, $cooldown);
        }

        foreach (self::WINDOWS as $key => [$configKey, , $reason]) {
            if (RateLimiter::tooManyAttempts($key, $this->windowLimit($configKey, $standard))) {
                return WhatsAppSendDecision::defer($reason, RateLimiter::availableIn($key));
            }
        }

        if ($standard && $recipientHash !== null) {
            $gapKey = $this->recipientKey($recipientHash, 'gap');
            $dayKey = $this->recipientKey($recipientHash, 'day');

            if (RateLimiter::tooManyAttempts($gapKey, 1)) {
                return WhatsAppSendDecision::defer(WhatsAppDeferralReason::RecipientGap, RateLimiter::availableIn($gapKey));
            }

            if (RateLimiter::tooManyAttempts($dayKey, max(1, (int) config('whatsapp.recipient.daily_cap')))) {
                return WhatsAppSendDecision::defer(WhatsAppDeferralReason::RecipientDaily, RateLimiter::availableIn($dayKey));
            }
        }

        if ($recipientHash !== null && ($paused = $this->recipientLimitDecision($recipientHash, $standard)) !== null) {
            return $paused;
        }

        foreach (self::WINDOWS as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }

        if ($standard && $recipientHash !== null) {
            RateLimiter::hit($this->recipientKey($recipientHash, 'gap'), max(1, (int) config('whatsapp.recipient.min_gap_seconds')));
            RateLimiter::hit($this->recipientKey($recipientHash, 'day'), self::DAY_SECONDS);
        }

        return WhatsAppSendDecision::allow();
    }

    /**
     * Holds standard sends for the given seconds. Never shortens a cooldown already running.
     */
    public function coolDown(int $seconds): void
    {
        $until = now()->addSeconds(max(1, $seconds))->getTimestamp();

        if ((int) Cache::get(self::COOLDOWN_KEY, 0) >= $until) {
            return;
        }

        Cache::put(self::COOLDOWN_KEY, $until, max(1, $seconds));
    }

    /**
     * The lower of config and the limit Meta last reported.
     */
    public function dailyRecipientLimit(): int
    {
        $configured = max(1, (int) config('whatsapp.daily_recipient_limit'));
        $reported = $this->adminSettingService->whatsAppMessagingLimit();

        return $reported !== null && $reported > 0 ? min($configured, $reported) : $configured;
    }

    private function recipientLimitDecision(string $recipientHash, bool $standard): ?WhatsAppSendDecision
    {
        $limit = $this->dailyRecipientLimit();
        $count = $this->recipients->count();
        $details = ['count' => $count, 'limit' => $limit];

        if ($count * 100 >= $limit * (int) config('whatsapp.alert_percent')) {
            $this->alerts->raise(SystemNotificationType::WHATSAPP_RECIPIENTS_80, $details, 'recipients_80');
        }

        if ($count * 100 < $limit * (int) config('whatsapp.pause_percent')) {
            return null;
        }

        $this->alerts->raise(SystemNotificationType::WHATSAPP_RECIPIENTS_95, $details, 'recipients_95');

        // A number already counted in the window does not use more of Meta's limit.
        if (! $standard || $this->recipients->contains($recipientHash)) {
            return null;
        }

        return WhatsAppSendDecision::defer(WhatsAppDeferralReason::RecipientsPause, $this->pauseRetrySeconds());
    }

    private function pauseRetrySeconds(): int
    {
        $recheck = max(1, (int) config('whatsapp.pause_recheck_seconds'));
        $oldest = $this->recipients->oldestAt();

        if ($oldest === null) {
            return $recheck;
        }

        return min($recheck, max(1, (int) now()->diffInSeconds($oldest->addDay(), false)));
    }

    private function windowLimit(string $configKey, bool $standard): int
    {
        $limit = max(1, (int) config('whatsapp.limits.'.$configKey));

        if (! $standard) {
            return $limit;
        }

        $reserve = min(99, max(0, (int) config('whatsapp.limits.urgent_reserve_percent')));

        return max(1, intdiv($limit * (100 - $reserve), 100));
    }

    private function cooldownSecondsLeft(): int
    {
        return max(0, (int) Cache::get(self::COOLDOWN_KEY, 0) - now()->getTimestamp());
    }

    private function recipientKey(string $recipientHash, string $rule): string
    {
        return 'whatsapp:send:recipient:'.$rule.':'.$recipientHash;
    }
}
