// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { contactFixture, registry } from '../../renderer/registry/marketing';
import { renderPageParts } from '../../renderer/render/templates';

/** The contact page as the server renders it. */
function mount(form: Record<string, unknown> = {}): HTMLFormElement {
  const entry = registry['marketing.contact'];
  const fixture = contactFixture();
  const props = { ...fixture, form: { ...fixture.form, values: {}, errors: {}, success: null, error: null, ...form } };
  document.documentElement.lang = 'en';
  document.documentElement.dir = 'ltr';
  document.body.innerHTML = renderPageParts(entry, props, { locale: 'en', dir: 'ltr' }).body;

  return document.querySelector<HTMLFormElement>('[data-contact-form]') as HTMLFormElement;
}

async function run(): Promise<void> {
  vi.resetModules();
  await import('./contact');
}

const field = (name: string) => document.querySelector<HTMLInputElement>(`[name="${name}"]`) as HTMLInputElement;
const feedback = (name: string) => (document.querySelector(`[data-field-feedback="${name}"]`) as HTMLElement).textContent;
const state = (name: string) => field(name).closest('.tl-contact-field')?.getAttribute('data-field-state');

function type(name: string, value: string): void {
  field(name).value = value;
  field(name).dispatchEvent(new Event('input', { bubbles: true }));
}

function fillValidForm(): void {
  type('name', 'Jane Therapist');
  type('email', 'jane@example.com');
  (field('enquiry_type') as unknown as HTMLSelectElement).value = 'other';
  type('subject', 'Question');
  type('message', 'A message that is long enough to pass.');
}

describe('contact form markup', () => {
  it('posts without script: hidden _token and _contact_token, the honeypot and example placeholders', () => {
    const form = mount();

    expect(form.method).toBe('post');
    expect(form.querySelector('input[type="hidden"][name="_token"]')?.getAttribute('value')).toBe('fixture-csrf');
    expect(form.querySelector('input[type="hidden"][name="_contact_token"]')?.getAttribute('value')).toBe('fixture-token');
    expect(form.querySelector('.tl-contact-honeypot input[name="website"]')).not.toBeNull();
    for (const name of ['name', 'email', 'subject', 'message']) {
      expect(field(name).placeholder).toBeTruthy();
      expect(field(name).value).toBe('');
      expect(new FormData(form).get(name)).toBe('');
    }
    expect(form.querySelector('textarea')?.getAttribute('rows')).toBe('3');
    expect(form.querySelector('textarea')?.getAttribute('aria-describedby')).toContain('contact-message-hint');
    expect(form.querySelector('#contact-message-hint')?.textContent).toBe('At least 20 characters');
    expect(form.querySelector('[data-message-count]')?.hasAttribute('hidden')).toBe(true);
    expect(document.getElementById('contact-message-heading')?.textContent).toBe('Send us a message');
    expect(document.getElementById('contact-details-heading')?.textContent).toBe('Contact information');
    expect(Array.from(form.querySelectorAll('[data-field-feedback]')).map((node) => node.getAttribute('data-field-feedback'))).toEqual(['name', 'email', 'phone', 'enquiry_type', 'subject', 'message']);
  });

  it('renders the flash, the summary and the old input of a failed no-JS post', () => {
    mount({ values: { name: 'Jane' }, errors: { message: 'Message must be at least 20 characters.' }, error: 'We could not send it.' });

    expect(field('name').value).toBe('Jane');
    expect(feedback('message')).toBe('Message must be at least 20 characters.');
    expect(document.querySelector('[data-validation-summary] a')?.getAttribute('href')).toBe('#contact-message');
    expect(document.querySelector('.tl-contact-alert--error[role="alert"] a[href^="mailto:"]')).not.toBeNull();
  });
});

