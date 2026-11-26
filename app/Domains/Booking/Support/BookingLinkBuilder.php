<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Public link shown on the Booking tab, built from APP_URL (spec 5.3).
 * The public route itself arrives in T5; this only formats the URL.
 */
final class BookingLinkBuilder
{
    public function url(string $slug): string
    {
        return rtrim((string) config('app.url'), '/').'/book/'.$slug;
    }

    /**
     * Host and path without the scheme, for display ("theralink.cloud/book/x").
     */
    public function display(string $slug): string
    {
        return (string) preg_replace('#^https?://#i', '', $this->url($slug));
    }

    /**
     * The link with the source the visit is counted under (v1.8): `?src=whatsapp`, `instagram` or `qr`.
     */
    public function urlFor(string $slug, string $src): string
    {
        return $this->url($slug).'?src='.BookingSource::fromQuery($src);
    }

    public function whatsAppShareUrl(string $slug): string
    {
        return 'https://wa.me/?text='.rawurlencode($this->urlFor($slug, BookingSource::WHATSAPP));
    }
}
