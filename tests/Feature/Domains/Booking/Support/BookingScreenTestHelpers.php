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
     * The response is the notice screen of this kind (the copy per kind: resources/js/spa/lib/booking/copy.test.ts).
     */
    function assertBookingNotice(TestResponse $response, string $kind): TestResponse
    {
        expect(bookingScreen($response)['screen'])->toBe('notice')
            ->and(bookingProps($response)['kind'])->toBe($kind);

        return $response;
    }

    /**
     * The "Step x of y" the screen shows, or null on a screen without steps.
     *
     * @return array{step: int, total: int}|null
     */
    function bookingStep(TestResponse $response): ?array
    {
        $progress = bookingProps($response)['progress'] ?? null;

        return $progress === null ? null : ['step' => $progress['step'], 'total' => $progress['total']];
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
