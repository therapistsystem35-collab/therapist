<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

/**
 * The static first paint of the public booking host: the header band with the wordmark, and the therapist
 * card outline, drawn in the same boxes as resources/js/spa/shells/BookingLayout.tsx so the app replaces it
 * with no shift. It is inert (aria-hidden) and has no script; React renders over it.
 */
final class BookingDocumentShell
{
    private const string WORDMARK = 'Images/Logo-dashboards.svg';

    public static function html(string $locale, string $direction): string
    {
        $lang = e($locale);
        $dir = e($direction);
        $wordmark = self::wordmark();

        return <<<HTML
<div class="flex min-h-dvh w-full flex-col font-sans text-base leading-relaxed text-tl-text antialiased" dir="{$dir}" lang="{$lang}" aria-hidden="true" data-booking-shell>
<header class="tlb-band"><div class="tlb-gutter mx-auto flex h-16 max-w-[640px] items-center justify-between gap-3"><span class="tl-nav__logo">{$wordmark}</span><span class="tlb-ghost-pill"></span></div></header>
<main class="tlb-gutter mx-auto w-full max-w-[640px] flex-1 pt-4 pb-8 sm:pt-6 sm:pb-10"><section class="tlb-headcard tlb-headcard--ghost"></section><div class="tlb-card sm:p-8"><div class="tlb-skeleton tlb-ghost-line tlb-ghost-line--title"></div><div class="tlb-skeleton tlb-ghost-line"></div><div class="tlb-skeleton tlb-ghost-line tlb-ghost-line--short"></div></div></main>
</div>
HTML;
    }

    /** The white wordmark as inline SVG, from the outlines of the brand SVG (the same paths as TheraLinkWordmark.tsx). */
    private static function wordmark(): string
    {
        $path = public_path(self::WORDMARK);
        $svg = is_file($path) ? (string) file_get_contents($path) : '';
        preg_match_all('/ d="([^"]+)"/', $svg, $paths);

        if ($paths[1] === []) {
            return '';
        }

        return '<svg class="tlb-wordmark" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1400 371" width="106" height="28" fill="currentColor" focusable="false"><path d="'.e(implode(' ', $paths[1])).'"/></svg>';
    }
}
