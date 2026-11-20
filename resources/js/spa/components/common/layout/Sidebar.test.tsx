// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { mockMedia } from '@/test/media';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Sidebar, SidebarCollapsibleGroup, SidebarContent, SidebarInset, SidebarProvider, SidebarTrigger } from './Sidebar';

const COOKIE = 'physio_sidebar_state';

const TABLET = '(min-width: 768px) and (max-width: 1023px)';

function Shell({ forceOpen = false, tabletCollapsed = false }: { forceOpen?: boolean; tabletCollapsed?: boolean }) {
  return (
    <SidebarProvider cookieName={COOKIE} tabletCollapsed={tabletCollapsed}>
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

describe('SidebarProvider tabletCollapsed', () => {
  let restoreMedia: (() => void) | null = null;
  afterEach(() => restoreMedia?.());

  /** One press of the toggle flips the start state, so the cookie it writes is the opposite of how the rail started. */
  async function cookieAfterToggle(tabletCollapsed: boolean, tablet: boolean): Promise<string | undefined> {
    restoreMedia = mockMedia(tablet ? [TABLET] : [], 1280);
    const page = await renderPage(<Shell tabletCollapsed={tabletCollapsed} />);
    await press(byRole(page.root, 'button', 'Toggle sidebar'));
    const written = cookie();
    page.unmount();
    document.cookie = `${COOKIE}=; path=/; max-age=0`;
    window.localStorage.clear();
    return written;
  }

  it('starts collapsed on a tablet when nothing is stored', async () => {
    expect(await cookieAfterToggle(true, true)).toBe('true');
  });

  it('starts open off a tablet, or without the prop', async () => {
    expect(await cookieAfterToggle(true, false)).toBe('false');
    expect(await cookieAfterToggle(false, true)).toBe('false');
  });

  it('lets a stored choice win', async () => {
    window.localStorage.setItem(`${COOKIE}_desktop_open`, 'true');
    expect(await cookieAfterToggle(true, true)).toBe('false');

    document.cookie = `${COOKIE}=true; path=/`;
    expect(await cookieAfterToggle(true, true)).toBe('false');
  });
});

describe('SidebarCollapsibleGroup', () => {
  it('folds its items and remembers it, unless the current page is inside', async () => {
    const page = await renderPage(<Shell />);
    expect(hasText(page.root, 'Locations')).toBe(false);

    await press(byRole(page.root, 'button', 'Clinic'));
    expect(hasText(page.root, 'Locations')).toBe(true);
    expect(window.localStorage.getItem('physio.nav.clinic')).toBe('true');
    expect(byRole(page.root, 'button', 'Clinic')?.querySelector('svg')?.getAttribute('class')).toContain('rtl:group-data-[state=open]/collapsible:-rotate-90!');
    page.unmount();

    window.localStorage.setItem('physio.nav.clinic', 'false');
    const inside = await renderPage(<Shell forceOpen />);
    expect(hasText(inside.root, 'Locations')).toBe(true);
  });
});
