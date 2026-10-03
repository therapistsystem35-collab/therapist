<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Appointments;

/**
 * Browser helper for physio appointments calendar smoke journeys.
 */
final class PhysioAppointmentsBrowser
{
    public static function appointmentsPath(): string
    {
        $url = Appointments::getUrl(panel: 'physio');
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $query = parse_url($url, PHP_URL_QUERY);

        return $query ? $path.'?'.$query : $path;
    }

    public static function loginAndOpen(User $therapist): mixed
    {
        $page = AuthBrowser::openAs($therapist, self::appointmentsPath());
        $page->assertPresent('#appt-fullcalendar');
        self::waitUntilCalendarReady($page);

        return $page;
    }

    /**
     * FullCalendar is a deferred dynamic import that can race Livewire mount.
     * Wait, then one refresh retry if the API never appears.
     */
    public static function waitUntilCalendarReady(mixed $page): void
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $deadline = microtime(true) + 12.0;

            while (microtime(true) < $deadline) {
                $ready = $page->script(<<<'JS'
                    (() => !!window.__apptCalendar)()
                    JS);

                if ($ready === true) {
                    return;
                }

                $page->wait(0.25);
            }

            if ($attempt === 0) {
                $page->refresh();
                $page->assertPresent('#appt-fullcalendar');
            }
        }
    }

    /**
     * Assert the calendar lists this patient (FullCalendar API, then DOM fallback).
     */
    public static function assertEventForPatient(mixed $page, string $patientName): void
    {
        $page->assertPresent('#appt-fullcalendar');
        self::waitUntilCalendarReady($page);

        $needle = json_encode($patientName, JSON_THROW_ON_ERROR);
        $deadline = microtime(true) + 8.0;

        while (microtime(true) < $deadline) {
            $result = $page->script(<<<JS
                (() => {
                    const needle = {$needle};
                    if (window.__apptCalendar) {
                        const titles = window.__apptCalendar.getEvents().map((e) => e.title || '');
                        if (titles.some((t) => t.includes(needle))) {
                            return true;
                        }
                    }
                    const text = document.body ? (document.body.innerText || '') : '';
                    if (text.includes(needle)) {
                        return true;
                    }
                    const nodes = document.querySelectorAll('.fc-event, .fc-event-title, .fc-list-event-title');
                    for (const el of nodes) {
                        if ((el.textContent || '').includes(needle)) {
                            return true;
                        }
                    }
                    return false;
                })()
                JS);

            if ($result === true) {
                return;
            }

            $page->wait(0.25);
        }

        $page->assertSee($patientName);
    }
}
