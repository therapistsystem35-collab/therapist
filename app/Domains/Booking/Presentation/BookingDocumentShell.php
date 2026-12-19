<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

/**
 * The static first paint of the public booking host: the floating navigation bar, and the therapist
 * card outline, drawn in the same boxes as resources/js/spa/shells/BookingLayout.tsx so the app replaces it
 * with no shift. It is inert (aria-hidden) and has no script; React renders over it.
 */
final class BookingDocumentShell
{
    public static function html(string $locale, string $direction): string
    {
        $lang = e($locale);
        $dir = e($direction);

        return <<<HTML
<div class="flex min-h-dvh w-full flex-col tl-support-background font-sans text-base leading-relaxed text-tl-text antialiased" dir="{$dir}" lang="{$lang}" aria-hidden="true" data-booking-shell>
<header class="tlb-gutter mx-auto w-full max-w-[640px]"><div class="tlb-nav"><span class="tl-nav__logo"><img src="/Images/Logo-dashboards.svg" alt="" width="98" height="26" decoding="async"></span><span class="tlb-ghost-pill"></span></div></header>
<main class="tlb-gutter mx-auto w-full max-w-[640px] flex-1 pt-4 pb-8 sm:pb-10"><section class="tlb-headcard tlb-headcard--ghost"></section><div class="tlb-card sm:p-8"><div class="tlb-skeleton tlb-ghost-line tlb-ghost-line--title"></div><div class="tlb-skeleton tlb-ghost-line"></div><div class="tlb-skeleton tlb-ghost-line tlb-ghost-line--short"></div></div></main>
</div>
HTML;
    }
}
