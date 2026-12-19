import { act } from 'react';

/*
 * DOM helpers for component and page tests (a test file with `// @vitest-environment jsdom`).
 * No Testing Library: this is `act` plus a few queries that read the page the way a user does,
 * by role and accessible name, never by class name or markup shape.
 */

type Query<T> = () => T | null | undefined | false;

/** What jsdom lacks and Radix, the calendar or the shell read. Safe to call more than once. */
export function enableDom(): void {
  const g = globalThis as Record<string, unknown>;
  g.IS_REACT_ACT_ENVIRONMENT = true;
  g.ResizeObserver ??= class {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
  };
  g.IntersectionObserver ??= class {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
    takeRecords(): [] {
      return [];
    }
  };
  if (typeof window.matchMedia !== 'function') {
    window.matchMedia = (query: string) =>
      ({ matches: false, media: query, onchange: null, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {}, dispatchEvent: () => false }) as MediaQueryList;
  }
  Element.prototype.scrollIntoView ??= () => undefined;
  Element.prototype.hasPointerCapture ??= () => false;
  Element.prototype.setPointerCapture ??= () => undefined;
  Element.prototype.releasePointerCapture ??= () => undefined;
  window.scrollTo ??= () => undefined;
}

/** Runs pending effects, promises and timers of 0 ms inside act(). */
export async function flush(rounds = 3): Promise<void> {
  for (let i = 0; i < rounds; i += 1) {
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 0));
    });
  }
}

/** Polls `query` (flushing between tries) until it returns something, or fails with `what`. */
export async function waitFor<T>(query: Query<T>, what = 'the expected element', timeout = 10_000): Promise<T> {
  const started = Date.now();
  for (;;) {
    const found = query();
    if (found !== null && found !== undefined && found !== false) {
      return found;
    }
    if (Date.now() - started > timeout) {
      throw new Error(`Timed out waiting for ${what}.`);
    }
    await flush(1);
  }
}

/** Resolves once `query` is gone (a spinner, a modal). */
export async function waitForGone(query: Query<unknown>, what = 'the element to go', timeout = 10_000): Promise<void> {
  const started = Date.now();
  while (query()) {
    if (Date.now() - started > timeout) {
      throw new Error(`Timed out waiting for ${what} to go.`);
    }
    await flush(1);
  }
}

/**
 * Clicks an element inside act(), the way a mouse does: mousedown, mouseup, click. Radix tabs and some
 * menus act on mousedown, so a bare click() would miss them.
 */
export async function press(element: Element | null | undefined): Promise<void> {
  if (!(element instanceof HTMLElement)) {
    throw new Error('Nothing to press.');
  }
  await act(async () => {
    element.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true, button: 0 }));
    element.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, cancelable: true, button: 0 }));
    element.click();
  });
}

/** Types into a React controlled input or textarea (the native setter, then an input event). */
export async function typeInto(element: Element | null | undefined, value: string): Promise<void> {
  if (!(element instanceof HTMLInputElement) && !(element instanceof HTMLTextAreaElement)) {
    throw new Error('Nothing to type into.');
  }
  const proto = element instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
  const setter = Object.getOwnPropertyDescriptor(proto, 'value')?.set;
  await act(async () => {
    setter?.call(element, value);
    element.dispatchEvent(new Event('input', { bubbles: true }));
  });
}

/** Picks an option of a native select by its value. */
export async function choose(element: Element | null | undefined, value: string): Promise<void> {
  if (!(element instanceof HTMLSelectElement)) {
    throw new Error('Nothing to choose from.');
  }
  const setter = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value')?.set;
  await act(async () => {
    setter?.call(element, value);
    element.dispatchEvent(new Event('change', { bubbles: true }));
  });
}

/** Presses a key on an element (Enter on a field, Escape on a dialog). */
export async function key(element: Element | null | undefined, name: string): Promise<void> {
  if (!(element instanceof HTMLElement)) {
    throw new Error('Nothing to press a key on.');
  }
  await act(async () => {
    element.dispatchEvent(new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true }));
    element.dispatchEvent(new KeyboardEvent('keyup', { key: name, bubbles: true, cancelable: true }));
  });
}

