// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { contactFixture, registry } from '../../renderer/registry/marketing';
import { renderPageParts } from '../../renderer/render/templates';

function mountContact(): HTMLElement {
  const entry = registry['marketing.contact'];
  const fixture = contactFixture();
  fixture.form.phoneCountries.push({ iso: 'FR', name: 'France', dial: '33', label: 'France +33', flag: 'https://flagcdn.com/24x18/fr.png' });
  document.documentElement.lang = 'en';
  document.documentElement.dir = 'ltr';
  document.body.innerHTML = renderPageParts(entry, fixture, { locale: 'en', dir: 'ltr' }).body;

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
    root = mountContact();
  });

  afterEach(() => {
    document.body.innerHTML = '';
  });

  it('defaults to Lebanon, with a hidden E.164 input that posts as phone', () => {
    expect(q(root, '[data-static-dial]').textContent).toBe('+961');
    expect(q<HTMLInputElement>(root, '[data-static-hidden]').name).toBe('phone');
    expect(q<HTMLInputElement>(root, '[data-static-local]').name).toBe('');
    expect(q<HTMLInputElement>(root, '[data-static-local]').maxLength).toBe(10);
  });

  it('renders country options and keeps the selected country', async () => {
    const { enhancePhonePicker } = await load();
    enhancePhonePicker(root);

    const options = root.querySelectorAll('[data-static-flag-option]');
    expect(options).toHaveLength(3);
    expect(options[0].getAttribute('aria-selected')).toBe('true');
    expect(options[1].getAttribute('aria-selected')).toBe('false');
  });

  it('opens on the trigger, filters by name, code or dial, and closes on an outside click or Escape', async () => {
    const { enhancePhonePicker } = await load();
    enhancePhonePicker(root);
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
    const { enhancePhonePicker } = await load();
    enhancePhonePicker(root);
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

  it('replaces a flag that fails to load with a transparent pixel', async () => {
    const { enhancePhonePicker } = await load();
    enhancePhonePicker(root);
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
