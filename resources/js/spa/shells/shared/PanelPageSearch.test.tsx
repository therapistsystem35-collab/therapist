// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { shellData } from '@/test/shell';
import { AppShell } from './AppShell';

const shell = shellData('physio', {
  search: [
    { label: 'Patients', url: '/physio-dashboard/patients', group: 'Clinic', icon: null },
    { label: 'Income statement', url: '/physio-dashboard/income-statement', group: 'Finance', icon: null },
    { label: 'Export patients', url: '/physio-dashboard/physio-exports/patients', group: 'Finance', icon: null },
  ],
});

const open = () => renderPage(<AppShell shell={shell} showSearch />, { path: '/physio-dashboard', route: '/physio-dashboard/*' });

async function openPalette(root: HTMLElement) {
  await press(byRole(root, 'button', 'Search pages…'));
  return waitFor(() => byRole(root, 'combobox', 'Search pages…'), 'the page search');
}

afterEach(() => vi.unstubAllGlobals());

describe('PanelPageSearch', () => {
  it('lists the pages of the panel and goes to the one picked', async () => {
    const page = await open();
    const search = await openPalette(page.root);

    expect(allByRole(page.root, 'option').map((option) => option.textContent)).toEqual(['Patients', 'Income statement', 'Export patients']);
    await typeInto(search, 'income');
    await key(search, 'Enter');

    expect(page.location().pathname).toBe('/physio-dashboard/income-statement');
  });

  it('loads a server page, such as an export, as a full page', async () => {
    const location = { ...window.location, href: '' };
    vi.stubGlobal('location', location);
    const page = await open();
    const search = await openPalette(page.root);

    await typeInto(search, 'export');
    await key(search, 'Enter');

    expect(location.href).toBe('/physio-dashboard/physio-exports/patients');
    expect(page.location().pathname).toBe('/physio-dashboard');
  });

  it('says when nothing matches', async () => {
    const page = await open();
    const search = await openPalette(page.root);

    await typeInto(search, 'zzz');
    expect(hasText(page.root, 'No pages match. Try a different search term.')).toBe(true);
  });

  it('opens with Ctrl+K, but not while typing in a field', async () => {
    const page = await open();
    const field = document.createElement('input');
    document.body.append(field);

    await act(async () => {
      field.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true }));
    });
    expect(byRole(page.root, 'dialog')).toBeNull();

    await act(async () => {
      window.dispatchEvent(new KeyboardEvent('keydown', { key: 'K', metaKey: true }));
    });
    await waitFor(() => byRole(page.root, 'dialog'), 'the page search');
  });
});
