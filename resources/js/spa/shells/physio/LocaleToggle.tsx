import { DropdownMenuRadioGroup } from '@/components/common/DropdownMenu';
import { Icon, LanguagesIcon } from '@/components/common/icons';
import { useSaveLocale } from '@/lib/api/shared/locale';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';
import { spaConfig } from '@/lib/spaConfig';

/** Explicit language choices inside the Physio profile menu (the server's `locales`). Save then reload the current route. */
export function LocaleMenuOptions() {
  const { locale } = useLocale();
  const { t } = useT();
  const save = useSaveLocale(t('physio.shell_physio_shell.locale_switch_failed'));

  const change = (value: string) => {
    const next = value as Locale;
    if (next === locale || save.isPending) return;
    void save.mutateAsync(next).then(() => window.location.reload()).catch(() => undefined);
  };

  return (
    <DropdownMenuRadioGroup
      label={<span className="inline-flex items-center gap-2"><Icon icon={LanguagesIcon} aria-hidden="true" />{t('physio.shell_physio_shell.language')}</span>}
      value={locale}
      onChange={change}
      options={(spaConfig().locales ?? (['en', 'ar'] as const)).map((code) => ({
        value: code,
        label: <span lang={code}>{t(`kit.locale_${code}`)}</span>,
      }))}
    />
  );
}
