import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { Button } from '@/components/common/Button';
import { CheckIcon, ChevronDownIcon, GlobeIcon, Icon } from '@/components/common/icons';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';

const LOCALES: Locale[] = ['en', 'ar'];

/** The other locale's URL keeps the section the reader is on (`#plans`, `#faq`). */
function withHash(url: string): string {
  return url.includes('#') ? url : `${url}${window.location.hash}`;
}

/** The nav's language menu (partials/public-locale-switcher). Each option is a full page load. */
export function LocaleSwitcher({ urls }: { urls: Record<Locale, string> }) {
  const { t } = useT();
  const { locale } = useLocale();

  return (
    <DropdownMenu
      align="end"
      label={t('site.nav.locale_menu_aria_label')}
      trigger={(
        <Button variant="ghost" size="sm" aria-label={t('site.nav.locale_menu_aria_label')} icon={<Icon icon={GlobeIcon} />}>
          <span>{locale.toUpperCase()}</span>
          <Icon icon={ChevronDownIcon} />
        </Button>
      )}
    >
      {LOCALES.map((code) => (
        <DropdownMenuItem
          key={code}
          icon={code === locale ? <Icon icon={CheckIcon} /> : <span className="size-4" aria-hidden="true" />}
          onSelect={() => window.location.assign(withHash(urls[code]))}
        >
          <span lang={code} className="flex-1">{t(`site.nav.locale_${code}`)}</span>
          <span className="text-label text-muted-foreground">{code.toUpperCase()}</span>
        </DropdownMenuItem>
      ))}
    </DropdownMenu>
  );
}
