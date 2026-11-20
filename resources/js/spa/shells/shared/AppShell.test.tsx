// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, hasText } from '@/test/dom';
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

const open = (props: Partial<Parameters<typeof AppShell>[0]> = {}) => renderPage(<AppShell shell={shell} {...props} />, { path: '/physio-dashboard' });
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

  it('keeps the sidebar toggle and the account menu in the compact header, without the trail', async () => {
    const page = await open({ header: 'compact' });

    expect(byRole(header(page), 'button', 'Toggle sidebar')).not.toBeNull();
    expect(byRole(header(page), 'button', 'Account menu')).not.toBeNull();
    expect(hasText(header(page), 'Physio')).toBe(false);
  });
});

describe('AppShell: page column', () => {
  it('lines the header and the page up on the same side gutter', async () => {
    const full = await open();
    expect(header(full).className).toContain('px-page-gutter');
    expect(body(full).firstElementChild?.className).toContain('px-page-gutter');
    full.unmount();

    const compact = await open({ header: 'compact' });
    expect(header(compact).className).toContain('px-page-gutter');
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
    const plain = await open();
    expect(body(plain).className).not.toContain('lg:flex');
    expect(body(plain).firstElementChild?.className).toBe('box-border w-full min-w-0 px-page-gutter py-4');
    plain.unmount();

    const filled = await open({ fill: true });
    expect(body(filled).className).toContain('lg:flex lg:flex-col');
    expect(body(filled).className).toContain('overflow-y-auto');
    expect(body(filled).firstElementChild?.className).toBe('box-border w-full min-w-0 px-page-gutter py-4 lg:flex lg:flex-1 lg:flex-col lg:pt-3');
    expect(body(filled).firstElementChild?.className).not.toContain('min-h-0');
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
