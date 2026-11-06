<?php

declare(strict_types=1);

namespace App\Core\Spa;

/**
 * The React hosts SpaDocument serves. They share one template (resources/js/documents/document.html);
 * a host differs only in the meta tags it adds to the head.
 */
enum SpaHost: string
{
    /** The Admin, Physio and Patient panels. */
    case App = 'app';
    case Auth = 'auth';
    case Booking = 'booking';
    /** Appointment links and exercise share: private pages with no referrer. */
    case Public = 'public';
    /** Marketing, blog and error pages (SitePage). */
    case Site = 'site';

    /**
     * @return list<string>
     */
    public function metaTags(): array
    {
        $noindex = '<meta name="robots" content="noindex, nofollow">';

        return match ($this) {
            self::App, self::Site => [],
            self::Auth, self::Booking => [$noindex],
            self::Public => [$noindex, '<meta name="referrer" content="no-referrer">'],
        };
    }
}
