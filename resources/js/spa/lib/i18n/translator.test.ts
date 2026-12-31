import { describe, expect, it } from 'vitest';
import { createTranslator, directionOf, isRtl, normalizeLocale, toArabicDigits, type Catalog } from './translator';

const catalog: Catalog = {
  site: {
    nav: { home: 'Home', switch: 'Switch to :locale' },
    greet: ':name, :Name and :NAME',
    nested_prefix: ':name and :name_full',
    apples: '{0} No apples|{1} One apple|[2,*] :count apples',
    items: 'One item|:count items',
    ranges: '[0,1] Few|[2,10] Some|[11,*] Many',
    ar_plural: 'zero|one|two|few|many|other',
  },
};

describe('createTranslator', () => {
  const en = createTranslator('en', catalog);
  const ar = createTranslator('ar', catalog);

  it('reads nested keys by group and path', () => {
    expect(en.t('site.nav.home')).toBe('Home');
    expect(en.has('site.nav.home')).toBe(true);
  });

  it('returns the key when the line is missing or is a group', () => {
    expect(en.t('site.nav.missing')).toBe('site.nav.missing');
    expect(en.t('site.nav')).toBe('site.nav');
    expect(en.t('missing.key')).toBe('missing.key');
    expect(en.t('nodot')).toBe('nodot');
    expect(en.has('site.nav')).toBe(false);
  });

  it('replaces :name, :Name and :NAME like Laravel', () => {
    expect(en.t('site.greet', { name: 'sara' })).toBe('sara, Sara and SARA');
    expect(en.t('site.nav.switch', { locale: 'Arabic' })).toBe('Switch to Arabic');
  });

  it('replaces the longest placeholder first', () => {
    expect(en.t('site.nested_prefix', { name: 'A', name_full: 'A B' })).toBe('A and A B');
  });

  it('picks conditioned segments', () => {
    expect(en.tChoice('site.apples', 0)).toBe('No apples');
    expect(en.tChoice('site.apples', 1)).toBe('One apple');
    expect(en.tChoice('site.apples', 7)).toBe('7 apples');
    expect(en.tChoice('site.ranges', 1)).toBe('Few');
    expect(en.tChoice('site.ranges', 5)).toBe('Some');
    expect(en.tChoice('site.ranges', 40)).toBe('Many');
  });

  it('falls back to the plural index of the locale', () => {
    expect(en.tChoice('site.items', 1)).toBe('One item');
    expect(en.tChoice('site.items', 3)).toBe('3 items');
    expect(['0', '1', '2', '5', '11', '100'].map((n) => ar.tChoice('site.ar_plural', Number(n)))).toEqual([
      'zero',
      'one',
      'two',
      'few',
      'many',
      'other',
    ]);
  });

  it('uses the first segment when the plural index has no segment', () => {
    expect(ar.tChoice('site.items', 5)).toBe('One item');
  });

  it('writes numeric replacements in Arabic-Indic digits for ar', () => {
    expect(ar.t('site.nav.switch', { locale: 120 })).toBe('Switch to ١٢٠');
    expect(ar.t('site.nav.switch', { locale: '45' })).toBe('Switch to ٤٥');
    expect(ar.t('site.nav.switch', { locale: 'v2' })).toBe('Switch to v2');
    expect(ar.tChoice('site.apples', 7)).toBe('٧ apples');
    expect(en.t('site.nav.switch', { locale: 120 })).toBe('Switch to 120');
  });

  it('converts digits the same way as ArabicNumeralConverter', () => {
    expect(toArabicDigits('0123456789')).toBe('٠١٢٣٤٥٦٧٨٩');
  });
});

describe('numerals option', () => {
  it('keeps Latin digits in Arabic when numerals is latn', () => {
    const latn = createTranslator('ar', catalog, { numerals: 'latn' });
    expect(latn.tChoice('site.apples', 12)).toBe('12 apples');
    expect(latn.t('site.greet', { name: '12' })).toBe('12, 12 and 12');
  });

  it('still converts by default and in arab', () => {
    expect(createTranslator('ar', catalog).tChoice('site.apples', 12)).toBe('١٢ apples');
    expect(createTranslator('ar', catalog, { numerals: 'arab' }).tChoice('site.apples', 12)).toBe('١٢ apples');
  });

  it('does not change English', () => {
    expect(createTranslator('en', catalog, { numerals: 'latn' }).tChoice('site.apples', 12)).toBe('12 apples');
  });
});

describe('French', () => {
  const fr = createTranslator('fr', catalog);

  it('treats 0 and 1 as singular, as Laravel does for fr', () => {
    expect(fr.tChoice('site.items', 0)).toBe('One item');
    expect(fr.tChoice('site.items', 1)).toBe('One item');
    expect(fr.tChoice('site.items', 2)).toBe('2 items');
  });

  it('keeps Latin digits in replacements', () => {
    expect(fr.tChoice('site.apples', 12)).toBe('12 apples');
  });
});

describe('normalizeLocale', () => {
  it('accepts every shipped locale and reads region tags by their language', () => {
    expect(normalizeLocale('fr')).toBe('fr');
    expect(normalizeLocale('fr-FR')).toBe('fr');
    expect(normalizeLocale('ar_LB')).toBe('ar');
    expect(normalizeLocale('en')).toBe('en');
  });

  it('falls back to English for anything else', () => {
    expect(normalizeLocale(null)).toBe('en');
    expect(normalizeLocale('')).toBe('en');
    expect(normalizeLocale('de')).toBe('en');
    expect(normalizeLocale('french')).toBe('en');
  });
});

describe('directionOf', () => {
  it('reads only Arabic right to left', () => {
    expect(directionOf('ar')).toBe('rtl');
    expect(directionOf('fr')).toBe('ltr');
    expect(directionOf('en')).toBe('ltr');
    expect(isRtl('fr')).toBe(false);
  });
});
