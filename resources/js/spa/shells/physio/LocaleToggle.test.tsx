// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { byRole, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { toast } from '@/lib/toast/toast';
import { LocaleToggle } from './LocaleToggle';

vi.mock('@/lib/toast/toast', () => ({ toast: vi.fn() }));

let reload: ReturnType<typeof vi.fn>;

const langTexts = (root: HTMLElement, lang: string) => [...root.querySelectorAll(`[lang="${lang}"]`)].map((node) => node.textContent);

beforeEach(() => {
  reload = vi.fn();
  vi.mocked(toast).mockClear();
  vi.stubGlobal('location', { ...window.location, reload });
});

afterEach(() => vi.unstubAllGlobals());

describe('LocaleToggle', () => {
  it('offers Arabic in the English UI', async () => {
    const page = await renderPage(<LocaleToggle />);
    const button = byRole(page.root, 'button', 'Switch to Arabic');

    expect(button?.getAttribute('title')).toBe('Switch to Arabic');
    expect(langTexts(page.root, 'ar')).toEqual(['العربية', 'ع']);
  });

  it('offers English in the Arabic UI', async () => {
    const page = await renderPage(<LocaleToggle />, { locale: 'ar' });

    expect(byRole(page.root, 'button', 'التبديل إلى الإنجليزية')).not.toBeNull();
    expect(langTexts(page.root, 'en')).toEqual(['English', 'EN']);
  });

  it('saves once while busy, then reloads without a toast', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<LocaleToggle />, { routes: { 'PUT /locale': () => new Promise((resolve) => (release = resolve)) } });
    const button = byRole(page.root, 'button', 'Switch to Arabic') as HTMLButtonElement;

    await press(button);
    await waitFor(() => button.disabled, 'the busy button');
    expect(button.getAttribute('aria-busy')).toBe('true');
    await press(button);
    expect(page.api.calls('PUT /locale')).toHaveLength(1);
    expect(bodyOf(page.api.last('PUT /locale'))).toEqual({ locale: 'ar' });

    release({ data: { locale: 'ar' } });
    await waitFor(() => reload.mock.calls.length === 1, 'the reload');
    expect(toast).not.toHaveBeenCalled();
  });

  it('toasts the failure and stays on the page', async () => {
    const page = await renderPage(<LocaleToggle />, { routes: { 'PUT /locale': reply(500, { message: 'Server error' }) } });
    const button = byRole(page.root, 'button', 'Switch to Arabic') as HTMLButtonElement;

    await press(button);
    await waitFor(() => vi.mocked(toast).mock.calls.length === 1, 'the failure toast');

    expect(toast).toHaveBeenCalledWith({ title: 'Could not change the language.', body: 'Server error', status: 'danger' });
    expect(reload).not.toHaveBeenCalled();
    await waitFor(() => !button.disabled, 'the button enabled again');
  });
});