describe('contact enhancement', () => {
  beforeEach(() => {
    mount();
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
  });

  it('waits until blur before showing errors and clears stale feedback on edit', async () => {
    await run();

    type('name', 'J');
    expect(feedback('name')).toBe('');
    expect(state('name')).toBeNull();
    field('name').dispatchEvent(new Event('blur'));
    expect(feedback('name')).toBe('Enter at least 2 characters for the name.');
    expect(state('name')).toBe('invalid');
    expect(field('name').getAttribute('aria-invalid')).toBe('true');

    type('name', 'Jane');
    expect(feedback('name')).toBe('');
    field('name').dispatchEvent(new Event('blur'));
    expect(state('name')).toBe('valid');
    expect(field('name').hasAttribute('aria-invalid')).toBe(false);
  });

  it('leaves an empty optional phone alone and checks the enquiry type on change', async () => {
    await run();

    document.getElementById('contact-phone')?.dispatchEvent(new Event('blur'));
    expect(state('phone')).toBeNull();
    field('enquiry_type').dispatchEvent(new Event('change', { bubbles: true }));
    expect(feedback('enquiry_type')).toBe('Choose the enquiry type that best matches your message.');
    (field('enquiry_type') as unknown as HTMLSelectElement).value = 'other';
    field('enquiry_type').dispatchEvent(new Event('change', { bubbles: true }));
    expect(state('enquiry_type')).toBe('valid');
  });

  it('counts restored and edited messages without reporting errors while typing', async () => {
    mount({ values: { message: 'Hello' } });
    await run();

    const count = document.querySelector<HTMLElement>('[data-message-count]');
    expect(count?.hidden).toBe(false);
    expect(count?.textContent).toBe('5 / 5000');
    type('message', 'Please help');
    expect(count?.textContent).toBe('11 / 5000');
    expect(feedback('message')).toBe('');
    field('message').dispatchEvent(new Event('blur'));
    expect(feedback('message')).toContain('20');
  });

  it('keeps an incomplete phone on the page with one error linked to the visible control', async () => {
    const send = vi.fn();
    vi.stubGlobal('fetch', send);
    await run();
    fillValidForm();

    const phone = document.querySelector<HTMLInputElement>('#contact-phone')!;
    phone.value = '123';
    phone.dispatchEvent(new Event('input', { bubbles: true }));
    expect(feedback('phone')).toBe('');
    phone.dispatchEvent(new Event('blur'));
    expect(feedback('phone')).toBe('Lebanese numbers need 7 or 8 digits.');
    expect(phone.getAttribute('aria-invalid')).toBe('true');
    expect(phone.getAttribute('aria-describedby')).toBe('contact-phone-error');
    phone.form?.dispatchEvent(new Event('submit', { cancelable: true }));
    expect(send).not.toHaveBeenCalled();
    expect(document.querySelector('[data-validation-summary] a')?.getAttribute('href')).toBe('#contact-phone');
    expect(document.activeElement?.id).toBe('contact-validation-summary');

    phone.value = '71234567';
    phone.dispatchEvent(new Event('input', { bubbles: true }));
    expect(field('phone').value).toBe('+96171234567');
    expect(phone.hasAttribute('aria-invalid')).toBe(false);
    expect(document.querySelector('[data-validation-summary]')).toBeNull();
  });

  it('returns focus on Escape and uses the selected country for phone checks', async () => {
    await run();
    const trigger = document.querySelector<HTMLButtonElement>('[data-static-flag-trigger]')!;
    const phone = document.querySelector<HTMLInputElement>('#contact-phone')!;
    trigger.click();
    expect(trigger.getAttribute('aria-expanded')).toBe('true');
    document.activeElement?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(document.activeElement).toBe(trigger);
    expect(trigger.getAttribute('aria-expanded')).toBe('false');

    trigger.click();
    document.querySelector<HTMLButtonElement>('[data-iso="US"]')?.click();
    expect(document.activeElement).toBe(phone);
    phone.value = '2125550100';
    phone.dispatchEvent(new Event('input', { bubbles: true }));
    phone.dispatchEvent(new Event('blur'));
    expect(field('phone').value).toBe('+12125550100');
    expect(feedback('phone')).toBe('');
  });

  it('submits JSON with the CSRF header, shows the success alert, empties the form and rotates the token', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({ ok: true, message: 'Thanks <span dir="ltr">TheraLink</span>.', token: 'next-token' }) });
    vi.stubGlobal('fetch', fetchMock);
    await run();

    fillValidForm();
    document.querySelector<HTMLFormElement>('[data-contact-form]')?.dispatchEvent(new Event('submit', { cancelable: true }));
    await vi.waitFor(() => expect(document.querySelector('.tl-contact-alert--success')).not.toBeNull());

    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit & { headers: Record<string, string> }];
    expect(url).toContain('/en/contact');
    expect(init.headers['X-CSRF-TOKEN']).toBe('fixture-csrf');
    expect(JSON.parse(init.body as string)).toMatchObject({ name: 'Jane Therapist', enquiry_type: 'other', website: '', _contact_token: 'fixture-token' });
    expect(document.querySelector('.tl-contact-alert--success')?.innerHTML).toContain('<span dir="ltr">TheraLink</span>');
    expect(field('name').value).toBe('');
    expect(field('_contact_token').value).toBe('next-token');
    expect(document.querySelector('[data-message-count]')?.textContent).toBe('0 / 5000');
    expect(document.querySelector('[data-submit-loader]')?.hasAttribute('hidden')).toBe(true);
  });

  it('shows a 422 as the summary and per-field errors', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 422, json: async () => ({ errors: { subject: ['Subject must be at least 3 characters.'] } }) }));
    await run();

    fillValidForm();
    document.querySelector<HTMLFormElement>('[data-contact-form]')?.dispatchEvent(new Event('submit', { cancelable: true }));
    await vi.waitFor(() => expect(document.querySelector('[data-validation-summary]')).not.toBeNull());

    expect(feedback('subject')).toBe('Subject must be at least 3 characters.');
    expect(document.querySelector('[data-validation-summary] a')?.getAttribute('href')).toBe('#contact-subject');
  });

  it('shows the rate-limit message with the mailto link on a 429', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 429, json: async () => ({ ok: false, message: 'Too many contact requests.' }) }));
    await run();

    fillValidForm();
    document.querySelector<HTMLFormElement>('[data-contact-form]')?.dispatchEvent(new Event('submit', { cancelable: true }));
    await vi.waitFor(() => expect(document.querySelector('.tl-contact-alert--error[data-contact-feedback]')).not.toBeNull());

    expect(document.querySelector('.tl-contact-alert--error')?.textContent).toContain('Too many contact requests.');
    expect(document.querySelector('.tl-contact-alert--error a')?.getAttribute('href')).toBe('mailto:info@theralink.cloud');
  });

  it('re-enables the button on pageshow', async () => {
    await run();
    const button = document.querySelector<HTMLButtonElement>('[data-contact-submit]') as HTMLButtonElement;
    button.disabled = true;
    document.querySelector<HTMLElement>('[data-submit-loader]')?.removeAttribute('hidden');

    window.dispatchEvent(new Event('pageshow'));

    expect(button.disabled).toBe(false);
    expect(document.querySelector('[data-submit-loader]')?.hasAttribute('hidden')).toBe(true);
  });
});
