/*
 * Site enhancement: the phone country picker (vanilla TypeScript, no React). The static-picker half of production's
 * public/js/shared/flag-searchable-select.js, against the same data-static-* hooks, with two changes: the Alpine wrapper
 * is gone (the markup is enhanced by calling enhancePhonePicker), and the option buttons are looked up when used, so a
 * panel that starts empty can be filled by renderOptions (Home loads the list when the waiting-list dialog first opens;
 * Contact ships every option in the HTML and enhances at once).
 *
 * Markup: site/marketing/phone/PhonePicker.tsx. Strings: the `tl-i18n` JSON script (`lebaneseDigitsError`).
 */

/** 1x1 transparent PNG, so a failed flag never shows a broken-image glyph (production's FLAG_FALLBACK_SRC). */
const FLAG_FALLBACK_SRC = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO5X2ZkAAAAASUVORK5CYII=';

export interface PhoneCountry {
  iso: string;
  name: string;
  dial: string;
  label?: string;
  flag: string;
}

const READY = 'phoneCountryStaticInitialized';
const refreshers = new WeakMap<HTMLElement, () => void>();

function stripLebanonTrunkZero(digits: string): string {
  return digits.charAt(0) === '0' ? digits.slice(1) : digits;
}

/** A 7-digit Lebanese number is typed nationally with a leading 0 (1844622 becomes 01844622). */
function padLebanonLocalDisplay(input: string): string {
  const digits = input.replace(/\D/g, '');

  return digits.length === 7 && digits.charAt(0) !== '0' ? `0${digits}` : digits;
}

export function lebanonLocalIsComplete(input: string): boolean {
  const nsn = stripLebanonTrunkZero(input.replace(/\D/g, ''));

  return nsn.length >= 7 && nsn.length <= 8;
}

function formatLebanonLocalGrouped(input: string): string {
  const digits = input.replace(/\D/g, '');

  if (digits.length <= 2) {
    return digits;
  }
  if (digits.length <= 5) {
    return `${digits.slice(0, 2)} ${digits.slice(2)}`;
  }
  if (digits.length <= 7) {
    return `${digits.slice(0, 2)} ${digits.slice(2, 5)} ${digits.slice(5)}`;
  }

  return `${digits.slice(0, 2)} ${digits.slice(2, 5)} ${digits.slice(5, 8)}`;
}

function formatIntlLocalGrouped(input: string): string {
  const digits = input.replace(/\D/g, '');

  if (digits === '') {
    return '';
  }

  const parts: string[] = [];
  for (let i = 0; i < digits.length; i += 3) {
    parts.push(digits.slice(i, i + 3));
  }

  if (parts.length > 1 && parts[parts.length - 1].length === 1) {
    const last = parts.pop() as string;
    const previous = parts.pop() as string;
    parts.push(previous + last);
  }

  return parts.join(' ');
}

function formatLocalGrouped(iso: string, digits: string): string {
  return iso === 'LB' ? formatLebanonLocalGrouped(digits) : formatIntlLocalGrouped(digits);
}

function localMaxLengthFor(iso: string, dial: string): number {
  return iso === 'LB' ? 8 : Math.max(1, 15 - dial.length);
}

function e164For(country: PhoneCountry | null, local: string, iso: string): string {
  let digits = local.replace(/\D/g, '');

  if (iso === 'LB' || country?.iso === 'LB') {
    digits = stripLebanonTrunkZero(digits);
  }

  return country !== null && digits !== '' ? `+${country.dial}${digits}` : '';
}

let strings: Record<string, string> | null = null;

/** The `tl-i18n` JSON script, read once (the keys production's window.TL_I18N had). */
function i18n(key: string, fallback: string): string {
  if (strings === null) {
    try {
      strings = JSON.parse(document.getElementById('tl-i18n')?.textContent ?? '{}') as Record<string, string>;
    } catch {
      strings = {};
    }
  }

  return strings[key] ?? fallback;
}

function onFlagError(event: Event): void {
  const flag = event.target;

  if (!(flag instanceof HTMLImageElement) || flag.dataset.flagFallbackApplied === '1') {
    return;
  }

  flag.dataset.flagFallbackApplied = '1';
  flag.classList.add('flag-select__flag--fallback');
  flag.alt = '';
  flag.src = FLAG_FALLBACK_SRC;
}

function countryOf(button: HTMLElement): PhoneCountry {
  return { iso: button.dataset.iso ?? '', name: button.dataset.name ?? '', dial: button.dataset.dial ?? '', flag: button.dataset.flag ?? '' };
}

