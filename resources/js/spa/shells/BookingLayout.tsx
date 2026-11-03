import type { MouseEvent, ReactNode } from 'react';
import { Outlet } from 'react-router-dom';
import { Avatar } from '@/components/common/Avatar';
import { MapPinIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { isBookingUrl, useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload } from '@/lib/booking/types';

/** Booking host shell. Route outlet for /book and /booking. */
export function BookingLayout() {
  return <Outlet />;
}

/** Said by the details form before the page reloads in the other language (it keeps what was typed). */
export const LOCALE_SWITCH_EVENT = 'tlb:locale-switch';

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

function Logo({ locale, alt, footer = false }: { locale: string; alt: string; footer?: boolean }) {
  return (
    <a href={`/${locale}`} className="inline-flex items-center overflow-hidden rounded-sm focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-primary">
      <span className={`flex items-center overflow-hidden ${footer ? 'h-6 w-24' : 'h-9 w-40'}`}>
        <img
          src="/Images/Logo-dashboards.webp"
          alt={alt}
          decoding="async"
          loading={footer ? 'lazy' : undefined}
          className={`block w-auto max-w-none origin-left scale-[2.1] ${footer ? 'h-5' : 'h-8'}`}
        />
      </span>
    </a>
  );
}

/** Who the patient books with, and where (the head card). */
function HeaderCard({ payload }: { payload: BookingPayload }) {
  const { t } = useT();
  const { therapist, therapistName, header } = payload.props;
  const name = therapist ? (therapistName ?? therapist.name) : t('booking.brand');
  const mode = header?.mode ?? 'auto';
  const location = header?.location ?? null;

  return (
    <section className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 sm:p-5" aria-label={t('booking.online_booking')} data-booking-headcard>
      <div className="flex min-w-0 items-center gap-3">
        <Avatar src={header?.photoUrl} fallback={therapist?.initials ?? 'T'} size="md" tone="primary" />
        <div className="min-w-0">
          <p className="m-0 truncate text-base font-bold" data-therapist-name>
            {name}
          </p>
          {mode === 'chosen' && location ? (
            <p className="m-0 mt-0.5 flex min-w-0 flex-wrap items-center gap-x-3 text-sm text-muted-foreground" data-header-chosen>
              <span className="inline-flex min-w-0 items-center gap-1">
                <MapPinIcon aria-hidden="true" />
                <span className="truncate font-semibold text-foreground">{location.name}</span>
              </span>
              {header?.changeUrl ? <BookingLink href={header.changeUrl}>{t('booking.time.change_location')}</BookingLink> : null}
            </p>
          ) : mode === 'auto' && !location && (header?.locationCount ?? 0) > 1 ? (
            <p className="m-0 mt-0.5 inline-flex items-center gap-1 text-sm text-muted-foreground" data-header-locations>
              <MapPinIcon aria-hidden="true" />
              {t('booking.landing.locations_count', { count: header?.locationCount ?? 0 })}
            </p>
          ) : null}
        </div>
      </div>
      {mode === 'auto' && location ? (
        <div className="flex min-w-0 items-start gap-2 text-sm sm:rounded-md sm:border sm:border-border sm:bg-muted sm:px-3.5 sm:py-2.5" data-header-location>
          <span className="text-primary" aria-hidden="true">
            <MapPinIcon />
          </span>
          <span className="flex min-w-0 flex-col gap-0.5">
            <span className="truncate font-bold">{location.name}</span>
            {location.address.trim() !== '' ? <span className="hidden text-muted-foreground sm:block">{location.address}</span> : null}
            {header?.directions ? (
              <a className="font-semibold text-primary underline-offset-2 hover:underline" href={header.directions} rel="noopener noreferrer" target="_blank">
                {t('booking.get_directions')}
              </a>
            ) : null}
          </span>
        </div>
      ) : null}
    </section>
  );
}

/** A text link inside the booking pages. Booking URLs open in place; a modified click keeps the browser's own. */
export function BookingLink({ href, children, label }: { href: string; children: ReactNode; label?: string }) {
  const { go } = useBookingActions();
  const click = (event: MouseEvent<HTMLAnchorElement>) => {
    if (!isBookingUrl(href) || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
      return;
    }
    event.preventDefault();
    go(href);
  };

  return (
    <a className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-2 hover:underline" href={href} aria-label={label} onClick={click}>
      {children}
    </a>
  );
}

/**
 * The public booking page: logo and language switch, who and
 * where, the step card, and the footer. `busy` is said once while a request is on its way.
 */
export function BookingShell({ payload, busy = false, children }: { payload: BookingPayload; busy?: boolean; children: ReactNode }) {
  const { t } = useT();
  const locale = payload.locale;
  const year = new Date().getFullYear();
  const announceSwitch = () => {
    window.dispatchEvent(new Event(LOCALE_SWITCH_EVENT));
  };

  return (
    <div className="flex min-h-screen w-full flex-col bg-background text-foreground" dir={payload.dir} lang={locale}>
      <header className="bg-card" data-booking-header>
        <div className="mx-auto flex min-h-14 w-full max-w-[640px] items-center justify-between gap-3 px-4 py-1.5">
          <Logo locale={locale} alt={t('site.nav.logo_alt')} />
          <nav className="flex gap-1" aria-label={t('site.nav.locale_menu_aria_label')} data-locale-switcher>
            {(['en', 'ar'] as const).map((code) => (
              <a
                key={code}
                href={localeUrl(payload, code)}
                hrefLang={code}
                lang={code}
                aria-current={code === locale ? 'true' : undefined}
                onClick={announceSwitch}
                className={`inline-flex min-h-11 items-center rounded-md px-3 text-sm font-semibold focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-primary ${code === locale ? 'bg-muted text-foreground' : 'text-primary hover:bg-muted'}`}
              >
                {t(code === 'en' ? 'site.nav.locale_en' : 'site.nav.locale_ar')}
              </a>
            ))}
          </nav>
        </div>
        <div className="h-1 w-full bg-gradient-to-r from-primary to-success" aria-hidden="true" />
      </header>

      <p className="sr-only" role="status" aria-live="polite" data-busy-status>
        {busy ? t('booking.please_wait') : ''}
      </p>

      <main className="mx-auto flex w-full max-w-[640px] flex-1 flex-col gap-4 px-4 pt-4 pb-8 sm:pt-8 sm:pb-10" id="main-content" tabIndex={-1}>
        <HeaderCard payload={payload} />
        <div className="rounded-lg border border-border bg-card p-4 sm:p-8" data-booking-step>
          {children}
        </div>
      </main>

      <footer className="bg-card" data-booking-footer>
        <div className="h-1 w-full bg-gradient-to-r from-primary to-success" aria-hidden="true" />
        <div className="mx-auto flex w-full max-w-[640px] flex-col items-center gap-1 px-4 pt-3 pb-3 text-center text-xs text-muted-foreground sm:flex-row sm:justify-between sm:gap-2 sm:text-start sm:text-sm">
          <nav className="flex items-center justify-center gap-2" aria-label={t('booking.footer_links')}>
            <a className="inline-flex min-h-11 items-center px-2 font-semibold text-primary" href={`/${locale}/policies`}>
              {t('booking.terms')}
            </a>
            <a className="inline-flex min-h-11 items-center px-2 font-semibold text-primary" href={`/${locale}/policies#security-and-privacy`}>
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
