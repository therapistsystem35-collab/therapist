import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { bookingTapLinkClass } from '@/lib/booking/classes';
import type { BookingPayload } from '@/lib/booking/types';
import { TheraLinkWordmark } from '@/components/common/icons/custom/TheraLinkWordmark';
import { BookingHeaderCard } from './booking/BookingHeaderCard';
import { BookingLocaleSwitcher } from './booking/BookingLocaleSwitcher';

export { BookingLink } from './booking/BookingLink';
export { LOCALE_SWITCH_EVENT } from './booking/BookingLocaleSwitcher';

function localeUrl(payload: BookingPayload, locale: 'en' | 'ar'): string {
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

/** The header wordmark and the footer logo. tl-nav__logo and tlb-wordmark stay CSS: the server's first paint (BookingDocumentShell) draws them too. */
function Logo({ locale, alt, footer = false }: { locale: string; alt: string; footer?: boolean }) {
  return (
    <a href={`/${locale}/home`} className="tl-nav__logo" aria-label={footer ? undefined : alt}>
      {footer ? (
        <img src="/Images/Logo-dashboards.svg" alt={alt} width={97} height={26} decoding="async" className="block w-auto h-[1.625rem]" />
      ) : (
        <TheraLinkWordmark className="tlb-wordmark" aria-hidden="true" />
      )}
    </a>
  );
}

const footerLinkClass = cn(bookingTapLinkClass, 'justify-center px-2');

/**
 * The public booking page: logo and language switch, who and
 * where, the step card, and the footer. `busy` is said once while a request is on its way.
 */
export function BookingShell({ payload, busy = false, children }: { payload: BookingPayload; busy?: boolean; children: ReactNode }) {
  const { t } = useT();
  const locale = payload.locale;
  const year = new Date().getFullYear();

  return (
    <div className="flex min-h-dvh w-full flex-col font-sans text-base leading-relaxed text-tl-text antialiased selection:bg-tl-green selection:text-tl-surface [&_:is(h1,h2,p,dd,label)]:[overflow-wrap:anywhere]" dir={payload.dir} lang={locale}>
      <header className="tlb-band" data-public-nav data-booking-header>
        <div className="tlb-gutter mx-auto flex h-16 max-w-[640px] items-center justify-between gap-3">
          <Logo locale={locale} alt={t('site.nav.logo_alt')} />
          <BookingLocaleSwitcher payload={payload} localeUrl={(code) => localeUrl(payload, code)} />
        </div>
      </header>

      <p className="sr-only" role="status" aria-live="polite" data-busy-status>
        {busy ? t('booking.please_wait') : ''}
      </p>

      <main className="tlb-gutter mx-auto w-full max-w-[640px] flex-1 pt-4 pb-8 sm:pt-6 sm:pb-10" id="main-content" tabIndex={-1}>
        <BookingHeaderCard payload={payload} />
        <div className="tlb-card sm:p-8" data-booking-step>
          {children}
        </div>
      </main>

      <footer className="border-t border-tl-border bg-tl-surface" data-booking-footer>
        <div className="tlb-gutter mx-auto flex max-w-[640px] flex-col items-center gap-1 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] text-center text-[0.8125rem] text-tl-muted sm:flex-row sm:justify-between sm:gap-2 sm:text-start">
          <nav className="flex items-center justify-center gap-2" aria-label={t('booking.footer_links')}>
            <a className={footerLinkClass} href={`/${locale}/policies`}>
              {t('booking.terms')}
            </a>
            <a className={footerLinkClass} href={`/${locale}/policies#security-and-privacy`}>
              {t('booking.privacy')}
            </a>
          </nav>
          <p className="m-0 inline-flex items-center gap-2">
            <span className="me-2">{t('booking.copyright', { year })}</span>
            <span>{t('booking.powered_by')}</span>
            <Logo locale={locale} alt={t('site.nav.logo_alt')} footer />
          </p>
        </div>
      </footer>
    </div>
  );
}
