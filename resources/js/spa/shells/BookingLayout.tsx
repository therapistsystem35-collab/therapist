import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { bookingTapLinkClass } from '@/lib/booking/classes';
import type { BookingPayload } from '@/lib/booking/types';
import type { Locale } from '@/lib/i18n/translator';
import { BookingHeaderCard } from './booking/BookingHeaderCard';
import { BookingLocaleSwitcher } from './booking/BookingLocaleSwitcher';

export { BookingLink } from './booking/BookingLink';
export { LOCALE_SWITCH_EVENT } from './booking/BookingLocaleSwitcher';

function localeUrl(payload: BookingPayload, locale: Locale): string {
  const switchUrl = payload.props.switchUrl;
  if (typeof switchUrl === 'string' && switchUrl !== '') {
    return `${switchUrl}?lang=${locale}`;
  }

  if (typeof window === 'undefined') {
    return `?lang=${locale}`;
  }

  const url = new URL(window.location.href);
  url.searchParams.set('lang', locale);

  return url.pathname + url.search;
}

function Logo({ locale, alt, footer = false }: { locale: string; alt: string; footer?: boolean }) {
  return (
    <a href={`/${locale}/home`} className="tl-nav__logo">
      <img src="/Images/Logo-dashboards.svg" alt={alt} width={footer ? 76 : 98} height={footer ? 20 : 26} decoding="async" />
    </a>
  );
}

const footerLinkClass = cn(bookingTapLinkClass, 'justify-center font-medium no-underline hover:underline');

/**
 * The public booking page: logo and language switch, who and
 * where, the step card, and the footer. `busy` is said once while a request is on its way.
 */
export function BookingShell({ payload, busy = false, children }: { payload: BookingPayload; busy?: boolean; children: ReactNode }) {
  const { t } = useT();
  const locale = payload.locale;
  const year = new Date().getFullYear();

  return (
    <div className="flex min-h-dvh w-full flex-col tl-support-background font-sans text-base leading-relaxed text-tl-text antialiased selection:bg-tl-green selection:text-tl-surface [&_:is(h1,h2,p,dd,label)]:[overflow-wrap:anywhere]" dir={payload.dir} lang={locale}>
      <header className="tlb-gutter mx-auto w-full max-w-[640px]" data-public-nav data-booking-header>
        <div className="tlb-nav">
          <Logo locale={locale} alt={t('site.nav.logo_alt')} />
          <BookingLocaleSwitcher payload={payload} localeUrl={(code) => localeUrl(payload, code)} />
        </div>
      </header>

      <p className="sr-only" role="status" aria-live="polite" data-busy-status>
        {busy ? t('booking.please_wait') : ''}
      </p>

      <main className="tlb-gutter mx-auto w-full max-w-[640px] flex-1 pt-4 pb-8 sm:pb-10" id="main-content" tabIndex={-1}>
        <BookingHeaderCard payload={payload} />
        <div className="tlb-card sm:p-8" data-booking-step>
          {children}
        </div>
      </main>

      <footer className="tlb-gutter mx-auto w-full max-w-[640px]" data-booking-footer>
        <div className="flex flex-wrap items-center justify-center gap-x-4 border-t border-tl-locale-menu-border pt-1.5 pb-[calc(0.5rem+env(safe-area-inset-bottom))] text-[0.8125rem] text-tl-muted sm:justify-between">
          <nav className="flex items-center justify-center gap-3" aria-label={t('booking.footer_links')}>
            <a className={footerLinkClass} href={`/${locale}/policies`}>
              {t('booking.terms')}
            </a>
            <span className="size-1 rounded-full bg-tl-muted/50" aria-hidden="true" />
            <a className={footerLinkClass} href={`/${locale}/policies#security-and-privacy`}>
              {t('booking.privacy')}
            </a>
          </nav>
          <p className="m-0 inline-flex flex-wrap items-center justify-center gap-x-1.5">
            <span className="me-1.5" dir="ltr">{t('booking.copyright', { year })}</span>
            <span>{t('booking.powered_by')}</span>
            <Logo locale={locale} alt={t('site.nav.logo_alt')} footer />
          </p>
        </div>
      </footer>
    </div>
  );
}
