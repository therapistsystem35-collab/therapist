<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;

/**
 * Refuses to boot production with online booking on and its settings unsafe or missing, so the
 * problem shows once, at deploy, with a clear message, instead of as an error on every booking page
 * (spec 15.4.4, decision 19) or as OTP codes sent to every country (spec 7.2 step 4 item 2).
 *
 * Checked only in production and only while BOOKING_ENABLED is on: a feature that is off never takes
 * the app down. The deploy and maintenance commands below still run, so the owner can fix the env,
 * cache the config, migrate and bring the site up again. Every other boot fails: web requests,
 * queue workers and the scheduler, which would otherwise fail on each booking job instead.
 */
final class BookingConfigGuard
{
    /**
     * Artisan commands that run whatever the booking settings, matched on the command name.
     */
    public const array DEPLOY_COMMANDS = [
        'about', 'list', 'help', 'env',
        'config:cache', 'config:clear', 'config:show',
        'cache:clear', 'optimize', 'optimize:clear', 'clear-compiled',
        'route:cache', 'route:clear', 'view:cache', 'view:clear', 'event:cache', 'event:clear',
        'migrate', 'migrate:status', 'migrate:rollback',
        'down', 'up',
        'key:generate', 'package:discover', 'storage:link', 'vendor:publish',
        'queue:restart',
    ];

    public static function check(Application $app): void
    {
        // The test code would let anyone book any phone: it never runs in production, booking on or off.
        if ($app->environment('production') && (bool) config('booking.test_otp')
            && ! ($app->runningInConsole() && $app->runningConsoleCommand(self::DEPLOY_COMMANDS))) {
            throw new RuntimeException('BOOKING_TEST_OTP=true is a local testing switch and is refused in production. Remove it from the env, then run php artisan config:cache.');
        }

        if (! $app->environment('production') || ! (bool) config('booking.enabled')) {
            return;
        }

        if ($app->runningInConsole() && $app->runningConsoleCommand(self::DEPLOY_COMMANDS)) {
            return;
        }

        $problems = self::problems();

        if ($problems !== []) {
            throw new RuntimeException('Online booking is on (BOOKING_ENABLED=true) but cannot run in production. '
                .implode(' ', $problems)
                .' Fix the env or set BOOKING_ENABLED=false, then run php artisan config:cache.');
        }
    }

    /**
     * What is wrong with the current booking settings, one sentence each. Empty when all is well.
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        $problems = [];

        $missing = array_keys(array_filter([
            'BOOKING_PHONE_HASH_KEY' => config('booking.phone_hash_key'),
            'BOOKING_MANAGE_TOKEN_KEY' => config('booking.manage_token_key'),
            'BOOKING_IP_HASH_KEY' => config('booking.ip_hash_key'),
            'BOOKING_CODE_HASH_KEY' => config('booking.code_hash_key'),
        ], static fn (mixed $value): bool => trim((string) $value) === ''));

        if ($missing !== []) {
            $problems[] = 'Missing secret: '.implode(', ', $missing).'.';
        }

        if ((bool) config('booking.otp_enabled') && config('booking.allowed_country_codes') === '*') {
            $problems[] = "BOOKING_OTP_ENABLED=true needs a country list in BOOKING_ALLOWED_COUNTRIES (for example LB): with '*' a code can be sent to any number in the world.";
        }

        return $problems;
    }
}
