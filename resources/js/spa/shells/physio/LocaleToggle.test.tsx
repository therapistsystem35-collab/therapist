// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { byRole, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { toast } from '@/lib/toast/toast';
import { Button } from '@/components/common/Button';
import { DropdownMenu } from '@/components/common/DropdownMenu';
import { LocaleMenuOptions } from './LocaleToggle';

vi.mock('@/lib/toast/toast', () => ({ toast: vi.fn() }));

let reload: ReturnType<typeof vi.fn>;

beforeEach(() => {
  reload = vi.fn();
  vi.mocked(toast).mockClear();
  vi.stubGlobal('location', { ...window.location, reload });
});

afterEach(() => vi.unstubAllGlobals());

function PreferenceMenu() {
  return (
    <DropdownMenu trigger={<Button>Profile</Button>} label="Profile">
      <LocaleMenuOptions />
    </DropdownMenu>
  );
}

async function open(page: Awaited<ReturnType<typeof renderPage>>) {
  await key(byRole(page.root, 'button', 'Profile'), 'Enter');
  return waitFor(() => byRole(page.root, 'menu', 'Profile'), 'the profile menu');
}

describe('LocaleMenuOptions', () => {
  it('shows both languages in their own scripts, marks the current choice, and reloads after saving', async () => {
    const page = await renderPage(<PreferenceMenu />, { routes: { 'PUT /locale': { data: { locale: 'ar' } } } });
    const menu = await open(page);

    expect(byRole(menu, 'menuitemradio', 'English')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(menu, 'menuitemradio', 'العربية')?.getAttribute('aria-checked')).toBe('false');
    await press(byRole(menu, 'menuitemradio', 'العربية'));

    await waitFor(() => reload.mock.calls.length === 1, 'the reload after language save');
    expect(bodyOf(page.api.last('PUT /locale'))).toEqual({ locale: 'ar' });
  });

  it('shows a save failure and stays on the current page', async () => {
    const page = await renderPage(<PreferenceMenu />, { routes: { 'PUT /locale': reply(500, { message: 'Server error' }) } });
    const menu = await open(page);
    await press(byRole(menu, 'menuitemradio', 'العربية'));

    await waitFor(() => vi.mocked(toast).mock.calls.length === 1, 'the failure toast');
    expect(toast).toHaveBeenCalledWith({ title: 'Could not change the language.', body: 'Server error', status: 'danger' });
    expect(reload).not.toHaveBeenCalled();
  });

  it('offers French when the server lists it, and saves it', async () => {
    const page = await renderPage(<PreferenceMenu />, { config: { locales: ['en', 'ar', 'fr'] }, routes: { 'PUT /locale': { data: { locale: 'fr' } } } });
    const menu = await open(page);

    expect(byRole(menu, 'menuitemradio', 'Français')?.getAttribute('aria-checked')).toBe('false');
    await press(byRole(menu, 'menuitemradio', 'Français'));

    await waitFor(() => reload.mock.calls.length === 1, 'the reload after language save');
    expect(bodyOf(page.api.last('PUT /locale'))).toEqual({ locale: 'fr' });
  });

  it('lists only English and Arabic while the server leaves French out', async () => {
    const page = await renderPage(<PreferenceMenu />);
    const menu = await open(page);

    expect(byRole(menu, 'menuitemradio', 'Français')).toBeNull();
  });
});
