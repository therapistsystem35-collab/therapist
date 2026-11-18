import { useEffect, useState, type ReactNode } from 'react';
import { I18nProvider, useLocale } from '@/lib/i18n/I18nProvider';
import { loadGroups } from '@/lib/i18n/messages';
import type { Catalog, Locale } from '@/lib/i18n/translator';

function publicLocale(): Locale {
  const match = document.cookie.match(/(?:^|; )tl_locale=([^;]*)/);
  return match?.[1] === 'ar' ? 'ar' : 'en';
}

/**
 * The public auth screens look at the tl_locale cookie, like the public pages. The auth document is
 * always served as English, so for Arabic the screen brings its own translator. `render` gets the locale.
 */
export function AuthLocale({ render }: { render: (locale: Locale) => ReactNode }): ReactNode {
  const { locale: documentLocale } = useLocale();
  const locale: Locale = documentLocale === 'ar' ? 'ar' : publicLocale();

  if (locale === documentLocale) {
    return render(locale);
  }

  return <LocaleCatalog locale={locale}>{render(locale)}</LocaleCatalog>;
}

function LocaleCatalog({ locale, children }: { locale: Locale; children: ReactNode }): ReactNode {
  const [catalog, setCatalog] = useState<Catalog | null>(null);

  useEffect(() => {
    let cancelled = false;

    void loadGroups(locale, ['account'])
      .catch((): Catalog => ({}))
      .then((loaded) => {
        if (!cancelled) {
          setCatalog(loaded);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [locale]);

  if (catalog === null) {
    return null;
  }

  return (
    <I18nProvider locale={locale} catalog={catalog}>
      {children}
    </I18nProvider>
  );
}
