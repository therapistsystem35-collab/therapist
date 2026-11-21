import { useEffect, useState, type MouseEvent, type ReactNode } from 'react';
import { CheckIcon, ChevronDownIcon, GlobeIcon, MapPinIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { isBookingUrl, useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload } from '@/lib/booking/types';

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
    <a href={`/${locale}`} className={footer ? 'tl-nav__logo tlb-footer-logo' : 'tl-nav__logo'}>
      <span className="tl-nav__logo-crop">
        {footer ? (
          <img className="tl-nav__logo-img" src="/Images/Logo-dashboards.webp" alt={alt} decoding="async" loading="lazy" />
        ) : (
          <img className="tl-nav__logo-img" src="/Images/white-logo-dashbaord.png" alt={alt} width={107} height={28} decoding="async" />
        )}
      </span>
    </a>
  );
}

/** The public site's language menu (partials/public-locale-switcher), driven like public-nav.js. */
function BookingLocaleSwitcher({ payload }: { payload: BookingPayload }) {
  const { t } = useT();
  const [open, setOpen] = useState(false);
  const locale = payload.locale;
  const announceSwitch = () => {
    setOpen(false);
    window.dispatchEvent(new Event(LOCALE_SWITCH_EVENT));
  };

  useEffect(() => {
    if (!open) {
      return undefined;
    }
    const outside = (event: PointerEvent) => {
      if (!(event.target instanceof Element) || event.target.closest('[data-locale-switcher]') === null) {
        setOpen(false);
      }
    };
    const escape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
      }
    };
    document.addEventListener('pointerdown', outside);
    document.addEventListener('keydown', escape);

    return () => {
      document.removeEventListener('pointerdown', outside);
      document.removeEventListener('keydown', escape);
    };
  }, [open]);

  return (
    <div className={'tl-nav__locale tl-nav__locale--bar' + (open ? ' is-open' : '')} data-locale-switcher>
      <button
        type="button"
        className="tl-nav__locale-trigger"
        id="tl-booking-locale-menu-trigger"
        aria-expanded={open}
        aria-haspopup="listbox"
        aria-controls="tl-booking-locale-menu"
        aria-label={t('site.nav.locale_menu_aria_label')}
        onClick={() => setOpen((value) => !value)}
        data-locale-trigger
      >
        <GlobeIcon className="tl-nav__locale-trigger-icon" aria-hidden="true" />
        <span className="tl-nav__locale-trigger-code">{locale.toUpperCase()}</span>
        <ChevronDownIcon className="tl-nav__locale-trigger-chevron" aria-hidden="true" />
      </button>
      <div id="tl-booking-locale-menu" className="tl-nav__locale-menu" role="listbox" aria-labelledby="tl-booking-locale-menu-trigger" hidden={!open} data-locale-menu>
        {(['en', 'ar'] as const).map((code) => {
          const active = code === locale;

          return (
            <a
              key={code}
              href={localeUrl(payload, code)}
              className={'tl-nav__locale-option' + (active ? ' is-active' : '')}
              role="option"
              aria-selected={active}
              hrefLang={code}
              lang={code}
              aria-current={active ? 'true' : undefined}
              onClick={announceSwitch}
              data-locale-option
            >
              <span className="tl-nav__locale-option-indicator" aria-hidden="true">
                {active ? <CheckIcon className="tl-nav__locale-option-check" /> : null}
              </span>
              <span className="tl-nav__locale-option-label">{t(code === 'en' ? 'site.nav.locale_en' : 'site.nav.locale_ar')}</span>
              <span className="tl-nav__locale-option-code">{code.toUpperCase()}</span>
            </a>
          );
        })}
      </div>
    </div>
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
    <section className="tlb-headcard flex flex-col gap-3" aria-label={t('booking.online_booking')} data-booking-headcard>
      <div className="flex min-w-0 items-center gap-3">
        {header?.photoUrl ? (
          <span className="tlb-avatar tlb-avatar--photo size-12 flex-none overflow-hidden rounded-full bg-tl-tint sm:size-14">
            <img className="size-full origin-top scale-125 object-cover object-top" src={header.photoUrl} alt="" width={56} height={56} data-therapist-photo />
          </span>
        ) : (
          <span className="tlb-avatar inline-flex size-12 flex-none items-center justify-center rounded-full bg-tl-blue-dark text-base font-bold text-white sm:size-14 sm:text-lg" aria-hidden="true" data-therapist-initials>
            {therapist?.initials ?? 'T'}
          </span>
        )}
        <div className="min-w-0">
          <p className="m-0 truncate text-lg leading-tight font-bold" data-therapist-name>
            {name}
          </p>
          {mode === 'chosen' && location ? (
            <p className="m-0 mt-0.5 flex min-w-0 flex-wrap items-center gap-x-3 text-sm text-tl-muted" data-header-chosen>
              <span className="inline-flex min-w-0 items-center gap-1">
                <MapPinIcon className="size-4 flex-none" aria-hidden="true" />
                <span className="truncate font-semibold text-tl-text">{location.name}</span>
              </span>
              {header?.changeUrl ? (
                <BookingLink href={header.changeUrl} className="tlb-link -my-3 inline-flex min-h-11 items-center font-semibold">
                  {t('booking.time.change_location')}
                </BookingLink>
              ) : null}
            </p>
          ) : mode === 'auto' && !location && (header?.locationCount ?? 0) > 1 ? (
            <p className="m-0 mt-0.5 inline-flex items-center gap-1 text-sm text-tl-muted" data-header-locations>
              <MapPinIcon className="size-4 flex-none" aria-hidden="true" />
              {t('booking.landing.locations_count', { count: header?.locationCount ?? 0 })}
            </p>
          ) : null}
        </div>
      </div>
      {mode === 'auto' && location ? (
        <div
          className="grid min-w-0 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-2 text-sm sm:grid-cols-[auto_minmax(0,1fr)] sm:gap-x-2.5 sm:rounded-brand-control sm:border sm:border-tl-border sm:bg-tl-tint sm:px-3.5 sm:py-2.5"
          data-header-location
        >
          <MapPinIcon className="size-5 flex-none text-tl-blue sm:row-span-3 sm:self-start" aria-hidden="true" />
          <p className="m-0 truncate font-bold">{location.name}</p>
          {location.address.trim() !== '' ? <p className="m-0 hidden text-tl-muted sm:col-start-2 sm:block">{location.address}</p> : null}
          {header?.directions ? (
            <a className="tlb-link tlb-tap -my-2 font-semibold sm:col-start-2" href={header.directions} rel="noopener noreferrer" target="_blank">
              {t('booking.get_directions')}
            </a>
          ) : null}
        </div>
      ) : null}
    </section>
  );
}

