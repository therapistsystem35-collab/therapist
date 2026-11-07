// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bindFirstLetterCapitalize } from './firstLetterCapitalize';

let unbind: () => void;

function field(html: string, value: string): HTMLInputElement | HTMLTextAreaElement {
  document.body.innerHTML = html;
  const element = document.body.firstElementChild as HTMLInputElement | HTMLTextAreaElement;
  element.value = value;
  return element;
}

function blur(element: Element): void {
  element.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
}

beforeEach(() => {
  document.documentElement.setAttribute('data-portal', 'physio');
  unbind = bindFirstLetterCapitalize();
});

afterEach(() => {
  unbind();
  document.documentElement.removeAttribute('data-portal');
  document.body.innerHTML = '';
});

describe('bindFirstLetterCapitalize', () => {
  it('capitalizes the first letter of a text field or textarea on blur, and tells React', () => {
    const input = field('<input type="text" name="complaint">', 'knee pain');
    const onInput = vi.fn();
    input.addEventListener('input', onInput);
    blur(input);
    expect(input.value).toBe('Knee pain');
    expect(onInput).toHaveBeenCalledTimes(1);

    const notes = field('<textarea name="notes"></textarea>', 'rest for two days');
    blur(notes);
    expect(notes.value).toBe('Rest for two days');
  });

  it('leaves fields that start with a capital, a digit or nothing', () => {
    for (const value of ['Knee', '3 sets', '']) {
      const input = field('<input>', value);
      blur(input);
      expect(input.value).toBe(value);
    }
  });

  it('skips email, password, phone, URL and other sensitive fields', () => {
    for (const html of [
      '<input type="email">',
      '<input type="password">',
      '<input type="tel">',
      '<input type="url">',
      '<input name="user_password">',
      '<input id="contact-email">',
      '<input autocomplete="new-password">',
    ]) {
      const input = field(html, 'abc');
      blur(input);
      expect(input.value, html).toBe('abc');
    }
  });

  it('skips read-only and disabled fields', () => {
    const readOnly = field('<input readonly>', 'abc');
    blur(readOnly);
    expect(readOnly.value).toBe('abc');

    const disabled = field('<input disabled>', 'abc');
    blur(disabled);
    expect(disabled.value).toBe('abc');
  });

  it('does nothing outside the physio portal, or once unbound', () => {
    document.documentElement.setAttribute('data-portal', 'admin');
    const input = field('<input>', 'abc');
    blur(input);
    expect(input.value).toBe('abc');

    document.documentElement.setAttribute('data-portal', 'physio');
    unbind();
    blur(input);
    expect(input.value).toBe('abc');
  });
});
