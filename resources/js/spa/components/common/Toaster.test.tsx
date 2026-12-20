// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it } from 'vitest';
import { byRole, enableDom, flush, waitFor, waitForGone } from '@/test/dom';
import { toast } from '@/lib/toast/toast';
import { Toaster } from './Toaster';

/*
 * The host is driven through the lib/toast facade, the way the app publishes toasts (only ui/sonner and
 * lib/toast may import sonner). Sonner keeps its toasts in a module-wide store that a new host picks up again,
 * so each test uses its own title and asserts on that title only.
 */

let root: Root | null = null;
const desktopWidth = window.innerWidth;

async function mount(width: number): Promise<void> {
  enableDom();
  // jsdom may report a hidden document, and sonner pauses every timer while the tab is hidden.
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => false });
  window.innerWidth = width;
  const host = document.createElement('div');
  document.body.appendChild(host);
  root = createRoot(host);
  await act(async () => root?.render(<Toaster />));
}

/** The toast with this title that is still up (not on its way out). */
const toastNamed = (title: string) =>
  Array.from(document.querySelectorAll('[data-sonner-toast]')).find((el) => el.textContent?.includes(title) && el.getAttribute('data-removed') !== 'true') ?? null;

async function show(title: string, options: { id?: string; duration?: number } = {}): Promise<void> {
  await act(async () => {
    toast({ title, ...options });
  });
  await waitFor(() => toastNamed(title), `the "${title}" toast`);
}

const stack = () => document.querySelector<HTMLElement>('[data-sonner-toaster]');
const pause = (ms: number) => act(async () => new Promise((resolve) => setTimeout(resolve, ms)));

afterEach(async () => {
  await flush();
  root?.unmount();
  root = null;
  document.body.innerHTML = '';
  window.innerWidth = desktopWidth;
});

describe('Toaster', () => {
  it('shows toasts at the top right on a desktop', async () => {
    await mount(1280);
    await show('Saved 1');

    expect(stack()?.getAttribute('data-y-position')).toBe('top');
    expect(stack()?.getAttribute('data-x-position')).toBe('right');
  });

  it('shows toasts at the top center on a phone', async () => {
    await mount(500);
    await show('Saved 2');

    expect(stack()?.getAttribute('data-y-position')).toBe('top');
    expect(stack()?.getAttribute('data-x-position')).toBe('center');
  });

  it('keeps toasts inset from the viewport edge, 24px on a desktop and 16px on a phone', async () => {
    await mount(1280);
    await show('Saved 3');
    const style = stack()?.style;

    expect(style?.getPropertyValue('--offset-top')).toBe('24px');
    expect(style?.getPropertyValue('--offset-right')).toBe('24px');
    expect(style?.getPropertyValue('--mobile-offset-top')).toBe('16px');
    expect(style?.getPropertyValue('--mobile-offset-left')).toBe('16px');
  });

  it('gives every toast a close button that dismisses it', async () => {
    await mount(1280);
    await show('Saved 4');

    const close = byRole(toastNamed('Saved 4') as HTMLElement, 'button', 'Close toast');
    expect(close).not.toBeNull();

    await act(async () => close?.click());
    await waitForGone(() => toastNamed('Saved 4'), 'the dismissed toast', 3000);
  });

  it('shows one toast when the same success fires twice with the same id', async () => {
    await mount(1280);
    await show('Patient created.', { id: 'physio-patient-created' });
    await act(async () => {
      toast({ id: 'physio-patient-created', title: 'Patient created.' });
    });
    await flush();

    const visible = Array.from(document.querySelectorAll('[data-sonner-toast]')).filter(
      (el) => el.textContent?.includes('Patient created.') && el.getAttribute('data-removed') !== 'true',
    );
    expect(visible).toHaveLength(1);
  });

  it('lets a toast nobody is looking at go after its duration', async () => {
    await mount(1280);
    await show('Saved 6', { duration: 300 });

    await waitForGone(() => toastNamed('Saved 6'), 'the timed-out toast', 3000);
  });

  it('keeps a toast up while it has focus, and lets it go once focus leaves', async () => {
    await mount(1280);
    const outside = document.createElement('button');
    document.body.appendChild(outside);
    await show('Saved 7', { duration: 300 });

    await act(async () => byRole(toastNamed('Saved 7') as HTMLElement, 'button', 'Close toast')?.focus());
    await pause(700);
    expect(toastNamed('Saved 7')).not.toBeNull();

    await act(async () => outside.focus());
    await waitForGone(() => toastNamed('Saved 7'), 'the toast after focus left', 3000);
  });
});
