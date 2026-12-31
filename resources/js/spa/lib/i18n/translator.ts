/**
 * Laravel's translator semantics for the React side (`__()` / `trans_choice()`).
 * Messages are the JSON `php artisan i18n:export` writes from lang/{locale}/{group}.php,
 * keyed by group: `t('site.nav.home')` reads group `site`, path `nav.home`.
 */

export type Locale = 'en' | 'ar' | 'fr';

/** Every locale with a lang/ folder (App\Support\Localization\PublicLocale::ALL). The server decides which are enabled. */
export const LOCALES: readonly Locale[] = ['en', 'ar', 'fr'];

const RTL: readonly Locale[] = ['ar'];

export type Direction = 'ltr' | 'rtl';

export type Messages = { [key: string]: string | Messages };

/** Group name → that group's messages. */
export type Catalog = Record<string, Messages>;

/** Digits an Arabic page prints: Arabic-Indic (default) or Latin (physio panel). */
export type Numerals = 'arab' | 'latn';

export type Replace = Record<string, string | number>;

export interface Translator {
  locale: Locale;
  /** The line, or the key itself when it is missing (as Laravel does). */
  t: (key: string, replace?: Replace) => string;
  /** `trans_choice`: `{n}` / `[a,b]` / `[a,*]` conditions, then the locale's plural index. `:count` is filled in. */
  tChoice: (key: string, count: number, replace?: Replace) => string;
  has: (key: string) => boolean;
}

const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

export function isLocale(value: unknown): value is Locale {
  return typeof value === 'string' && (LOCALES as readonly string[]).includes(value);
}

/** A known locale, else English. Region tags ("fr-FR", "ar_LB") read by their language. */
export function normalizeLocale(value: string | null | undefined): Locale {
  if (isLocale(value)) {
    return value;
  }
  const language = /^([a-z]{2})[-_]/i.exec(value ?? '')?.[1]?.toLowerCase();

  return isLocale(language) ? language : 'en';
}

export function isRtl(locale: Locale): boolean {
  return RTL.includes(locale);
}

export function directionOf(locale: Locale): Direction {
  return isRtl(locale) ? 'rtl' : 'ltr';
}

/** Same as App\Support\Localization\ArabicNumeralConverter. */
export function toArabicDigits(value: string): string {
  return value.replace(/[0-9]/g, (digit) => ARABIC_DIGITS[Number(digit)]);
}

function lookup(catalog: Catalog, key: string): string | undefined {
  const dot = key.indexOf('.');
  if (dot < 1) {
    return undefined;
  }

  let node: string | Messages | undefined = catalog[key.slice(0, dot)];
  for (const part of key.slice(dot + 1).split('.')) {
    if (node === undefined || typeof node === 'string') {
      return undefined;
    }
    node = node[part];
  }

  return typeof node === 'string' ? node : undefined;
}

function ucfirst(value: string): string {
  return value.charAt(0).toUpperCase() + value.slice(1);
}

function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function isNumeric(value: string | number): boolean {
  return typeof value === 'number' || /^-?\d+(\.\d+)?$/.test(value);
}

/** strtr() with `:name`, `:Name` and `:NAME`, longest placeholder first. */
function makeReplacements(line: string, replace: Replace, locale: Locale, numerals: Numerals): string {
  const map = new Map<string, string>();

  for (const [name, raw] of Object.entries(replace)) {
    const value = locale === 'ar' && numerals === 'arab' && isNumeric(raw) ? toArabicDigits(String(raw)) : String(raw);
    map.set(`:${ucfirst(name)}`, ucfirst(value));
    map.set(`:${name.toUpperCase()}`, value.toUpperCase());
    map.set(`:${name}`, value);
  }

  if (map.size === 0) {
    return line;
  }

  const pattern = new RegExp([...map.keys()].sort((a, b) => b.length - a.length).map(escapeRegExp).join('|'), 'g');

  return line.replace(pattern, (match) => map.get(match) ?? match);
}

/** Illuminate\Translation\MessageSelector::getPluralIndex for the locales TheraLink ships. */
function pluralIndex(locale: Locale, count: number): number {
  if (locale === 'ar') {
    if (count === 0) return 0;
    if (count === 1) return 1;
    if (count === 2) return 2;
    if (count % 100 >= 3 && count % 100 <= 10) return 3;
    if (count % 100 >= 11 && count % 100 <= 99) return 4;
    return 5;
  }
  if (locale === 'fr') {
    return count === 0 || count === 1 ? 0 : 1;
  }

  return count === 1 ? 0 : 1;
}

const CONDITION = /^[{[]([^[\]{}]*)[}\]]([\s\S]*)$/;

function matchesCondition(condition: string, count: number): boolean {
  if (!condition.includes(',')) {
    return Number(condition) === count;
  }

  const [from, to] = condition.split(',', 2).map((part) => part.trim());

  return (from === '*' || count >= Number(from)) && (to === '*' || count <= Number(to));
}

function choose(line: string, count: number, locale: Locale): string {
  const segments = line.split('|');

  for (const segment of segments) {
    const match = CONDITION.exec(segment.trim());
    if (match && matchesCondition(match[1], count)) {
      return match[2].trim();
    }
  }

  const stripped = segments.map((segment) => {
    const match = CONDITION.exec(segment.trim());
    return match ? match[2].trim() : segment.trim();
  });

  const index = pluralIndex(locale, count);

  return stripped.length === 1 || stripped[index] === undefined ? stripped[0] : stripped[index];
}

export function createTranslator(locale: Locale, catalog: Catalog, options: { numerals?: Numerals } = {}): Translator {
  const numerals = options.numerals ?? 'arab';

  return {
    locale,
    t: (key, replace = {}) => {
      const line = lookup(catalog, key);
      return line === undefined ? key : makeReplacements(line, replace, locale, numerals);
    },
    tChoice: (key, count, replace = {}) => {
      const line = lookup(catalog, key);
      if (line === undefined) {
        return key;
      }
      return makeReplacements(choose(line, count, locale), { count, ...replace }, locale, numerals);
    },
    has: (key) => lookup(catalog, key) !== undefined,
  };
}