/** Builds one option row, the same markup as PhonePicker.tsx. */
function optionButton(country: PhoneCountry): HTMLButtonElement {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'flag-select__option';
  button.setAttribute('data-static-flag-option', '');
  button.dataset.iso = country.iso;
  button.dataset.name = country.name;
  button.dataset.dial = country.dial;
  button.dataset.flag = country.flag;
  button.setAttribute('role', 'option');
  button.setAttribute('aria-selected', 'false');

  const flag = document.createElement('img');
  flag.className = 'flag-select__flag';
  flag.src = country.flag;
  flag.alt = country.name;
  flag.loading = 'lazy';
  flag.decoding = 'async';
  flag.setAttribute('data-static-flag', '');

  const main = document.createElement('span');
  main.className = 'flag-select__option-main';
  main.textContent = country.name;

  const meta = document.createElement('span');
  meta.className = 'flag-select__option-meta';
  meta.dir = 'ltr';
  meta.textContent = `+${country.dial}`;

  button.append(flag, main, meta);

  return button;
}

/** Fills the panel from a list (Home's lazy path). The picker, if already enhanced, picks the rows up at once. */
export function renderOptions(root: HTMLElement, countries: PhoneCountry[]): void {
  const list = root.querySelector('[data-static-flag-options]');

  if (list === null) {
    return;
  }

  list.replaceChildren(...countries.map(optionButton));
  refreshers.get(root)?.();
}

