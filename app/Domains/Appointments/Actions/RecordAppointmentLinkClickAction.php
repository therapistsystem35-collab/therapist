<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Interface\Repositories\IAppointmentLinkClickRepository;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use Carbon\CarbonImmutable;

/**
 * Someone opened a map or contact link from a WhatsApp appointment message. One row per open; a
 * reopen of the same link from the same IP within whatsapp_reminder_log.click_fold_seconds (the
 * page's language switch, a reload) counts once. The IP is kept only as an HMAC. Best effort: the
 * patient's page never waits on it.
 */
final class RecordAppointmentLinkClickAction
{
    /** Link preview fetchers and crawlers, so the admin can tell them from a person. */
    private const string BOT_PATTERN = '/bot|crawl|spider|preview|facebookexternalhit|whatsapp\/|telegrambot|slackbot|curl|wget|python|headless/i';

    public function __construct(private readonly IAppointmentLinkClickRepository $clicks) {}

    public function execute(int $appointmentId, AppointmentLinkPurpose $purpose, ?string $ip, ?string $userAgent): void
    {
        ReminderMessageLogGuard::attempt('link_click', function () use ($appointmentId, $purpose, $ip, $userAgent): void {
            $now = CarbonImmutable::now();
            $ipHash = $ip !== null && $ip !== '' ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
            $since = $now->subSeconds(max(0, (int) config('whatsapp_reminder_log.click_fold_seconds')));

            if ($this->clicks->openedSince($appointmentId, $purpose, $ipHash, $since)) {
                return;
            }

            $this->clicks->record($appointmentId, $purpose, $ipHash, self::userAgentClass($userAgent), $now);
        });
    }

    public static function userAgentClass(?string $userAgent): ?string
    {
        $agent = trim((string) $userAgent);

        return match (true) {
            $agent === '' => null,
            preg_match(self::BOT_PATTERN, $agent) === 1 => 'bot',
            preg_match('/mobile|android|iphone|ipad/i', $agent) === 1 => 'mobile',
            default => 'desktop',
        };
    }
}
