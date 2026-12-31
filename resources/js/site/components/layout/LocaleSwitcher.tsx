import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { LOCALES, type Locale } from '@/lib/i18n/translator';
import { SiteButton } from '@site/ui/controls';
import { CheckIcon, ChevronDownIcon, GlobeAltIcon } from '@site/ui/icons';

/**
 * The nav's language list (partials/public-locale-switcher): a trigger and a listbox of plain links, so a switch works
 * without JS. The cookie is set by the target page, not by the switch; enhance/nav.ts toggles the list and appends the
 * hash to the links.
 */
export function LocaleSwitcher({ urls, menuId, variant }: { urls: Partial<Record<Locale, string>>; menuId: string; variant: 'bar' | 'drawer' }) {
  const { t } = useT();
  const { locale } = useLocale();
  const triggerId = `${menuId}-trigger`;

  return (
    <div className={`tl-nav__locale tl-nav__locale--${variant}`} data-locale-switcher>
      <SiteButton
        className="tl-nav__locale-trigger"
        id={triggerId}
        aria-expanded="false"
        aria-haspopup="listbox"
        aria-controls={menuId}
        aria-label={t('site.nav.locale_menu_aria_label')}
        data-locale-trigger
      >
        <GlobeAltIcon className="tl-nav__locale-trigger-icon" />
        <span className="tl-nav__locale-trigger-code">{locale.toUpperCase()}</span>
        <ChevronDownIcon className="tl-nav__locale-trigger-chevron" />
      </SiteButton>

      <div id={menuId} className="tl-nav__locale-menu" role="listbox" aria-labelledby={triggerId} data-locale-menu>
        {LOCALES.filter((code) => urls[code] !== undefined).map((code) => {
          const active = code === locale;

          return (
            <a
              key={code}
              href={urls[code]}
              className={`tl-nav__locale-option${active ? ' is-active' : ''}`}
              role="option"
              hrefLang={code}
              lang={code}
              aria-current={active ? 'true' : undefined}
              data-locale-option
            >
              <span className="tl-nav__locale-option-indicator" aria-hidden="true">
                {active ? <CheckIcon className="tl-nav__locale-option-check" /> : null}
              </span>
              <span className="tl-nav__locale-option-label">{t(`site.nav.locale_${code}`)}</span>
              <span className="tl-nav__locale-option-code">{code.toUpperCase()}</span>
            </a>
          );
        })}
      </div>
    </div>
  );
}
