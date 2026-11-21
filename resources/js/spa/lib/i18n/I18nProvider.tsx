import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { kitCatalog, loadGroups } from './messages';
import { setActiveNumerals, setActiveTranslator } from './t';
import { createTranslator, directionOf, normalizeLocale, type Catalog, type Direction, type Locale, type Numerals, type Translator } from './translator';

interface I18nContextValue {
  locale: Locale;
  dir: Direction;
  numerals: Numerals;
  translator: Translator;
  has: (group: string) => boolean;
  load: (groups: readonly string[]) => Promise<void>;
}

const fallback: I18nContextValue = {
  locale: 'en',
  dir: 'ltr',
  numerals: 'arab',
  translator: createTranslator('en', kitCatalog('en')),
  has: (group) => group === 'kit',
  load: async () => undefined,
};

const I18nContext = createContext<I18nContextValue>(fallback);

/**
 * Provides `t()` for one locale. `catalog` preloads groups (the renderer passes every group);
 * other groups load on demand through `useTranslationGroups`. Without a provider the kit
 * still reads its English labels.
 */
export function I18nProvider({
  locale: rawLocale,
  dir,
  catalog,
  numerals = 'arab',
  children,
}: {
  locale: string | null | undefined;
  dir?: Direction | null;
  catalog?: Catalog;
  /** Digits in Arabic: `arab` (Arabic-Indic, default) or `latn` (the physio panel). */
  numerals?: Numerals;
  children?: ReactNode;
}) {
  const locale = normalizeLocale(rawLocale);
  const [groups, setGroups] = useState<Catalog>(() => ({ ...kitCatalog(locale), ...catalog }));
  const groupsRef = useRef(groups);
  groupsRef.current = groups;

  const load = useCallback(
    async (wanted: readonly string[]) => {
      const missing = wanted.filter((group) => !(group in groupsRef.current));
      if (missing.length === 0) {
        return;
      }

      const loaded = await loadGroups(locale, missing);
      setGroups((current) => ({ ...current, ...loaded }));
    },
    [locale],
  );

  const value = useMemo<I18nContextValue>(
    () => ({
      locale,
      dir: dir ?? directionOf(locale),
      numerals,
      translator: createTranslator(locale, groups, { numerals }),
      has: (group) => group in groups,
      load,
    }),
    [dir, groups, load, locale, numerals],
  );
  setActiveTranslator(value.translator);
  setActiveNumerals(numerals);

  return <I18nContext.Provider value={value}>{children}</I18nContext.Provider>;
}

export function useT(): Translator {
  return useContext(I18nContext).translator;
}

export function useLocale(): { locale: Locale; dir: Direction; numerals: Numerals } {
  const { locale, dir, numerals } = useContext(I18nContext);

  return { locale, dir, numerals };
}

/** Loads the groups a page needs; `true` once all of them are available. */
export function useTranslationGroups(groups: readonly string[]): boolean {
  const { has, load } = useContext(I18nContext);
  const key = groups.join('|');

  useEffect(() => {
    void load(key === '' ? [] : key.split('|'));
  }, [key, load]);

  return groups.every(has);
}
