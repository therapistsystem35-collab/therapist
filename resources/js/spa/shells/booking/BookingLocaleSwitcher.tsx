import { useEffect, useState } from 'react';
import { CheckIcon, ChevronDownIcon, GlobeIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import type { BookingPayload } from '@/lib/booking/types';

/** Said by the details form before the page reloads in the other language (it keeps what was typed). */
export const LOCALE_SWITCH_EVENT = 'tlb:locale-switch';

/**
 * The public site's language switcher, same values (home.css .tl-nav__locale*); a white ring on the gradient band.
 * The padding is physical (0.8rem right, 0.75rem left in both directions), as the site's rule is.
 */
const triggerClass =
  'tl-nav__locale-trigger group/locale inline-flex items-center gap-[0.45rem] h-11 [padding:0_0.8rem_0_0.75rem] border border-transparent rounded-full bg-tl-surface text-tl-text font-bold text-[0.75rem] leading-none font-(family-name:--tl-font) tracking-[0.06em] uppercase cursor-pointer [transition:background-color_160ms_ease,box-shadow_160ms_ease] focus-visible:outline-3 focus-visible:outline-white focus-visible:outline-offset-2 aria-expanded:shadow-tl-button-hover hover:shadow-tl-button-hover';

const menuClass =
  'absolute top-[calc(100%+0.45rem)] end-0 z-40 grid gap-[0.15rem] min-w-[min(11.5rem,calc(100vw-2rem))] p-[0.35rem] border border-tl-locale-menu-border rounded-[0.95rem] bg-tl-surface shadow-tl-locale-menu';

/** A language row. Hover wins over the keyboard ring (can-hover:[&:hover] sorts after focus-visible, as the old rule did). */
const optionClass =
  'grid grid-cols-[1.1rem_minmax(0,1fr)_auto] items-center gap-[0.55rem] min-h-11 py-[0.45rem] px-[0.65rem] rounded-[0.7rem] text-[0.875rem] leading-[1.2] no-underline [transition:background-color_140ms_ease,color_140ms_ease] focus-visible:outline-2 focus-visible:outline-tl-blue focus-visible:-outline-offset-2 hover:bg-tl-tint hover:text-tl-blue-dark can-hover:[&:hover]:outline-none';

/** The public site's language menu (partials/public-locale-switcher), driven like public-nav.js. */
export function BookingLocaleSwitcher({ payload, localeUrl }: { payload: BookingPayload; localeUrl: (locale: 'en' | 'ar') => string }) {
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
    <div className={cn('relative shrink-0', open && 'is-open z-5')} data-locale-switcher>
      <button
        type="button"
        className={triggerClass}
        id="tl-booking-locale-menu-trigger"
        aria-expanded={open}
        aria-haspopup="listbox"
        aria-controls="tl-booking-locale-menu"
        aria-label={t('site.nav.locale_menu_aria_label')}
        onClick={() => setOpen((value) => !value)}
        data-locale-trigger
      >
        <GlobeIcon className="size-4 text-tl-locale-icon shrink-0" aria-hidden="true" />
        <span className="min-w-[1.35rem] text-center">{locale.toUpperCase()}</span>
        <ChevronDownIcon
          className="size-[0.85rem] text-tl-muted shrink-0 [transition:transform_180ms_ease] group-aria-expanded/locale:[transform:rotate(180deg)]"
          aria-hidden="true"
        />
      </button>
      <div id="tl-booking-locale-menu" className={menuClass} role="listbox" aria-labelledby="tl-booking-locale-menu-trigger" hidden={!open} data-locale-menu>
        {(['en', 'ar'] as const).map((code) => {
          const active = code === locale;

          return (
            <a
              key={code}
              href={localeUrl(code)}
              className={cn(
                optionClass,
                active ? 'is-active bg-tl-primary-tint-strong text-tl-navy font-bold' : 'text-tl-text font-medium focus-visible:bg-tl-tint focus-visible:text-tl-blue-dark',
              )}
              role="option"
              aria-selected={active}
              hrefLang={code}
              lang={code}
              aria-current={active ? 'true' : undefined}
              onClick={announceSwitch}
              data-locale-option
            >
              <span className="inline-flex items-center justify-center size-[1.1rem]" aria-hidden="true">
                {active ? <CheckIcon className="size-[0.95rem] text-tl-blue" /> : null}
              </span>
              <span>{t(code === 'en' ? 'site.nav.locale_en' : 'site.nav.locale_ar')}</span>
              <span className={cn('text-[0.75rem] font-bold tracking-[0.08em] uppercase', active ? 'text-tl-locale-code-active' : 'text-tl-muted')}>{code.toUpperCase()}</span>
            </a>
          );
        })}
      </div>
    </div>
  );
}
