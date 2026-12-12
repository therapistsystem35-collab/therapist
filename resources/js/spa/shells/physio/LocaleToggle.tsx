import { Button } from '@/components/common/Button';
import { GlobeIcon, Icon } from '@/components/common/icons';
import { useSaveLocale } from '@/lib/api/shared/locale';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';

/** Below lg a transparent ::before widens the hit area to 44px (32 + 2×6) without changing the 32px look (SectionCard pattern). */
const HIT_AREA = 'relative max-lg:before:absolute max-lg:before:-inset-1.5 max-lg:before:content-[""]';

/** Header language switch. It shows the language it switches to, saves tl_locale, then reloads the same URL (no live swap). */
export function LocaleToggle() {
  const { t } = useT();
  const { locale } = useLocale();
  const save = useSaveLocale(t('physio.shell_physio_shell.locale_switch_failed'));
  const toArabic = locale !== 'ar';
  const target: Locale = toArabic ? 'ar' : 'en';
  const name = toArabic ? t('physio.shell_physio_shell.switch_to_arabic') : t('physio.shell_physio_shell.switch_to_english');
  const label = (
    <>
      <span lang={target} className="max-md:hidden">{toArabic ? t('kit.locale_ar') : t('kit.locale_en')}</span>
      <span lang={target} className="md:hidden">{toArabic ? t('physio.shell_physio_shell.locale_short_ar') : t('physio.shell_physio_shell.locale_short_en')}</span>
    </>
  );

  return (
    <Button
      variant="ghost"
      size="sm"
      aria-label={name}
      title={name}
      icon={<Icon icon={GlobeIcon} />}
      busy={save.isPending}
      busyLabel={label}
      faceClassName={HIT_AREA}
      onClick={() => {
        if (save.isPending) return;
        save.mutate(target, { onSuccess: () => window.location.reload() });
      }}
    >
      {label}
    </Button>
  );
}