/** Turns one phone-country-input--static block into a working picker. Safe to call twice. */
export function enhancePhonePicker(root: HTMLElement): void {
  if (root.dataset[READY] === '1') {
    return;
  }
  root.dataset[READY] = '1';

  const trigger = root.querySelector<HTMLButtonElement>('[data-static-flag-trigger]');
  const panel = root.querySelector<HTMLElement>('[data-static-flag-panel]');
  const search = root.querySelector<HTMLInputElement>('[data-static-flag-search]');
  const localInput = root.querySelector<HTMLInputElement>('[data-static-local]');
  const hidden = root.querySelector<HTMLInputElement>('[data-static-hidden]');
  const error = root.querySelector<HTMLElement>('[data-static-local-error]');

  const optionButtons = (): HTMLElement[] => Array.from(root.querySelectorAll<HTMLElement>('[data-static-flag-option]'));
  const triggerFlag = (): HTMLImageElement | null => root.querySelector('[data-static-flag-trigger] [data-static-flag]');
  const triggerDial = (): HTMLElement | null => root.querySelector('[data-static-dial]');

  let selectedIso = root.getAttribute('data-selected-iso') || 'LB';
  let local = (root.getAttribute('data-local') ?? '').replace(/\D/g, '');
  // What the trigger already shows (server markup), so a picker with no options still knows its country.
  let selected: PhoneCountry | null = {
    iso: selectedIso,
    name: triggerFlag()?.alt ?? '',
    dial: (triggerDial()?.textContent ?? '').replace(/\D/g, ''),
    flag: triggerFlag()?.getAttribute('src') ?? '',
  };

  if (selectedIso === 'LB') {
    local = padLebanonLocalDisplay(local);
  }

  function findCountry(iso: string): PhoneCountry | null {
    const button = optionButtons().find((option) => option.dataset.iso === iso);

    return button !== undefined ? countryOf(button) : null;
  }

  function resetFlagSearch(): void {
    if (search !== null) {
      search.value = '';
    }
    optionButtons().forEach((button) => {
      button.hidden = false;
    });
  }

  function filterFlagOptions(query: string): void {
    const normalized = query.trim().toLowerCase().replace(/^\+/, '');

    optionButtons().forEach((button) => {
      if (normalized === '') {
        button.hidden = false;

        return;
      }

      const haystack = [button.dataset.iso, button.dataset.name, button.dataset.dial].join(' ').toLowerCase();
      button.hidden = !haystack.includes(normalized);
    });
  }

  function setOpen(open: boolean): void {
    if (panel === null || trigger === null) {
      return;
    }

    panel.hidden = !open;
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    resetFlagSearch();

    if (open) {
      search?.focus();
    }
  }

  function syncFlagUi(): void {
    const flag = triggerFlag();
    const dial = triggerDial();

    if (flag !== null && selected !== null) {
      flag.src = selected.flag;
      flag.alt = selected.name;
      flag.dataset.flagFallbackApplied = '';
    }

    if (dial !== null && selected !== null) {
      dial.textContent = `+${selected.dial}`;
    }

    optionButtons().forEach((button) => {
      button.setAttribute('aria-selected', button.dataset.iso === selectedIso ? 'true' : 'false');
    });

    if (localInput !== null && selected !== null) {
      const digitMax = localMaxLengthFor(selectedIso, selected.dial);
      localInput.maxLength = formatLocalGrouped(selectedIso, ''.padStart(digitMax, '9')).length;
    }
  }

  function clampLocal(): void {
    let digits = local.replace(/\D/g, '');
    const max = localMaxLengthFor(selectedIso, selected?.dial ?? '');

    if (digits.length > max) {
      digits = digits.slice(0, max);
    }

    local = digits;

    if (localInput !== null) {
      localInput.value = formatLocalGrouped(selectedIso, digits);
    }
  }

  function syncHidden(): void {
    if (hidden === null) {
      return;
    }

    const value = e164For(selected, local, selectedIso);
    const changed = hidden.value !== value;
    hidden.value = value;
    hidden.dataset.lebanonPhoneE164 = value;
    if (changed) {
      hidden.dispatchEvent(new Event('input', { bubbles: true }));
    }
  }

  function validateLocal(): boolean {
    const invalid = selectedIso === 'LB' && local.length > 0 && !lebanonLocalIsComplete(local);

    if (error !== null) {
      error.textContent = invalid ? i18n('lebaneseDigitsError', 'Lebanese numbers need 7 or 8 digits.') : '';
      error.hidden = !invalid;
    }

    if (localInput !== null) {
      if (invalid) {
        localInput.setAttribute('aria-invalid', 'true');
      } else if (hidden === null || hidden.getAttribute('aria-invalid') !== 'true') {
        localInput.removeAttribute('aria-invalid');
      }
    }

    return !invalid;
  }

  function syncAll(validate: boolean): void {
    clampLocal();

    // Forms with their own feedback region handle validation on blur and submit.
    if (validate && error) {
      validateLocal();
    }

    syncHidden();
  }

  trigger?.addEventListener('click', () => setOpen(panel !== null && panel.hidden !== false));

  if (search !== null) {
    search.addEventListener('input', () => filterFlagOptions(search.value));
    search.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
      }
    });
    search.addEventListener('click', (event) => event.stopPropagation());
    search.addEventListener('mousedown', (event) => event.stopPropagation());
  }

  // One listener for every row, so rows added by renderOptions need no wiring.
  panel?.addEventListener('click', (event) => {
    const button = (event.target as Element).closest<HTMLElement>('[data-static-flag-option]');

    if (button === null) {
      return;
    }

    selectedIso = button.dataset.iso || selectedIso;
    root.dataset.selectedIso = selectedIso;
    selected = findCountry(selectedIso) ?? selected;
    setOpen(false);
    syncFlagUi();
    syncAll(false);
    localInput?.focus();
  });

  if (localInput !== null) {
    localInput.addEventListener('input', () => {
      let digits = localInput.value.replace(/\D/g, '');
      const max = localMaxLengthFor(selectedIso, selected?.dial ?? '');

      if (digits.length > max) {
        digits = digits.slice(0, max);
      }

      local = digits;
      localInput.value = formatLocalGrouped(selectedIso, digits);
      syncAll(false);
    });

    localInput.addEventListener('blur', () => {
      let digits = localInput.value.replace(/\D/g, '');

      if (selectedIso === 'LB') {
        digits = padLebanonLocalDisplay(digits);
      }

      local = digits;
      localInput.value = formatLocalGrouped(selectedIso, digits);
      syncAll(true);
    });
  }

  document.addEventListener('click', (event) => {
    if (!root.contains(event.target as Node)) {
      setOpen(false);
    }
  });

  root.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && panel && !panel.hidden) {
      setOpen(false);
      trigger?.focus();
    }
  });

  // Image errors do not bubble, but they do pass the capture phase.
  root.addEventListener('error', onFlagError, true);

  refreshers.set(root, () => {
    selected = findCountry(selectedIso) ?? selected;
    syncFlagUi();
  });

  syncFlagUi();
  syncAll(false);
}

/** Enhances every picker under `scope` (Contact calls this on load). */
export function enhancePhonePickers(scope: ParentNode = document): void {
  scope.querySelectorAll<HTMLElement>('[data-phone-country-static]').forEach(enhancePhonePicker);
}
