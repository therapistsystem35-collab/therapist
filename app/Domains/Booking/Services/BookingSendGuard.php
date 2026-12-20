<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Services\WhatsAppAdminAlertService;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Booking\DTO\BookingSendDecision;
use App\Domains\Booking\Interface\Services\IBookingSendGuard;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Counts live in the cache (Redis in production): sent times per number for the last hour, a count per therapist
 * and day, and a one second window for the send rate. Only booking templates are counted. Nothing here
 * touches the verification code job.
 */
final class BookingSendGuard implements IBookingSendGuard
{
    private const string RATE_KEY = 'booking:whatsapp:second';

    private const int HOUR = 3600;

    public function __construct(
        private readonly WhatsAppRecipientHash $hash,
        private readonly IOutboundMessageRepository $log,
        private readonly WhatsAppAdminAlertService $alerts,
    ) {}

    public function decide(BookingRequest $request, string $phone, CarbonImmutable $deadline): BookingSendDecision
    {
        if ($request->whatsapp_blocked_at !== null) {
            return BookingSendDecision::suppress(BookingSendDecision::SUPPRESSED_PERMANENT_FAILURE);
        }

        $now = CarbonImmutable::now();
        $hold = $this->phoneHold($phone, $now) ?? $this->therapistHold($request, $now);

        if ($hold !== null) {
            return $now->addSeconds($hold->retryAfterSeconds)->gt($deadline)
                ? BookingSendDecision::suppress(BookingSendDecision::SUPPRESSED_HOLD_EXPIRED)
                : $hold;
        }

        // The rate is counted only for a message that passed every other rule. The sync queue (local, tests) cannot
        // delay a job, so it has no send rate.
        if (config('queue.default') === 'sync') {
            return BookingSendDecision::send();
        }

        $perSecond = max(1, (int) config('booking.whatsapp_booking_per_second'));

        if (RateLimiter::tooManyAttempts(self::RATE_KEY, $perSecond)) {
            return BookingSendDecision::hold(BookingSendDecision::HELD_RATE, RateLimiter::availableIn(self::RATE_KEY));
        }

        RateLimiter::hit(self::RATE_KEY, 1);

        return BookingSendDecision::send();
    }

    public function recordSent(BookingRequest $request, string $phone): void
    {
        $now = CarbonImmutable::now();
        $key = $this->phoneKey($phone);

        if ($key !== null) {
            Cache::lock($key.':lock', 5)->block(3, function () use ($key, $now): void {
                Cache::put($key, [...$this->phoneTimes($key, $now), $now->getTimestamp()], self::HOUR + 60);
            });
        }

        $dayKey = $this->dayKey((int) $request->therapist_id, $now);
        Cache::add($dayKey, 0, 90_000);
        Cache::increment($dayKey);
    }

    public function blockPhone(BookingRequest $request, ?string $code): void
    {
        $request->forceFill(['whatsapp_blocked_at' => now(), 'whatsapp_block_code' => $code !== null ? mb_substr($code, 0, 32) : null])->save();
    }

    public function logNotSent(BookingRequest $request, string $templateKey, string $reason, string $phone): void
    {
        // A held message comes back to the queue many times; one row says it.
        if (! Cache::add('booking:whatsapp:logged:'.$request->id.':'.$templateKey.':'.$reason, true, 86_400)) {
            return;
        }

        $this->log->recordNotSent(
            $templateKey,
            (int) $request->therapist_id,
            $reason,
            new MessageContext(MessageContext::BOOKING_REQUEST, (int) $request->id),
            $this->hash->of($phone),
        );
    }

    private function phoneHold(string $phone, CarbonImmutable $now): ?BookingSendDecision
    {
        $key = $this->phoneKey($phone);

        if ($key === null) {
            return null;
        }

        $times = $this->phoneTimes($key, $now);

        if (count($times) < max(1, (int) config('booking.whatsapp_template_per_phone_per_hour'))) {
            return null;
        }

        // The window opens when the oldest counted send is an hour old.
        return BookingSendDecision::hold(BookingSendDecision::HELD_PHONE_CAP, $times[0] + self::HOUR - $now->getTimestamp() + 1);
    }

    private function therapistHold(BookingRequest $request, CarbonImmutable $now): ?BookingSendDecision
    {
        $cap = max(1, (int) config('booking.whatsapp_booking_per_therapist_per_day'));

        if ((int) Cache::get($this->dayKey((int) $request->therapist_id, $now), 0) < $cap) {
            return null;
        }

        $this->alerts->raise(
            SystemNotificationType::WHATSAPP_ACCOUNT_UPDATE,
            ['event' => 'booking daily limit reached for therapist #'.$request->therapist_id],
            'booking_therapist_cap:'.$request->therapist_id.':'.$this->day($now),
        );

        return BookingSendDecision::hold(BookingSendDecision::HELD_THERAPIST_CAP, $now->setTimezone((string) config('app.timezone'))->addDay()->startOfDay()->getTimestamp() - $now->getTimestamp() + 1);
    }

    /** @return list<int> the sent times of the last hour, oldest first */
    private function phoneTimes(string $key, CarbonImmutable $now): array
    {
        $since = $now->getTimestamp() - self::HOUR;

        return array_values(array_filter((array) Cache::get($key, []), static fn (int $at): bool => $at > $since));
    }

    private function phoneKey(string $phone): ?string
    {
        $hash = $this->hash->of($phone);

        return $hash !== null ? 'booking:whatsapp:phone:'.$hash : null;
    }

    private function dayKey(int $therapistId, CarbonImmutable $now): string
    {
        return 'booking:whatsapp:day:'.$therapistId.':'.$this->day($now);
    }

    private function day(CarbonImmutable $now): string
    {
        return $now->setTimezone((string) config('app.timezone'))->toDateString();
    }
}
