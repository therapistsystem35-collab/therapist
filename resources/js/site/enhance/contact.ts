/** Progressive enhancement for the public contact form. Without JS the form is a plain POST. */
import { enhancePhonePickers, lebanonLocalIsComplete } from './phonePicker';

type I18n = Record<string, string>;
type FieldName = 'name' | 'email' | 'phone' | 'enquiry_type' | 'subject' | 'message';
type Control = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;
type Parts = { field: Control; wrapper: Element | null; feedback: Element | null };
type Validator = (value: string, field: Control, i18n: I18n) => string;

const FIELD_CONFIG: Record<FieldName, Validator> = {
  name: (value, _field, i18n) => (value.length < 2 ? i18n.nameMin || 'Enter at least 2 characters for the name.' : ''),
  email: (value, field, i18n) => {
    if (!value) {
      return i18n.emailRequired || 'Enter an email address so we can reply.';
    }

    return field.validity.typeMismatch ? i18n.emailInvalid || 'Enter a valid email address.' : '';
  },
  phone: (value, field, i18n) => {
    if (!value) {
      return '';
    }

    const picker = field.closest<HTMLElement>('[data-phone-country-static]');
    if (picker?.dataset.selectedIso === 'LB') {
      return lebanonLocalIsComplete(value) ? '' : i18n.lebaneseDigitsError || 'Lebanese numbers need 7 or 8 digits.';
    }

    const number = picker?.querySelector<HTMLInputElement>('[data-static-hidden]')?.value ?? value;
    return number.replace(/\D/g, '').length < 7 ? i18n.phoneMin || 'If you include a phone number, use at least 7 digits.' : '';
  },
  enquiry_type: (value, _field, i18n) => (!value ? i18n.enquiryTypeRequired || 'Choose the enquiry type that best matches your message.' : ''),
  subject: (value, _field, i18n) => (value.length < 3 ? i18n.subjectMin || 'Enter a subject with at least 3 characters.' : ''),
  message: (value, field, i18n) => (value.length < (field as HTMLTextAreaElement).minLength ? i18n.messageMin || 'Enter at least 20 characters.' : ''),
};

const NAMES = Object.keys(FIELD_CONFIG) as FieldName[];

/** The server holds a fresh token for at least this long before it accepts it (ContactFormProtection). */
const TOKEN_MIN_AGE_MS = 2200;

const ICON_SUCCESS = 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z';
const ICON_ERROR =
  'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z';

function focusFeedback(): void {
  const target = document.querySelector<HTMLElement>('[data-validation-summary]') ?? document.querySelector<HTMLElement>('[data-contact-feedback]');

  target?.focus({ preventScroll: false });
}

function enableSubmit(form: HTMLFormElement, i18n: I18n): void {
  const button = form.querySelector<HTMLButtonElement>('[data-contact-submit]');
  const label = form.querySelector('[data-submit-label]');
  const spinner = form.querySelector<HTMLElement>('[data-submit-loader]');

  if (button) {
    button.disabled = false;
    button.removeAttribute('aria-disabled');
  }

  if (label) {
    label.textContent = i18n.submitLabel || 'Send message';
  }

  if (spinner) {
    spinner.hidden = true;
  }
}

function getFieldElements(form: HTMLFormElement, name: string): Parts | null {
  const field = form.querySelector<Control>(name === 'phone' ? '[data-static-local]' : `[name="${name}"]`);

  if (!field) {
    return null;
  }

  return { field, wrapper: field.closest('.tl-contact-field'), feedback: form.querySelector(`[data-field-feedback="${name}"]`) };
}

function setFieldState(parts: Parts | null, state: string, message: string): void {
  if (!parts) {
    return;
  }

  if (parts.wrapper) {
    if (state) {
      parts.wrapper.setAttribute('data-field-state', state);
    } else {
      parts.wrapper.removeAttribute('data-field-state');
    }
  }

  if (parts.feedback) {
    parts.feedback.textContent = message;
  }

  if (state === 'invalid') {
    parts.field.setAttribute('aria-invalid', 'true');
  } else {
    parts.field.removeAttribute('aria-invalid');
  }
}

