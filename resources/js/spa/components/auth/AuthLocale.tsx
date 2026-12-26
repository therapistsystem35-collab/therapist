import type { ReactNode } from 'react';
import { useLocale } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';

/** The auth screens' language: SpaController::authDocument serves the document in the tl_locale language (html lang/dir, spa.locale), so the app's provider already has it. `render` gets the locale. */
export function AuthLocale({ render }: { render: (locale: Locale) => ReactNode }): ReactNode {
  const { locale } = useLocale();

  return render(locale);
}
