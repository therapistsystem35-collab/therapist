// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registry } from '../../renderer/registry/marketing';
import { renderPageParts } from '../../renderer/render/templates';

const COUNTRIES = [
  { iso: 'LB', name: 'Lebanon', dial: '961', flag: 'https://flagcdn.com/24x18/lb.png' },
  { iso: 'US', name: 'United States', dial: '1', flag: 'https://flagcdn.com/24x18/us.png' },
  { iso: 'FR', name: 'France', dial: '33', flag: 'https://flagcdn.com/24x18/fr.png' },
];

/** The Home fixture as the server renders it: its waiting-list dialog holds an empty picker. */
function mountHome(): HTMLElement {
  const entry = registry['marketing.home'];
  document.documentElement.lang = 'en';
  document.documentElement.dir = 'ltr';
  document.body.innerHTML = renderPageParts(entry, entry.fixture, { locale: 'en', dir: 'ltr' }).body;

  return document.querySelector<HTMLElement>('[data-phone-country-static]') as HTMLElement;
}

const q = <T extends HTMLElement>(root: ParentNode, selector: string): T => root.querySelector(selector) as T;

async function load() {
  vi.resetModules();

  return import('./phonePicker');
}

function type(input: HTMLInputElement, value: string): void {
  input.value = value;
  input.dispatchEvent(new Event('input', { bubbles: true }));
}

describe('phone picker enhancement', () => {
  let root: HTMLElement;

  beforeEach(() => {
    root = mountHome();
  });

  afterEach(() => {
    document.body.innerHTML = '';
  });

  it('shows Lebanon before any list arrives, with a hidden E.164 input that posts as phone', () => {
    expect(q(root, '[data-static-dial]').textContent).toBe('+961');
    expect(q<HTMLInputElement>(root, '[data-static-hidden]').name).toBe('phone');
    expect(q<HTMLInputElement>(root, '[data-static-local]').name).toBe('');
    expect(q<HTMLInputElement>(root, '[data-static-local]').maxLength).toBe(10);
  });

  it('fills the panel from a list and keeps the selected country', async () => {
    const { enhancePhonePicker, renderOptions } = await load();
    enhancePhonePicker(root);
    renderOptions(root, COUNTRIES);

    const options = root.querySelectorAll('[data-static-flag-option]');
    expect(options).toHaveLength(3);
    expect(options[0].getAttribute('aria-selected')).toBe('true');
    expect(options[1].getAttribute('aria-selected')).toBe('false');
  });

  it('opens on the trigger, filters by name, code or dial, and closes on an outside click or Escape', async () => {
    const { enhancePhonePicker, renderOptions } = await load();
    enhancePhonePicker(root);
    renderOptions(root, COUNTRIES);
    const panel = q(root, '[data-static-flag-panel]');
    const search = q<HTMLInputElement>(root, '[data-static-flag-search]');
    const visible = () => Array.from(root.querySelectorAll<HTMLElement>('[data-static-flag-option]')).filter((option) => !option.hidden).map((option) => option.dataset.iso);

    expect(panel.hidden).toBe(true);
    q(root, '[data-static-flag-trigger]').click();
    expect(panel.hidden).toBe(false);
    expect(q(root, '[data-static-flag-trigger]').getAttribute('aria-expanded')).toBe('true');

    type(search, 'fran');
    expect(visible()).toEqual(['FR']);
    type(search, '+1');
    expect(visible()).toEqual(['LB', 'US']);
    type(search, '');
    expect(visible()).toEqual(['LB', 'US', 'FR']);

    document.body.click();
    expect(panel.hidden).toBe(true);

    q(root, '[data-static-flag-trigger]').click();
    root.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(panel.hidden).toBe(true);
  });

  it('keeps the hidden value in E.164 as the country and digits change, and drops the Lebanese trunk zero', async () => {
    const { enhancePhonePicker, renderOptions } = await load();
    enhancePhonePicker(root);
    renderOptions(root, COUNTRIES);
    const local = q<HTMLInputElement>(root, '[data-static-local]');
    const hidden = q<HTMLInputElement>(root, '[data-static-hidden]');

    type(local, '71234567');
    expect(local.value).toBe('71 234 567');
    expect(hidden.value).toBe('+96171234567');

    type(local, '03123456');
    expect(hidden.value).toBe('+9613123456');

    q(root, '[data-static-flag-trigger]').click();
    q(root, '[data-iso="US"]').click();
    expect(q(root, '[data-static-dial]').textContent).toBe('+1');
    expect(q<HTMLImageElement>(root, '[data-static-flag-trigger] [data-static-flag]').alt).toBe('United States');
    expect(hidden.value).toBe('+103123456');
    expect(local.maxLength).toBeGreaterThan(10);
  });

  it('shows the Lebanese digits error from tl-i18n on blur, and clears it once the number is complete', async () => {
    const { enhancePhonePicker, renderOptions } = await load();
    enhancePhonePicker(root);
    renderOptions(root, COUNTRIES);
    const local = q<HTMLInputElement>(root, '[data-static-local]');
    const error = q(root, '[data-static-local-error]');

    type(local, '12345');
    local.dispatchEvent(new Event('blur'));
    expect(error.hidden).toBe(false);
    expect(error.textContent).toBe('Lebanese numbers need 7 or 8 digits.');
    expect(local.getAttribute('aria-invalid')).toBe('true');

    type(local, '71234567');
    local.dispatchEvent(new Event('blur'));
    expect(error.hidden).toBe(true);
    expect(local.hasAttribute('aria-invalid')).toBe(false);
  });

  it('replaces a flag that fails to load with a transparent pixel', async () => {
    const { enhancePhonePicker, renderOptions } = await load();
    enhancePhonePicker(root);
    renderOptions(root, COUNTRIES);
    const flag = q<HTMLImageElement>(root, '[data-static-flag-option] img');

    flag.dispatchEvent(new Event('error'));
    expect(flag.classList.contains('flag-select__flag--fallback')).toBe(true);
    expect(flag.src.startsWith('data:image/png')).toBe(true);
  });

  it('enhances a picker once', async () => {
    const { enhancePhonePicker, enhancePhonePickers } = await load();
    enhancePhonePicker(root);
    enhancePhonePickers(document);
    q(root, '[data-static-flag-trigger]').click();

    expect(q(root, '[data-static-flag-panel]').hidden).toBe(false);
  });
});