function validateField(parts: Parts, name: FieldName, i18n: I18n): string {
  const value = parts.field.value.trim();
  const message = FIELD_CONFIG[name](value, parts.field, i18n);
  setFieldState(parts, message ? 'invalid' : value ? 'valid' : '', message);

  return message;
}

function updateMessageCount(form: HTMLFormElement): void {
  const message = form.querySelector<HTMLTextAreaElement>('#contact-message');
  const count = form.querySelector<HTMLElement>('[data-message-count]');

  if (message && count) {
    count.textContent = `${message.value.length} / ${message.maxLength}`;
    count.hidden = false;
  }
}

/* ---- the JSON submit ---- */

type Reply = { ok?: boolean; reload?: boolean; message?: string; token?: string; errors?: Record<string, string[] | string> };

function el<K extends keyof HTMLElementTagNameMap>(tag: K, className?: string): HTMLElementTagNameMap[K] {
  const node = document.createElement(tag);

  if (className) {
    node.className = className;
  }

  return node;
}

function icon(path: string): SVGElement {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  const d = document.createElementNS('http://www.w3.org/2000/svg', 'path');

  svg.setAttribute('class', 'tl-contact-icon');
  svg.setAttribute('width', '20');
  svg.setAttribute('height', '20');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('fill', 'none');
  svg.setAttribute('stroke', 'currentColor');
  svg.setAttribute('stroke-width', '1.5');
  svg.setAttribute('aria-hidden', 'true');
  d.setAttribute('stroke-linecap', 'round');
  d.setAttribute('stroke-linejoin', 'round');
  d.setAttribute('d', path);
  svg.append(d);

  return svg;
}

/** A translation line whose only markup is `<span dir="ltr">…</span>` (TheraLink in Arabic copy), as nodes. */
function richText(text: string): Node[] {
  const nodes: Node[] = [];
  let last = 0;

  for (const match of text.matchAll(/<span dir="ltr">([\s\S]*?)<\/span>/g)) {
    const index = match.index ?? 0;

    if (index > last) {
      nodes.push(document.createTextNode(text.slice(last, index)));
    }

    const span = el('span');
    span.dir = 'ltr';
    span.textContent = match[1];
    nodes.push(span);
    last = index + match[0].length;
  }

  if (last < text.length) {
    nodes.push(document.createTextNode(text.slice(last)));
  }

  return nodes;
}

function clearAlerts(panel: Element): void {
  panel.querySelectorAll('[data-contact-feedback], [data-validation-summary]').forEach((node) => node.remove());
}

function showAlert(form: HTMLFormElement, node: HTMLElement): void {
  const panel = form.parentElement;

  if (!panel) {
    return;
  }

  clearAlerts(panel);
  panel.insertBefore(node, form);
  node.focus({ preventScroll: false });
}

function successAlert(message: string): HTMLElement {
  const alert = el('div', 'tl-contact-alert tl-contact-alert--success');
  const text = el('p');

  alert.setAttribute('role', 'status');
  alert.setAttribute('aria-live', 'polite');
  alert.tabIndex = -1;
  alert.setAttribute('data-contact-feedback', '');
  text.append(...richText(message));
  alert.append(icon(ICON_SUCCESS), text);

  return alert;
}

/** `$visibleContactError` of production: the message, then the mailto link. */
function failureAlert(message: string, i18n: I18n): HTMLElement {
  const alert = el('div', 'tl-contact-alert tl-contact-alert--error');
  const text = el('p');
  const link = el('a');
  const address = el('span');

  alert.setAttribute('role', 'alert');
  alert.setAttribute('aria-live', 'assertive');
  alert.tabIndex = -1;
  alert.setAttribute('data-contact-feedback', '');
  link.href = `mailto:${i18n.email ?? ''}`;
  address.dir = 'ltr';
  address.textContent = i18n.email ?? '';
  link.append(`${i18n.errorEmailPrefix ?? ''} `, address);
  text.append(`${message} `, link);
  alert.append(icon(ICON_ERROR), text);

  return alert;
}

