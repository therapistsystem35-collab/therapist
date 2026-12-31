/**
 * Phone helpers: national-number formatting (Lebanon rules) and the E.164 split of
 * App\Domains\Patients\Support\PhoneCountryHelper::split() (E.164 → country + local).
 */

export interface PhoneCountryOption {
  iso: string;
  name: string;
  dial: string;
  label?: string;
  example?: string;
  flag: string;
  pinned?: boolean;
  searchText?: string;
}

/** A flag picker row: a phone country (with `dial`) or a nationality (without). */
export type FlagOption = Omit<PhoneCountryOption, 'dial'> & { dial?: string };

export const DEFAULT_PHONE_ISO = 'LB';

/** 1x1 transparent PNG — a failed flag never shows a broken-image glyph. */
export const FLAG_FALLBACK_SRC =
  'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO5X2ZkAAAAASUVORK5CYII=';

export function stripLebanonTrunkZero(digits: string): string {
  const value = String(digits || '');
  return value.charAt(0) === '0' ? value.slice(1) : value;
}

/** 7-digit Lebanon NSN is typed nationally with a leading 0 (1844622 → 01844622). */
export function padLebanonLocalDisplay(digits: string): string {
  const value = String(digits || '').replace(/\D/g, '');
  return value.length === 7 && value.charAt(0) !== '0' ? `0${value}` : value;
}

export function lebanonLocalIsComplete(digits: string): boolean {
  const nsn = stripLebanonTrunkZero(String(digits || '').replace(/\D/g, ''));
  return nsn.length >= 7 && nsn.length <= 8;
}

export function formatLebanonLocalGrouped(digits: string): string {
  const value = String(digits || '').replace(/\D/g, '');
  if (value.length <= 2) {
    return value;
  }
  if (value.length <= 5) {
    return `${value.slice(0, 2)} ${value.slice(2)}`;
  }
  if (value.length <= 7) {
    return `${value.slice(0, 2)} ${value.slice(2, 5)} ${value.slice(5)}`;
  }
  return `${value.slice(0, 2)} ${value.slice(2, 5)} ${value.slice(5, 8)}`;
}

export function formatIntlLocalGrouped(digits: string): string {
  const value = String(digits || '').replace(/\D/g, '');
  if (value === '') {
    return '';
  }
  const parts: string[] = [];
  for (let i = 0; i < value.length; i += 3) {
    parts.push(value.slice(i, i + 3));
  }
  if (parts.length > 1 && parts[parts.length - 1].length === 1) {
    const last = parts.pop() as string;
    const previous = parts.pop() as string;
    parts.push(previous + last);
  }
  return parts.join(' ');
}

export function formatLocalGrouped(iso: string, digits: string): string {
  return iso === 'LB' ? formatLebanonLocalGrouped(digits) : formatIntlLocalGrouped(digits);
}

/** Display formatting for a stored phone (window.theralinkFormatTelInputDisplay). */
export function formatTelInputDisplay(value: string | null | undefined): string {
  const trimmed = String(value || '').trim();
  if (trimmed === '') {
    return '';
  }
  const compact = trimmed.replace(/\s+/g, '');
  if (compact.charAt(0) === '+') {
    if (/^\+961\d{7,8}$/.test(compact)) {
      const subscriber = compact.slice(4);
      return /^3\d{6}$/.test(subscriber)
        ? `+961 ${formatLebanonLocalGrouped(`0${subscriber}`)}`
        : `+961 ${formatLebanonLocalGrouped(subscriber)}`;
    }
    if (compact.indexOf('+961') === 0) {
      return trimmed;
    }
    const intl = compact.match(/^\+(\d{1,3})(\d+)$/);
    return intl ? `+${intl[1]} ${formatIntlLocalGrouped(intl[2])}` : trimmed;
  }
  if (/^\d{8}$/.test(compact) || /^\d{7}$/.test(compact)) {
    return formatLebanonLocalGrouped(compact);
  }
  return trimmed;
}

/** Max local digits: 8 for Lebanon, else 15 − dial length (E.164 max). */
export function localMaxLength(iso: string, option: PhoneCountryOption | null): number {
  if (iso === 'LB') {
    return 8;
  }
  return Math.max(1, 15 - String(option?.dial ?? '').length);
}

export function localDisplayMaxLength(iso: string, option: PhoneCountryOption | null): number {
  return formatLocalGrouped(iso, ''.padStart(localMaxLength(iso, option), '9')).length;
}

export function clampLocalDigits(digits: string, iso: string, option: PhoneCountryOption | null): string {
  const max = localMaxLength(iso, option);
  // "071 123 456": the trunk 0 before a full Lebanese mobile must not push its last digit out.
  const trimmed = iso === 'LB' && digits.length > max && digits.startsWith('0') ? digits.slice(1) : digits;
  return trimmed.length > max ? trimmed.slice(0, max) : trimmed;
}

export function e164For(option: PhoneCountryOption | null, local: string, iso: string): string {
  let digits = String(local || '').replace(/\D/g, '');
  if (iso === 'LB' || option?.iso === 'LB') {
    digits = stripLebanonTrunkZero(digits);
  }
  return option && digits ? `+${option.dial}${digits}` : '';
}