/** A text link inside the booking pages. Booking URLs open in place; a modified click keeps the browser's own. */
export function BookingLink({
  href,
  children,
  label,
  className = 'tlb-link tlb-tap font-semibold',
  ...rest
}: {
  href: string;
  children: ReactNode;
  label?: string;
  className?: string;
  [dataAttribute: `data-${string}`]: string | undefined;
}) {
  const { go } = useBookingActions();
  const click = (event: MouseEvent<HTMLAnchorElement>) => {
    if (!isBookingUrl(href) || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
      return;
    }
    event.preventDefault();
    go(href);
  };

  return (
    <a className={className} href={href} aria-label={label} onClick={click} {...rest}>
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

  return (
    <div className="flex min-h-dvh w-full flex-col font-sans text-base leading-relaxed text-tl-text antialiased" dir={payload.dir} lang={locale}>
      <header className="tlb-band" data-public-nav data-booking-header>
        <div className="tlb-gutter mx-auto flex min-h-16 max-w-[640px] items-center justify-between gap-3 py-1.5">
          <Logo locale={locale} alt={t('site.nav.logo_alt')} />
          <BookingLocaleSwitcher payload={payload} />
        </div>
      </header>

      <p className="sr-only" role="status" aria-live="polite" data-busy-status>
        {busy ? t('booking.please_wait') : ''}
      </p>

      <main className="tlb-gutter mx-auto w-full max-w-[640px] flex-1 pt-4 pb-8 sm:pt-8 sm:pb-10" id="main-content" tabIndex={-1}>
        <HeaderCard payload={payload} />
        <div className="tlb-card sm:p-8" data-booking-step>
          {children}
        </div>
      </main>

      <footer className="border-t border-tl-border bg-tl-surface" data-booking-footer>
        <div className="tlb-gutter mx-auto flex max-w-[640px] flex-col items-center gap-1 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] text-center text-[0.8125rem] text-tl-muted sm:flex-row sm:justify-between sm:gap-2 sm:text-start">
          <nav className="flex items-center justify-center gap-2" aria-label={t('booking.footer_links')}>
            <a className="tlb-link tlb-tap justify-center px-2" href={`/${locale}/policies`}>
              {t('booking.terms')}
            </a>
            <a className="tlb-link tlb-tap justify-center px-2" href={`/${locale}/policies#security-and-privacy`}>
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
