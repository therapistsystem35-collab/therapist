<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;

/*
|--------------------------------------------------------------------------
| The booking screen a response shows (Track A)
|--------------------------------------------------------------------------
|
| A booking URL answers a browser with the React host document (the screen's
| JSON embedded as spa.booking) and a JSON client with that JSON. These read the
| screen from either, so a test can follow the flow like a browser and assert on
| what the screen carries. How the screen draws it is the React screen tests'
| job (resources/js/spa/lib/booking/*.test.ts).
|
*/

if (! function_exists('bookingScreen')) {
    /**
     * @return array{screen: string, locale: string, dir: string, props: array<string, mixed>}
     */
    function bookingScreen(TestResponse $response): array
    {
        $json = $response->headers->get('Content-Type') === 'application/json'
            ? $response->json()
            : (spaDocumentBootstrap($response)['spa']['booking'] ?? null);

        expect($json)->toBeArray('The response carries no booking screen.');

        /** @var array{screen: string, locale: string, dir: string, props: array<string, mixed>} $json */
        return $json;
    }

    /**
     * @return array<string, mixed>
     */
    function bookingProps(TestResponse $response): array
    {
        return bookingScreen($response)['props'];
    }

    /** The screen's data as one string, for "the page shows this value" checks. */
    function bookingScreenText(TestResponse $response): string
    {
        return (string) json_encode(bookingProps($response), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The response is this booking screen, and carries each value.
     */
    function assertBookingScreen(TestResponse $response, string $screen, string ...$values): TestResponse
    {
        expect(bookingScreen($response)['screen'])->toBe($screen);

        $text = bookingScreenText($response);
        foreach ($values as $value) {
            expect($text)->toContain($value);
        }

        return $response;
    }

    /**
     * The screen does not carry any of these values.
     */
    function assertBookingScreenLacks(TestResponse $response, string ...$values): TestResponse
    {
        $text = bookingScreenText($response);
        foreach ($values as $value) {
            expect($text)->not->toContain($value);
        }

        return $response;
    }

    /**
     * What a manage screen says and links to, worked out from its payload by the same rules
     * ManageScreen.tsx draws it with (that the page draws it so: resources/js/spa/lib/booking/manage.test.ts).
     * Lets a test keep asserting the patient's words for a state.
     */
    function bookingManageText(TestResponse $response): string
    {
        $screen = bookingScreen($response);
        $locale = app()->getLocale();
        app()->setLocale($screen['locale']);

        try {
            return bookingManageLines($screen);
        } finally {
            app()->setLocale($locale);
        }
    }

    /**
     * @param  array{screen: string, props: array<string, mixed>}  $screen
     */
    function bookingManageLines(array $screen): string
    {
        $props = $screen['props'];
        $lines = [];

        $summary = static function (array $summary) use (&$lines): void {
            $lines[] = (string) ($summary['therapist'] ?? '');
            $lines[] = (string) ($summary['date']['day_with_year'] ?? '');
            $lines[] = (string) ($summary['timeLabel'] ?? $summary['time'] ?? '');
            $lines[] = (string) ($summary['zone'] ?? '');
            if (($summary['duration'] ?? 0) > 0) {
                $lines[] = __('booking.minutes', ['count' => $summary['duration']]);
            }
            $lines[] = (string) ($summary['location']['name'] ?? '');
            $lines[] = (string) ($summary['location']['address'] ?? '');
            $lines[] = (string) ($summary['directions'] ?? '');
        };

        switch ($screen['screen']) {
            case 'manage-gone':
                return __('booking.manage.gone_title')."\n".__('booking.manage.gone_lead');
            case 'manage-limited':
                return __('booking.notice.rate_limited_slots_title')."\n".__('booking.notice.rate_limited_slots_lead');
            case 'manage-confirm':
                $kind = (string) ($props['kind'] ?? 'request');
                $lines = [__('booking.manage.confirm_title_'.$kind), __('booking.manage.confirm_lead_'.$kind), __('booking.manage.confirm_yes'), __('booking.manage.confirm_no')];
                $summary($props['summary'] ?? []);

                return implode("\n", array_filter($lines));
        }

        $flags = $props['screen'];
        $state = $props['view']['state'];
        $notices = [
            'request' => 'notice_request_cancelled',
            'appointment' => 'notice_appointment_cancelled',
            'appointment_already' => 'notice_appointment_already_cancelled',
            'clinic_cancelled' => 'notice_clinic_cancelled',
            'not_allowed' => 'notice_not_allowed',
        ];

        $lines[] = __('booking.manage.title');
        if (isset($notices[$props['notice'] ?? ''])) {
            $lines[] = __('booking.manage.'.$notices[$props['notice']]);
        }
        $lines[] = __('booking.manage.status_'.$state);
        $lines[] = __('booking.manage.lead_'.$state);
        if ($props['showDetails']) {
            $summary($props['summary']);
        }
        if (! empty($props['calendarUrls']['google'])) {
            $lines[] = __('booking.calendar.google');
            $lines[] = $props['calendarUrls']['google'];
        }
        if (! empty($props['clinicLinks']['call'])) {
            $lines[] = __('booking.call_clinic').' '.$props['clinicPhone'];
            $lines[] = $props['clinicLinks']['call'];
            if (! empty($props['clinicLinks']['whatsApp'])) {
                $lines[] = __('booking.whatsapp_clinic');
                $lines[] = $props['clinicLinks']['whatsApp'];
            }
        }
        if ($flags['keepLink']) {
            $lines[] = __('booking.done.copy_link');
            $lines[] = $props['manageUrl'];
        }
        if ($flags['cancelRequest']) {
            $lines[] = __('booking.manage.cancel_request');
        }
        if ($flags['cancelAppointment']) {
            $lines[] = __('booking.manage.cancel_appointment');
        } elseif ($flags['insideCutoff']) {
            $lines[] = __('booking.manage.inside_cutoff', ['hours' => $props['view']['cutoffHours']]);
        }
        if ($flags['bookAgain'] && ! empty($props['bookUrl'])) {
            $lines[] = __('booking.manage.book_again');
            $lines[] = url($props['bookUrl']);
        }

        return implode("\n", array_filter($lines, static fn (string $line): bool => $line !== ''));
    }

    /**
     * The actions a manage page offers, by name, sorted: the data-action names ManageScreen.tsx sets, plus
     * "contact" (Call and WhatsApp) and "keep-link" (Copy and Share).
     *
     * @return list<string>
     */
    function bookingManageActions(TestResponse $response): array
    {
        $props = bookingProps($response);
        $flags = $props['screen'];
        $actions = [];

        if (! empty($props['calendarUrls']['google'])) {
            $actions[] = 'add-to-calendar';
        }
        if ($flags['cancelRequest']) {
            $actions[] = 'cancel-request';
        }
        if ($flags['cancelAppointment']) {
            $actions[] = 'cancel-appointment';
        } elseif ($flags['insideCutoff']) {
            $actions[] = 'inside-cutoff';
        }
        if ($flags['bookAgain'] && ! empty($props['bookUrl'])) {
            $actions[] = 'book-again';
        }
        if ($flags['keepLink']) {
            $actions[] = 'keep-link';
        }
        if (! empty($props['clinicLinks']['call'])) {
            $actions[] = 'contact';
        }

        sort($actions);

        return $actions;
    }

    /**
     * What any booking screen says and links to, chrome included, worked out from its payload by the rules
     * the React screens draw it with (pages/booking/screens/*.tsx; drawn so: lib/booking/*.test.ts).
     */
    function bookingPageText(TestResponse $response): string
    {
        $screen = bookingScreen($response);
        $locale = app()->getLocale();
        app()->setLocale($screen['locale']);

        try {
            return implode("\n", array_filter(
                [...bookingChromeLines($screen), ...bookingScreenLines($screen)],
                static fn (mixed $line): bool => is_string($line) && $line !== '',
            ));
        } finally {
            app()->setLocale($locale);
        }
    }

    /**
     * BookingShell: the name, the header line, the footer.
     *
     * @param  array{screen: string, props: array<string, mixed>}  $screen
     * @return list<mixed>
     */
    function bookingChromeLines(array $screen): array
    {
        $props = $screen['props'];
        $header = $props['header'] ?? [];
        $therapist = $props['therapist'] ?? null;
        $lines = [
            __('site.nav.logo_alt'), __('site.nav.locale_en'), __('site.nav.locale_ar'), __('booking.online_booking'),
            is_array($therapist) ? ($props['therapistName'] ?? $therapist['name']) : __('booking.brand'),
        ];

        if (($header['mode'] ?? '') === 'chosen' && ! empty($header['location'])) {
            $lines[] = $header['location']['name'];
            if (! empty($header['changeUrl'])) {
                $lines[] = __('booking.time.change_location');
                $lines[] = $header['changeUrl'];
            }
        } elseif (($header['mode'] ?? '') === 'auto' && empty($header['location']) && ($header['locationCount'] ?? 0) > 1) {
            $lines[] = __('booking.landing.locations_count', ['count' => $header['locationCount']]);
        }

        if (($header['mode'] ?? '') === 'auto' && ! empty($header['location'])) {
            $lines[] = $header['location']['name'];
            $lines[] = $header['location']['address'];
            if (! empty($header['directions'])) {
                $lines[] = __('booking.get_directions');
                $lines[] = $header['directions'];
            }
        }

        $lines[] = __('booking.terms');
        $lines[] = __('booking.privacy');
        $lines[] = __('booking.powered_by');

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<mixed>
     */
    function bookingContactLines(array $props, bool $withLinks = true): array
    {
        if (empty($props['clinicLinks']['call'])) {
            return [];
        }

        return [
            __('booking.call_clinic'), $props['clinicPhone'], $withLinks ? $props['clinicLinks']['call'] : '',
            ...(! empty($props['clinicLinks']['whatsApp']) ? [__('booking.whatsapp_clinic'), $withLinks ? $props['clinicLinks']['whatsApp'] : ''] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<mixed>
     */
    function bookingSummaryLines(array $summary, bool $showType = true): array
    {
        $time = $summary['timeLabel'] ?? $summary['time'] ?? null;

        return [
            $summary['therapist'] ?? '',
            $summary['date']['day_with_year'] ?? '',
            $time !== null ? (! empty($summary['zone']) ? "{$time} ({$summary['zone']})" : $time) : '',
            ($summary['duration'] ?? 0) > 0 ? __('booking.minutes', ['count' => $summary['duration']]) : '',
            $summary['location']['name'] ?? '',
            $summary['location']['address'] ?? '',
            ! empty($summary['directions']) ? __('booking.get_directions') : '',
            $summary['directions'] ?? '',
            $summary['patient'] ?? '',
            ! empty($summary['type']) && $showType ? __($summary['type'] === 'returning' ? 'booking.review.type_returning' : 'booking.review.type_new') : '',
        ];
    }

    /**
     * @param  array{screen: string, props: array<string, mixed>}  $screen
     * @return list<mixed>
     */
    function bookingScreenLines(array $screen): array
    {
        $p = $screen['props'];
        $progress = static fn (): array => isset($p['progress'])
            ? [__('booking.back'), __('booking.step_of', ['current' => $p['progress']['step'], 'total' => $p['progress']['total']]), $p['progress']['back']]
            : [];
        $errors = static function () use ($p): array {
            $lines = [];
            foreach ($p['errors'] ?? [] as $messages) {
                array_push($lines, ...$messages);
            }
            $lines[] = $p['bookingNotice'] ?? '';

            return $lines;
        };
        $session = static fn (int $minutes, string $zone): array => [
            __('booking.time.session', ['minutes' => __('booking.minutes', ['count' => $minutes])]),
            __('booking.zone_hint', ['zone' => $zone]),
        ];

        switch ($screen['screen']) {
            case 'landing':
                if (($p['locationCount'] ?? 0) === 0) {
                    return [...$errors(), __('booking.landing.no_locations'), __('booking.landing.no_locations_next'), ...bookingContactLines($p)];
                }
                $next = static fn (string $type): string => ($p['typeNext'][$type] ?? null) !== null
                    ? __('booking.landing.card_next', ['when' => $p['typeNext'][$type]])
                    : __('booking.location.none');

                return [
                    ...$errors(), __('booking.landing.who'), __('booking.landing.lead'), $p['nextAvailable'] ?? '',
                    __('booking.landing.new'), __('booking.landing.new_hint'), $p['newPaused'] ? __('booking.notice.link_paused_title') : $next('new'),
                    __('booking.landing.returning'), __('booking.landing.returning_hint'), $next('returning'),
                    ...($p['newPaused'] ? [__('booking.notice.link_paused_lead'), ...bookingContactLines($p)] : []),
                ];

            case 'location':
                $lines = [...$progress(), __('booking.location.title'), ...$errors()];
                foreach ($p['rows'] as $row) {
                    $place = $row['location'];
                    $directions = $p['directions'][$place['id']] ?? null;
                    array_push(
                        $lines,
                        $place['name'],
                        (string) ($p['soonestId'] ?? '') === (string) $place['id'] ? __('booking.location.soonest') : '',
                        $place['address'],
                        $row['nextDate'] !== null ? __('booking.location.next_available', ['when' => $row['nextText']]) : __('booking.location.none'),
                        $directions !== null ? __('booking.get_directions') : '',
                        $directions !== null ? __('booking.get_directions_to', ['name' => $place['name']]) : '',
                        $directions ?? '',
                    );
                }

                return $lines;

            case 'time':
            case 'times':
                $lines = [...$progress(), __('booking.time.title'), ...$errors(), $p['notice'] ?? ''];
                if (! $p['hasAny']) {
                    return [...$lines, __('booking.time.no_days'), __('booking.time.no_days_next'), ...bookingContactLines($p)];
                }
                $calendar = $p['calendar'];
                array_push($lines, __('booking.time.choose_date'), __('booking.time.prev_month'), __('booking.time.next_month'), __('booking.time.keys_hint'), $calendar['label'], ...$calendar['weekdays']);
                foreach ($calendar['weeks'] as $week) {
                    foreach ($week as $day) {
                        if ($day['inMonth'] && $day['open']) {
                            $lines[] = $day['label'];
                        }
                    }
                }
                array_push($lines, __('booking.time.legend_open'), $calendar['hasBeyond'] ? __('booking.time.legend_beyond') : '', __('booking.time.legend_today'));
                $lines[] = $p['dateCarbon'] ? __('booking.time.available_on', ['date' => $p['dateCarbon']['day']]) : __('booking.time.available_title');
                if ($p['dateCarbon']) {
                    array_push($lines, ...$session($p['duration'], $p['zoneLabel']));
                }
                $slots = array_merge(...array_values(array_map(static fn ($group): array => (array) $group, $p['grouped'] ?: [[]])));
                if ($slots === []) {
                    $lines[] = $p['dateCarbon'] ? __('booking.time.no_slots') : __('booking.time.no_slots_month');
                    if (! empty($p['nextDate'])) {
                        $lines[] = __('booking.time.next_day', ['date' => $p['nextDate']['carbon']['day']]);
                    }

                    return $lines;
                }
                foreach (['morning', 'afternoon', 'evening'] as $part) {
                    if (! empty($p['grouped'][$part])) {
                        $lines[] = __('booking.time.'.$part);
                        array_push($lines, ...array_column($p['grouped'][$part], 'label'));
                    }
                }
                $lines[] = __('booking.continue');

                return $lines;

            case 'details':
                $returning = (bool) $p['returning'];
                $lines = [
                    ...$progress(), __($returning ? 'booking.details.title_returning' : 'booking.details.title_new'),
                    __($returning ? 'booking.details.lead_returning' : 'booking.details.lead_new'), ...$errors(),
                ];
                if ($returning && ($p['noMatch'] || $p['locked'])) {
                    array_push($lines, __('booking.details.no_match'), __($p['locked'] ? 'booking.details.locked' : 'booking.details.no_match_next'));
                    if (! $p['locked']) {
                        $lines[] = __('booking.details.try_again');
                    }
                    $lines[] = __('booking.details.continue_new');
                }
                if (! ($returning && $p['locked'])) {
                    if (! $returning) {
                        array_push($lines, __('booking.details.name_label'), __('booking.details.name_hint'));
                    }
                    $lines[] = __('booking.details.phone_label');
                    if ($returning) {
                        array_push($lines, __('booking.details.file_label'), __('booking.details.file_hint'));
                    } elseif ($p['otp']) {
                        $lines[] = __('booking.details.code_note');
                    }
                    $lines[] = $p['otp'] && ! $returning ? __('booking.details.send_code') : __('booking.continue');
                }
                if ($returning && ! empty($p['clinicLinks']['call'])) {
                    array_push($lines, __('booking.details.no_file'), $p['clinicPhone'], $p['clinicLinks']['call']);
                }

                return $lines;

            case 'code':
                return [
                    ...$progress(), __('booking.code.title'), __('booking.code.sent_generic'), ...$errors(),
                    __('booking.code.label'), __('booking.code.verify'),
                    ($p['cooldown'] ?? 0) > 0 ? __('booking.code.resend_in', ['time' => sprintf('%d:%02d', intdiv($p['cooldown'], 60), $p['cooldown'] % 60)]) : __('booking.code.resend'),
                    ...(! empty($p['clinicLinks']['call']) ? [__('booking.code.not_received'), $p['clinicPhone'], $p['clinicLinks']['call']] : []),
                ];

            case 'review':
                return [
                    ...$progress(), __('booking.review.title'), ...$errors(),
                    ...bookingSummaryLines($p['summary'], false),
                    ...array_map(static fn (?string $url): string => $url !== null ? __('booking.review.change') : '', array_values($p['changeLinks'])),
                    ...array_values(array_filter($p['changeLinks'])),
                    $p['cutoffHours'] > 0 ? __('booking.review.policy', ['hours' => $p['cutoffHours']]) : __('booking.review.policy_zero'),
                    __('booking.review.consent'),
                    __(($p['summary']['type'] ?? '') === 'returning' ? 'booking.review.submit_returning' : 'booking.review.submit_new'),
                ];

            case 'done':
                $confirmed = ($p['result']['status'] ?? '') === 'confirmed';

                return [
                    __($confirmed ? 'booking.done.confirmed_title' : 'booking.done.pending_title'),
                    __($confirmed ? 'booking.done.confirmed_lead' : 'booking.done.pending_lead'),
                    ...bookingSummaryLines($p['summary']),
                    ...(! empty($p['calendarUrls']['google']) ? [__('booking.calendar.google'), $p['calendarUrls']['google']] : []),
                    ...(! empty($p['manageUrl']) ? [__('booking.done.save_link'), __('booking.done.manage_button'), __('booking.done.copy_link'), $p['manageUrl'], __('booking.done.copy_hint'), __('booking.done.manage_note')] : []),
                    ...(! empty($p['clinicPhone']) ? bookingContactLines($p) : []),
                    __('booking.done.another'),
                ];

            case 'taken':
                $lines = [__('booking.taken.title'), count($p['slots']) > 0 ? __('booking.taken.lead') : __('booking.taken.none')];
                if (count($p['slots']) > 0) {
                    array_push($lines, ...$session($p['duration'], $p['zoneLabel']));
                    foreach ($p['slots'] as $slot) {
                        array_push($lines, $p['slotDays'][$slot['date']] ?? $slot['date'], $slot['label']);
                    }
                    $lines[] = __('booking.continue');
                } else {
                    array_push($lines, ...bookingContactLines($p));
                }
                $lines[] = __('booking.taken.pick_other_day');

                return $lines;

            case 'closed':
                return [__('booking.closed.title'), __('booking.closed.lead'), ...bookingContactLines($p)];

            case 'inactive':
                return [__('booking.inactive.title'), __('booking.inactive.lead')];

            case 'notice':
                $kind = (string) $p['kind'];

                return [
                    __('booking.notice.'.$kind.'_title'), __('booking.notice.'.$kind.'_lead', is_array($p['replace'] ?? null) ? $p['replace'] : []),
                    ...bookingContactLines($p), __('booking.notice.back_to_start'),
                ];
        }

        return explode("\n", bookingManageLines($screen));
    }

    TestResponse::macro('assertBookingSee', function (string ...$values): TestResponse {
        /** @var TestResponse $this */
        $text = bookingPageText($this);
        foreach ($values as $value) {
            expect($text)->toContain($value);
        }

        return $this;
    });

    TestResponse::macro('assertBookingDontSee', function (string ...$values): TestResponse {
        /** @var TestResponse $this */
        $text = bookingPageText($this);
        foreach ($values as $value) {
            expect($text)->not->toContain($value);
        }

        return $this;
    });

    TestResponse::macro('assertManageSee', function (string ...$values): TestResponse {
        /** @var TestResponse $this */
        $text = bookingManageText($this);
        foreach ($values as $value) {
            expect($text)->toContain($value);
        }

        return $this;
    });

    TestResponse::macro('assertManageDontSee', function (string ...$values): TestResponse {
        /** @var TestResponse $this */
        $text = bookingManageText($this);
        foreach ($values as $value) {
            expect($text)->not->toContain($value);
        }

        return $this;
    });
}
