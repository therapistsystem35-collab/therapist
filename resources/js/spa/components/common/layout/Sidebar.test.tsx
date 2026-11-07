// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Sidebar, SidebarCollapsibleGroup, SidebarContent, SidebarInset, SidebarProvider, SidebarTrigger } from './Sidebar';

const COOKIE = 'physio_sidebar_state';

function Shell({ forceOpen = false }: { forceOpen?: boolean }) {
  return (
    <SidebarProvider cookieName={COOKIE}>
      <Sidebar>
        <SidebarContent>
          <SidebarCollapsibleGroup label="Clinic" persistKey="physio.nav.clinic" forceOpen={forceOpen}>
            <p>Locations</p>
          </SidebarCollapsibleGroup>
        </SidebarContent>
      </Sidebar>
      <SidebarInset>
        <SidebarTrigger />
      </SidebarInset>
    </SidebarProvider>
  );
}

function cookie(): string | undefined {
  return document.cookie
    .split(';')
    .map((part) => part.trim())
    .find((part) => part.startsWith(`${COOKIE}=`))
    ?.slice(COOKIE.length + 1);
}

afterEach(() => {
  document.cookie = `${COOKIE}=; path=/; max-age=0`;
  window.localStorage.clear();
});

describe('SidebarProvider', () => {
  it('starts open and saves the toggle in the cookie and localStorage', async () => {
    const page = await renderPage(<Shell />);

    await press(byRole(page.root, 'button', 'Toggle sidebar'));
    expect(cookie()).toBe('false');
    expect(window.localStorage.getItem(`${COOKIE}_desktop_open`)).toBe('false');

    await press(byRole(page.root, 'button', 'Toggle sidebar'));
    expect(cookie()).toBe('true');
    expect(window.localStorage.getItem(`${COOKIE}_desktop_open`)).toBe('true');
  });

  it('starts closed from the cookie, with localStorage winning over it', async () => {
    document.cookie = `${COOKIE}=false; path=/`;
    const closed = await renderPage(<Shell />);
    await press(byRole(closed.root, 'button', 'Toggle sidebar'));
    expect(cookie()).toBe('true');
    closed.unmount();

    document.cookie = `${COOKIE}=false; path=/`;
    window.localStorage.setItem(`${COOKIE}_desktop_open`, 'true');
    const open = await renderPage(<Shell />);
    await press(byRole(open.root, 'button', 'Toggle sidebar'));
    expect(cookie()).toBe('false');
  });
});

describe('SidebarCollapsibleGroup', () => {
  it('folds its items and remembers it, unless the current page is inside', async () => {
    const page = await renderPage(<Shell />);
    expect(hasText(page.root, 'Locations')).toBe(false);

    await press(byRole(page.root, 'button', 'Clinic'));
    expect(hasText(page.root, 'Locations')).toBe(true);
    expect(window.localStorage.getItem('physio.nav.clinic')).toBe('true');
    page.unmount();

    window.localStorage.setItem('physio.nav.clinic', 'false');
    const inside = await renderPage(<Shell forceOpen />);
    expect(hasText(inside.root, 'Locations')).toBe(true);
  });
});