function summaryAlert(messages: Array<[FieldName, string]>, i18n: I18n): HTMLElement {
  const alert = el('div', 'tl-contact-alert tl-contact-alert--error tl-contact-validation-summary');
  const body = el('div');
  const heading = el('h3');
  const list = el('ul');

  alert.id = 'contact-validation-summary';
  alert.setAttribute('role', 'alert');
  alert.setAttribute('aria-labelledby', 'contact-validation-heading');
  alert.tabIndex = -1;
  alert.setAttribute('data-validation-summary', '');
  heading.id = 'contact-validation-heading';
  heading.textContent = i18n.summaryHeading ?? '';

  for (const [name, message] of messages) {
    const item = el('li');
    const link = el('a');

    link.href = `#contact-${name.replace('_', '-')}`;
    link.textContent = message;
    item.append(link);
    list.append(item);
  }

  body.append(heading, list);
  alert.append(icon(ICON_ERROR), body);

  return alert;
}

function hidden(form: HTMLFormElement, name: string): HTMLInputElement | null {
  return form.querySelector<HTMLInputElement>(`input[name="${name}"]`);
}

function wait(ms: number): Promise<void> {
  return new Promise((resolve) => window.setTimeout(resolve, ms));
}

/** A new one-time token: every page render issues one. It is held back for TOKEN_MIN_AGE_MS before it is accepted. */
async function refreshToken(form: HTMLFormElement): Promise<void> {
  try {
    const page = await fetch(window.location.pathname, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
    const doc = new DOMParser().parseFromString(await page.text(), 'text/html');
    const token = doc.querySelector<HTMLInputElement>('input[name="_contact_token"]')?.value;

    if (token) {
      setToken(form, token);
    }
  } catch {
    // The next submit gets the neutral reload answer and the page reloads itself.
  }
}

function setToken(form: HTMLFormElement, token: string): void {
  const input = hidden(form, '_contact_token');

  if (input) {
    input.value = token;
    form.dataset.tokenAt = String(Date.now());
  }
}

async function freshCsrf(form: HTMLFormElement): Promise<void> {
  try {
    const response = await fetch('/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const { token } = (await response.json()) as { token?: string };
    const input = hidden(form, '_token');

    if (token && input) {
      input.value = token;
    }
  } catch {
    // The retry fails the same way and shows the failure alert.
  }
}

function payload(form: HTMLFormElement): Record<string, string> {
  const body: Record<string, string> = {};

  for (const name of [...NAMES, 'website', '_contact_token']) {
    body[name] = hidden(form, name)?.value ?? form.querySelector<Control>(`[name="${name}"]`)?.value ?? '';
  }

  return body;
}

async function post(form: HTMLFormElement, retried = false): Promise<Response> {
  const response = await fetch(form.action, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': hidden(form, '_token')?.value ?? '',
    },
    body: JSON.stringify(payload(form)),
  });

  if (response.status === 419 && !retried) {
    await freshCsrf(form);

    return post(form, true);
  }

  return response;
}

/** Empty fields and no states, like production's reload after a success (the picker follows its local input). */
function resetForm(form: HTMLFormElement, i18n: I18n): void {
  for (const name of NAMES) {
    const parts = getFieldElements(form, name);

    if (parts) {
      parts.field.value = '';
    }

    setFieldState(parts, '', '');
  }

  form.querySelector('[data-static-local]')?.dispatchEvent(new Event('input', { bubbles: true }));
  updateMessageCount(form);
  enableSubmit(form, i18n);
}