/** PhoneCountryHelper::dialDefaults(): first ISO per dial code, with +1 → US, +7 → RU, +44 → GB. */
function dialDefaults(options: PhoneCountryOption[]): Map<string, string> {
  const map = new Map<string, string>();
  for (const option of options) {
    if (!map.has(option.dial)) {
      map.set(option.dial, option.iso);
    }
  }
  map.set('1', 'US');
  map.set('7', 'RU');
  map.set('44', 'GB');
  return map;
}

export interface PhoneSplit {
  iso: string;
  local: string;
}

/**
 * E.164 (or a Lebanese national number) → selected country + local display digits.
 * Mirrors PhoneCountryHelper::split(): longest matching dial code wins; Lebanon locals are
 * shown with the national trunk 0 when 7 digits.
 */
export function splitPhone(value: string | null | undefined, options: PhoneCountryOption[]): PhoneSplit {
  const clean = String(value ?? '').replace(/[^\d+]/g, '');
  if (clean === '' || clean === '+') {
    return { iso: DEFAULT_PHONE_ISO, local: '' };
  }
  if (!clean.startsWith('+')) {
    return /^\d{7,8}$/.test(clean) ? { iso: DEFAULT_PHONE_ISO, local: clean } : { iso: DEFAULT_PHONE_ISO, local: '' };
  }
  const digits = clean.slice(1);
  if (digits === '') {
    return { iso: DEFAULT_PHONE_ISO, local: '' };
  }
  const defaults = dialDefaults(options);
  const dials = Array.from(defaults.keys()).sort((a, b) => b.length - a.length);
  for (const dial of dials) {
    if (!digits.startsWith(dial)) {
      continue;
    }
    const iso = defaults.get(dial);
    if (!iso) {
      continue;
    }
    let local = digits.slice(dial.length);
    if (iso === DEFAULT_PHONE_ISO) {
      local = padLebanonLocalDisplay(local);
    }
    return { iso, local };
  }
  return { iso: DEFAULT_PHONE_ISO, local: '' };
}

/** Typed or pasted with a country code ("+961 …", "00961 …"). */
export function looksInternational(typed: string): boolean {
  return /^\s*\(?\s*(\+|00)/.test(typed);
}

/** "+…" with digits only, from either way of writing a country code. */
export function internationalE164(typed: string): string {
  const digits = typed.replace(/\D/g, '');

  return `+${/^\s*\(?\s*00/.test(typed) ? digits.slice(2) : digits}`;
}

/**
 * The country and national digits of a number written with its country code, once enough of it is there and
 * the country is offered; else null. Lebanon is also read without the "+" ("961 71 123 456").
 */
export function splitInternational(typed: string, options: PhoneCountryOption[], currentIso: string): PhoneSplit | null {
  const digits = typed.replace(/\D/g, '');
  const bare961 = currentIso === DEFAULT_PHONE_ISO && /^961\d{7,8}$/.test(digits);
  if (!looksInternational(typed) && !bare961) {
    return null;
  }
  const full = bare961 ? digits : internationalE164(typed).slice(1);
  const match = [...options].sort((a, b) => b.dial.length - a.dial.length).find((option) => full.startsWith(option.dial));
  if (!match || full.length - match.dial.length < 6) {
    return null;
  }
  const national = full.slice(match.dial.length);

  return { iso: match.iso, local: clampLocalDigits(national, match.iso, match) };
}

export function optionMatchesQuery(
  option: { name?: string; label?: string; meta?: string; dial?: string; searchText?: string },
  query: string,
): boolean {
  if (option.searchText && String(option.searchText).includes(query)) {
    return true;
  }
  return (
    String(option.name || '').toLowerCase().includes(query) ||
    String(option.label || '').toLowerCase().includes(query) ||
    String(option.meta || '').toLowerCase().includes(query) ||
    String(option.dial || '').includes(query.replace(/^\+/, ''))
  );
}

/** onError handler for flag <img>: swap to a transparent pixel once. */
export function onFlagError(event: { currentTarget: HTMLImageElement }): void {
  const el = event.currentTarget;
  if (el.dataset.flagFallbackApplied === '1') {
    return;
  }
  el.dataset.flagFallbackApplied = '1';
  el.classList.add('flag-select__flag--fallback');
  el.alt = '';
  el.src = FLAG_FALLBACK_SRC;
}

/** The local number shown for a freshly split value: clamped, a 7-digit Lebanese local padded with its 0, then grouped. */
export function initialLocalDisplay(split: PhoneSplit, options: PhoneCountryOption[]): string {
  const option = options.find((item) => item.iso === split.iso) ?? null;
  let digits = clampLocalDigits(split.local.replace(/\D/g, ''), split.iso, option);
  if (split.iso === 'LB') {
    digits = clampLocalDigits(padLebanonLocalDisplay(digits), split.iso, option);
  }

  return formatLocalGrouped(split.iso, digits);
}

/** The local number once the field loses focus (a Lebanese local gets its 0), and whether it is a too-short Lebanese number. */
export function localOnBlur(local: string, iso: string, option: PhoneCountryOption | null): { formatted: string; lebaneseIncomplete: boolean } {
  let digits = local.replace(/\D/g, '');
  if (iso === 'LB') {
    digits = clampLocalDigits(padLebanonLocalDisplay(digits), iso, option);
  }

  return {
    formatted: formatLocalGrouped(iso, digits),
    lebaneseIncomplete: iso === 'LB' && digits.length > 0 && !lebanonLocalIsComplete(digits),
  };
}
