// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { Button } from '@/components/common/Button';
import { allByRole, byRole, hasText } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { ShellData } from '../../lib/shell/types';
import { AppShell } from './AppShell';

const shell: ShellData = {
  panel: 'physio',
  panel_label: 'Physio',
  user: { name: 'Maya Saab', email: 'maya@example.test', avatar_url: null },
  urls: { dashboard: '/physio-dashboard', logout: '/logout', settings: null },
  brand: { logo: '/logo.png', logo_light: null, icon: '/icon.png', icon_light: null },
  navigation: [],
  badges: { notifications: null, contact_submissions: null },
  search: [],
};

const admin: ShellData = { ...shell, panel: 'admin', panel_label: 'Admin' };

const open = (props: Partial<Parameters<typeof AppShell>[0]> = {}) => renderPage(<AppShell shell={shell} {...props} />, { path: '/physio-dashboard' });
const openAdmin = (props: Partial<Parameters<typeof AppShell>[0]> = {}) => renderPage(<AppShell shell={admin} {...props} />, { path: '/physio-dashboard' });
const body = (page: { root: HTMLElement }) => page.root.querySelector('[data-shell-body]') as HTMLElement;
const header = (page: { root: HTMLElement }) => page.root.querySelector('[data-shell-header]') as HTMLElement;

describe('AppShell: header', () => {
  it('shows the trail, the sidebar toggle and the account menu in the full header', async () => {
    const page = await open();

    expect(hasText(header(page), 'Physio')).toBe(true);
    expect(hasText(header(page), 'Hello')).toBe(false);
    expect(byRole(header(page), 'button', 'Toggle sidebar')).not.toBeNull();
    expect(byRole(header(page), 'button', 'Account menu')).not.toBeNull();
  });

  it('moves the toggle to the sidebar for Physio, leaving the top bar one only below 768px', async () => {
    const page = await open({ sidebarToggle: 'sidebar' });

    const inBar = byRole(header(page), 'button', 'Toggle sidebar');
    expect(inBar?.closest('.md\\:hidden')).not.toBeNull();
    expect(byRole(page.root.querySelector('[data-slot="sidebar-header"]') as HTMLElement, 'button', 'Toggle sidebar')).not.toBeNull();
    page.unmount();

    const standard = await open();
    expect(byRole(header(standard), 'button', 'Toggle sidebar')?.closest('.md\\:hidden')).toBeNull();
  });

  it('sizes the Physio top bar from the shell variables and keeps the Admin grid header', async () => {
    const physio = await open({ showSearch: true });
    const bar = header(physio).className;
    expect(bar).toContain('min-h-(--shell-topbar-min-h)');
    expect(bar).toContain('px-(--shell-topbar-pad-x)');
    expect(bar).toContain('py-(--shell-topbar-pad-y)');
    expect(bar).toContain('md:rounded-t-(--shell-panel-radius)');
    expect(bar).toContain('lg:max-[1280px]:flex-wrap');
    expect(physio.root.querySelector('[data-shell-search]')?.className).toContain('max-lg:hidden');
    physio.unmount();

    const grid = await openAdmin({ showSearch: true });
    expect(header(grid).className).toContain('md:grid');
    expect(header(grid).className).toContain('px-page-gutter');
  });

  it('puts the theme control just before the account menu in the full and the compact header', async () => {
    const themeControl = <Button variant="ghost">Theme control</Button>;
    for (const props of [{}, { header: 'compact' as const }]) {
      const page = await open({ themeControl, ...props });
      const names = allByRole(header(page), 'button').map((button) => button.getAttribute('aria-label') ?? button.textContent);
      expect(names.slice(-2)).toEqual(['Theme control', 'Account menu']);
      page.unmount();
    }
  });

  it('keeps the sidebar toggle and the account menu in the compact header, without the trail', async () => {
    const page = await open({ header: 'compact' });

    expect(byRole(header(page), 'button', 'Toggle sidebar')).not.toBeNull();
    expect(byRole(header(page), 'button', 'Account menu')).not.toBeNull();
    expect(hasText(header(page), 'Physio')).toBe(false);
  });
});

describe('AppShell: page column', () => {
  it('lines the header and the page up on the same side gutter', async () => {
    const full = await openAdmin();
    expect(header(full).className).toContain('px-page-gutter');
    expect(body(full).firstElementChild?.className).toContain('px-page-gutter');
    full.unmount();

    const compact = await openAdmin({ header: 'compact' });
    expect(header(compact).className).toContain('px-page-gutter');
  });

  it('pads the Physio page from the shell variables and clears the phone bottom nav', async () => {
    const page = await open();

    expect(body(page).firstElementChild?.className).toBe('box-border w-full min-w-0 px-(--shell-page-pad-x) pt-(--shell-page-pad-top) pb-(--shell-page-pad-bottom)');
    expect(body(page).className).toContain('bg-(--shell-body-bg)');
    expect(body(page).className).toContain('pb-[calc(var(--shell-bottom-nav-h)+env(safe-area-inset-bottom))]');
  });

  it('caps the page at 80rem by default, 96rem when wide, and not at all for a workspace page', async () => {
    const standard = await open();
    expect(body(standard).className).toContain('max-w-content');
    expect(body(standard).className).not.toContain('max-w-content-wide');
    standard.unmount();

    const wide = await open({ width: 'wide' });
    expect(body(wide).className).toContain('max-w-content-wide');
    wide.unmount();

    const full = await open({ width: 'full' });
    expect(body(full).className).not.toContain('max-w-');
  });

  it('adds the lg fill classes to the body and the padding box only when asked', async () => {
    const plain = await openAdmin();
    expect(body(plain).className).not.toContain('lg:flex');
    expect(body(plain).firstElementChild?.className).toBe('box-border w-full min-w-0 px-page-gutter py-4');
    plain.unmount();

    const filled = await openAdmin({ fill: true });
    expect(body(filled).className).toContain('lg:flex lg:flex-col');
    expect(body(filled).className).toContain('overflow-y-auto');
    expect(body(filled).firstElementChild?.className).toBe('box-border w-full min-w-0 px-page-gutter py-4 lg:flex lg:flex-1 lg:flex-col lg:pt-3');
    expect(body(filled).firstElementChild?.className).not.toContain('min-h-0');
    filled.unmount();

    const physio = await open({ fill: true });
    expect(body(physio).className).toContain('lg:flex lg:flex-col');
    expect(body(physio).firstElementChild?.className).toBe('box-border w-full min-w-0 px-(--shell-page-pad-x) pt-(--shell-page-pad-top) pb-(--shell-page-pad-bottom) lg:flex lg:flex-1 lg:flex-col');
  });

  it('marks the shell as inset when the floating page-card layout is requested', async () => {
    const page = await open({ variant: 'inset' });

    expect(page.root.querySelector('[data-shell]')?.getAttribute('data-shell-variant')).toBe('inset');
    expect(page.root.querySelector('[data-slot="sidebar"]')?.getAttribute('data-variant')).toBe('inset');
  });

  it('puts the sidebar on the side the locale reads from', async () => {
    const ltr = await open();
    expect(ltr.root.querySelector('[data-slot="sidebar"]')?.getAttribute('data-side')).toBe('left');
    ltr.unmount();

    const rtl = await renderPage(<AppShell shell={shell} />, { path: '/physio-dashboard', locale: 'ar' });
    expect(rtl.root.querySelector('[data-slot="sidebar"]')?.getAttribute('data-side')).toBe('right');
  });
});