/** Submits the form around an element, as Enter in a field would. */
export async function submit(form: Element | null | undefined): Promise<void> {
  if (!(form instanceof HTMLFormElement)) {
    throw new Error('Nothing to submit.');
  }
  await act(async () => {
    form.requestSubmit();
  });
}

const IMPLICIT: Array<[string, string]> = [
  ['button', 'button, input[type="button"], input[type="submit"]'],
  ['link', 'a[href]'],
  ['heading', 'h1, h2, h3, h4, h5, h6'],
  ['textbox', 'input:not([type]), input[type="text"], input[type="email"], input[type="search"], input[type="tel"], input[type="url"], input[type="password"], input[type="number"], textarea'],
  ['checkbox', 'input[type="checkbox"]'],
  ['radio', 'input[type="radio"]'],
  ['combobox', 'select'],
  ['option', 'option'],
  ['row', 'tr'],
  ['table', 'table'],
  ['navigation', 'nav'],
  ['region', 'section[aria-labelledby], section[aria-label]'],
  ['group', 'fieldset'],
  ['list', 'ul, ol'],
  ['listitem', 'li'],
  ['dialog', 'dialog'],
];

function roleOf(element: Element): string | null {
  const explicit = element.getAttribute('role');
  if (explicit) {
    return explicit.split(' ')[0];
  }
  for (const [role, selector] of IMPLICIT) {
    if (element.matches(selector)) {
      return role;
    }
  }
  return null;
}

function hidden(element: Element): boolean {
  return element.closest('[aria-hidden="true"], [hidden], [inert]') !== null;
}

/** The text a user (or a screen reader) gets for an element. */
export function nameOf(element: Element): string {
  const label = element.getAttribute('aria-label');
  if (label) {
    return label.trim();
  }
  const by = element.getAttribute('aria-labelledby');
  if (by) {
    const text = by
      .split(' ')
      .map((id) => element.ownerDocument.getElementById(id)?.textContent ?? '')
      .join(' ')
      .trim();
    if (text) {
      return text;
    }
  }
  if (element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement || element instanceof HTMLSelectElement) {
    const labels = element.labels ? Array.from(element.labels).map((l) => l.textContent ?? '').join(' ').trim() : '';
    if (labels) {
      return labels.replace(/\s+/g, ' ');
    }
    const placeholder = element.getAttribute('placeholder');
    if (placeholder) {
      return placeholder.trim();
    }
  }
  const own = (element.textContent ?? '').replace(/\s+/g, ' ').trim();
  if (own) {
    return own;
  }
  // A Radix checkbox or switch is a <button> inside its <label>: the label text names it.
  const wrapping = element.closest('label');
  if (wrapping) {
    return (wrapping.textContent ?? '').replace(/\s+/g, ' ').trim();
  }
  return (element.getAttribute('title') ?? '').trim();
}

function matches(name: string, wanted: string | RegExp | undefined): boolean {
  if (wanted === undefined) return true;
  return typeof wanted === 'string' ? name === wanted : wanted.test(name);
}

/** Every visible element with this role (and accessible name, exact string or pattern). */
export function allByRole(root: ParentNode, role: string, name?: string | RegExp): HTMLElement[] {
  return Array.from(root.querySelectorAll<HTMLElement>('*')).filter(
    (element) => roleOf(element) === role && !hidden(element) && matches(nameOf(element), name),
  );
}

/** The first visible element with this role and name, or null. */
export function byRole(root: ParentNode, role: string, name?: string | RegExp): HTMLElement | null {
  return allByRole(root, role, name)[0] ?? null;
}

/** The first field whose label (or placeholder, or aria-label) matches. */
export function byLabel(root: ParentNode, name: string | RegExp): HTMLElement | null {
  return (
    Array.from(root.querySelectorAll<HTMLElement>('input, textarea, select, [role="combobox"], [role="checkbox"], [role="switch"]')).find(
      (element) => !hidden(element) && matches(nameOf(element), name),
    ) ?? null
  );
}

/** The visible text of a node, whitespace collapsed. */
export function textOf(node: ParentNode | Element | null | undefined): string {
  return (node?.textContent ?? '').replace(/\s+/g, ' ').trim();
}

/** True when the visible text of the page contains this. */
export function hasText(root: ParentNode, text: string | RegExp): boolean {
  const all = textOf(root);
  return typeof text === 'string' ? all.includes(text) : text.test(all);
}
