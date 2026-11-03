import { renderToStaticMarkup } from 'react-dom/server';
import { I18nProvider } from '@/lib/i18n/I18nProvider';
import type { Catalog, Messages } from '@/lib/i18n/translator';
import { BOOKING_GROUPS, BookingScreen } from '@/pages/booking/BookingFlow';
import { BookingShell } from '@/shells/BookingLayout';
import { BookingActionsProvider, noBookingActions, type BookingActions } from './BookingActions';
import type { BookingPayload } from './types';

/*
 * Screen tests only (lib/booking/*.test.ts): render a booking screen to HTML from a recorded payload,
 * with the real copy. Needs the generated copy (`npm run i18n:build`, part of `npm run build`).
 */

const copy = import.meta.glob<{ default: Messages }>('../../../generated/i18n/*/*.json', { eager: true });
const snapshots = import.meta.glob<{ default: { status: number; json: BookingPayload } }>(
  '../../../../../tests/Feature/Domains/Booking/Snapshots/*.json',
  { eager: true },
);

function catalog(locale: 'en' | 'ar'): Catalog {
  const groups: Catalog = {};
  for (const group of [...BOOKING_GROUPS, 'kit']) {
    const module = copy[`../../../generated/i18n/${locale}/${group}.json`];
    if (!module) {
      throw new Error(`Missing generated copy ${locale}/${group}.json: run npm run i18n:build.`);
    }
    groups[group] = module.default;
  }

  return groups;
}

/** A recorded payload from BookingSnapshotTest (`name` is the file name without `.{locale}.json`). */
export function recorded(name: string, locale: 'en' | 'ar' = 'en'): BookingPayload {
  const module = snapshots[`../../../../../tests/Feature/Domains/Booking/Snapshots/${name}.${locale}.json`];
  if (!module) {
    throw new Error(`No booking snapshot ${name}.${locale}.json.`);
  }

  return structuredClone(module.default.json);
}

/** The window the screens read during render (spaConfig, the language links). */
function stubWindow(): void {
  const global = globalThis as { window?: unknown };
  global.window ??= {
    __theralinkSpa: { panel: null, basename: '', echo: null, turnstileEnabled: false, turnstileSiteKey: '' },
    location: { href: 'https://theralink.test/book/demo' },
  };
}

export function renderBookingScreen(payload: BookingPayload, actions: Partial<BookingActions> = {}): string {
  stubWindow();

  return renderToStaticMarkup(
    <I18nProvider locale={payload.locale} dir={payload.dir} catalog={catalog(payload.locale)}>
      <BookingActionsProvider value={{ ...noBookingActions, ...actions }}>
        <BookingScreen payload={payload} />
      </BookingActionsProvider>
    </I18nProvider>,
  );
}

/** The same, inside the booking shell (top bar, header card, footer). */
export function renderBookingPage(payload: BookingPayload): string {
  stubWindow();

  return renderToStaticMarkup(
    <I18nProvider locale={payload.locale} dir={payload.dir} catalog={catalog(payload.locale)}>
      <BookingActionsProvider value={noBookingActions}>
        <BookingShell payload={payload} busy={false}>
          <BookingScreen payload={payload} />
        </BookingShell>
      </BookingActionsProvider>
    </I18nProvider>,
  );
}

/**
 * Mounts a screen in the DOM (a test file with `@vitest-environment jsdom`), so a test can press its
 * controls and read what it sent. Returns the container and an unmount.
 */
export async function mountBookingScreen(payload: BookingPayload, actions: Partial<BookingActions> = {}): Promise<{ root: HTMLElement; unmount: () => void }> {
  const { act } = await import('react');
  const { createRoot } = await import('react-dom/client');
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  // Radix measures some controls (the checkbox); jsdom has no ResizeObserver.
  (globalThis as { ResizeObserver?: unknown }).ResizeObserver ??= class {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
  };

  const container = document.createElement('div');
  document.body.append(container);
  const root = createRoot(container);

  await act(async () => {
    root.render(
      <I18nProvider locale={payload.locale} dir={payload.dir} catalog={catalog(payload.locale)}>
        <BookingActionsProvider value={{ ...noBookingActions, ...actions }}>
          <BookingScreen payload={payload} />
        </BookingActionsProvider>
      </I18nProvider>,
    );
  });

  return {
    root: container,
    unmount: () => {
      root.unmount();
      container.remove();
    },
  };
}

/** Clicks an element inside act(). */
export async function press(element: Element | null): Promise<void> {
  if (!(element instanceof HTMLElement)) {
    throw new Error('Nothing to press.');
  }
  const { act } = await import('react');
  await act(async () => {
    element.click();
  });
}

/** Types into a React controlled input (the native setter, then an input event), inside act(). */
export async function typeInto(element: Element | null, value: string): Promise<void> {
  if (!(element instanceof HTMLInputElement)) {
    throw new Error('Nothing to type into.');
  }
  const { act } = await import('react');
  const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
  await act(async () => {
    setter?.call(element, value);
    element.dispatchEvent(new Event('input', { bubbles: true }));
  });
}

/** The visible text of rendered HTML, whitespace collapsed (for "the screen says …" checks). */
export function textOf(html: string): string {
  return html
    .replace(/<[^>]+>/g, ' ')
    .replace(/&amp;/g, '&')
    .replace(/&#x27;|&#39;/g, "'")
    .replace(/&quot;/g, '"')
    .replace(/\s+/g, ' ')
    .trim();
}
