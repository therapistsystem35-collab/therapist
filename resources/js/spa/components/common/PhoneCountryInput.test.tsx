// @vitest-environment jsdom
import { act, useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import type { PhoneCountryOption } from '@/lib/phone';
import { byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhoneCountryInput, type PhoneCountryInputProps } from './PhoneCountryInput';

const options: PhoneCountryOption[] = [
  { iso: 'LB', name: 'Lebanon', dial: '961', flag: '' },
  { iso: 'AE', name: 'United Arab Emirates', dial: '971', flag: '' },
];

function Phone({ initial = '', onChange, ...rest }: Partial<PhoneCountryInputProps> & { initial?: string }) {
  const [value, setValue] = useState(initial);
  return (
    <>
      <PhoneCountryInput
        id="phone"
        name="phone"
        options={options}
        value={value}
        onChange={(e164) => {
          setValue(e164);
          onChange?.(e164);
        }}
        {...rest}
      />
      <button type="button" onClick={() => setValue('+971501234567')}>
        Load saved number
      </button>
    </>
  );
}

function local(root: HTMLElement): HTMLInputElement {
  return root.querySelector<HTMLInputElement>('#phone-local')!;
}

function stored(root: HTMLElement): string {
  return root.querySelector<HTMLInputElement>('input[type="hidden"][name="phone"]')!.value;
}

async function blur(element: HTMLElement): Promise<void> {
  await act(async () => {
    element.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
  });
}

describe('PhoneCountryInput', () => {
  it('shows a stored Lebanese number with its trunk zero, grouped', async () => {
    const page = await renderPage(<Phone initial="+9613123456" />);

    expect(local(page.root).value).toBe('03 123 456');
    expect(stored(page.root)).toBe('+9613123456');
  });

  it('groups the digits while typing and sends E.164 on every change', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Phone onChange={onChange} />);

    await typeInto(local(page.root), '70-123-4567');

    expect(local(page.root).value).toBe('70 123 456');
    expect(onChange).toHaveBeenLastCalledWith('+96170123456');
    expect(stored(page.root)).toBe('+96170123456');
  });

  it('with blurSync, sends only on blur', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Phone onChange={onChange} blurSync />);

    await typeInto(local(page.root), '71123456');
    expect(onChange).not.toHaveBeenCalled();

    await blur(local(page.root));
    expect(onChange).toHaveBeenCalledWith('+96171123456');
  });

  it('on blur, gives a 7-digit Lebanese number its trunk zero, and flags one that is too short', async () => {
    const page = await renderPage(<Phone />);

    await typeInto(local(page.root), '3123456');
    await blur(local(page.root));
    expect(local(page.root).value).toBe('03 123 456');
    expect(local(page.root).getAttribute('aria-invalid')).toBeNull();

    await typeInto(local(page.root), '12345');
    await blur(local(page.root));
    expect(local(page.root).getAttribute('aria-invalid')).toBe('true');
    expect(hasText(page.root, 'Lebanese')).toBe(true);
  });

  it('keeps the digits when the country changes, and sends the new number', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Phone initial="+96170123456" onChange={onChange} blurSync />);

    await press(byRole(page.root, 'combobox'));
    await press(await waitFor(() => byRole(page.root, 'option', /^United Arab Emirates/), 'the country list'));

    expect(onChange).toHaveBeenCalledWith('+97170123456');
    expect(local(page.root).value).toBe('701 234 56');
  });

  it('follows a new value from the parent', async () => {
    const page = await renderPage(<Phone initial="+96170123456" />);

    await press(byRole(page.root, 'button', 'Load saved number'));

    expect(local(page.root).value).toBe('501 234 567');
    expect(stored(page.root)).toBe('+971501234567');
  });
});