async function submit(form: HTMLFormElement, i18n: I18n): Promise<void> {
  const button = form.querySelector<HTMLButtonElement>('[data-contact-submit]');
  const label = form.querySelector('[data-submit-label]');
  const spinner = form.querySelector<HTMLElement>('[data-submit-loader]');

  if (button) {
    button.disabled = true;
    button.setAttribute('aria-disabled', 'true');
  }

  if (label) {
    label.textContent = i18n.submitting || 'Sending…';
  }

  if (spinner) {
    spinner.hidden = false;
  }

  const age = Date.now() - Number(form.dataset.tokenAt ?? 0);

  if (age < TOKEN_MIN_AGE_MS) {
    await wait(TOKEN_MIN_AGE_MS - age);
  }

  try {
    const response = await post(form);
    const reply = (await response.json().catch(() => ({}))) as Reply;

    if (reply.reload) {
      window.location.reload();

      return;
    }

    if (response.ok && reply.ok) {
      resetForm(form, i18n);

      if (reply.token) {
        setToken(form, reply.token);
      }

      showAlert(form, successAlert(reply.message ?? ''));

      return;
    }

    if (response.status === 422 && reply.errors) {
      const messages: Array<[FieldName, string]> = [];

      for (const name of NAMES) {
        const raw = reply.errors[name];
        const message = Array.isArray(raw) ? raw[0] : raw;

        if (message) {
          setFieldState(getFieldElements(form, name), 'invalid', message);
          messages.push([name, message]);
        }
      }

      showAlert(form, summaryAlert(messages, i18n));
    } else {
      // 429 (rate limit) and 5xx (storage failure) both answer with the message to show.
      showAlert(form, failureAlert(reply.message || i18n.failure || '', i18n));
    }

    await refreshToken(form);
  } catch {
    showAlert(form, failureAlert(i18n.failure || '', i18n));
    await refreshToken(form);
  } finally {
    enableSubmit(form, i18n);
  }
}

function init(): void {
  const form = document.querySelector<HTMLFormElement>('[data-contact-form]');

  focusFeedback();

  if (!form) {
    return;
  }

  let i18n: I18n = {};

  try {
    i18n = JSON.parse(document.getElementById('tl-i18n')?.textContent ?? '{}') as I18n;
  } catch {
    i18n = {};
  }

  enhancePhonePickers(form);

  updateMessageCount(form);
  const controls = new Map<FieldName, Parts>();

  for (const name of NAMES) {
    const parts = getFieldElements(form, name);

    if (!parts) {
      continue;
    }

    controls.set(name, parts);
    const existing = parts.feedback?.textContent?.trim();
    if (existing) {
      setFieldState(parts, 'invalid', existing);
    }

    const check = () => validateField(parts, name, i18n);
    parts.field.addEventListener('blur', check);
    if (parts.field.tagName === 'SELECT') {
      parts.field.addEventListener('change', check);
    }

    // The picker also emits input on its E.164 value when the country changes.
    const input = name === 'phone' ? hidden(form, name) : parts.field;
    input?.addEventListener('input', () => {
      if (name === 'message') {
        updateMessageCount(form);
      }
      if (parts.field.hasAttribute('aria-invalid')) {
        setFieldState(parts, '', '');
        const summary = form.parentElement?.querySelector('[data-validation-summary]');
        summary?.querySelector(`a[href="#${parts.field.id}"]`)?.closest('li')?.remove();
        if (!summary?.querySelector('li')) {
          summary?.remove();
        }
      }
    });
  }

  form.dataset.tokenAt = '0';

  form.addEventListener('submit', (event) => {
    const button = form.querySelector<HTMLButtonElement>('[data-contact-submit]');

    event.preventDefault();

    if (button?.disabled) {
      return;
    }

    const errors: Array<[FieldName, string]> = [];
    for (const [name, parts] of controls) {
      const message = validateField(parts, name, i18n);
      if (message) {
        errors.push([name, message]);
      }
    }

    if (errors.length) {
      showAlert(form, summaryAlert(errors, i18n));
      return;
    }

    void submit(form, i18n);
  });

  window.addEventListener('pageshow', () => {
    enableSubmit(form, i18n);
    updateMessageCount(form);
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
