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
        $page = AuthBrowser::loginToDashboard($therapist);
        $page->navigate(self::appointmentsPath());

        return $page;
    }
}
