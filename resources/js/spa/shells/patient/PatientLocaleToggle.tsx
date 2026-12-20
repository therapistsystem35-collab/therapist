import { GlobeIcon } from '@/components/common/icons';
import { useSaveLocale } from '@/lib/api/shared/locale';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';
import { GlobeGlyph } from './icons';
import { localeToggleClass, localeToggleLabelClass } from './classes';

/** Patient language switch. It names the language it switches to, saves tl_locale, then reloads the same URL. */
export function PatientLocaleToggle({ inProfile = false }: { inProfile?: boolean } = {}) {
  const { t } = useT();
  const { locale } = useLocale();
  const save = useSaveLocale(t('patient.shell.locale_switch_failed'));
  const toArabic = locale !== 'ar';
  const target: Locale = toArabic ? 'ar' : 'en';
  const name = toArabic ? t('patient.shell.switch_to_arabic') : t('patient.shell.switch_to_english');

  return (
    <button
      type="button"
      className={inProfile ? 'pt-setting' : localeToggleClass}
      data-pt={inProfile ? 'profile-language' : 'locale-toggle'}
      aria-label={name}
      title={name}
      aria-busy={save.isPending || undefined}
      disabled={save.isPending}
      onClick={() => save.mutate(target, { onSuccess: () => window.location.reload() })}
    >
      {inProfile ? (
        <>
          <span className="pt-setting-icon pt-setting-mint">
            <GlobeIcon aria-hidden="true" />
          </span>
          <strong>{t('patient.settings.language')}</strong>
        </>
      ) : (
        <GlobeGlyph />
      )}
      <span lang={target} className={inProfile ? 'pt-setting-value' : localeToggleLabelClass}>
        {toArabic ? t('patient.shell.locale_ar') : t('patient.shell.locale_en')}
      </span>
    </button>
  );
}
