import { useEffect, useRef, type RefObject } from 'react';

const FOCUSABLE = [
  'a[href]',
  'area[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  'iframe',
  '[tabindex]:not([tabindex="-1"])',
  '[contenteditable="true"]',
].join(',');

function focusables(root: HTMLElement): HTMLElement[] {
  return Array.from(root.querySelectorAll<HTMLElement>(FOCUSABLE)).filter(
    (el) => el.offsetParent !== null || el === document.activeElement,
  );
}

/**
 * useFocusTrap — port of Alpine `x-trap` (focus plugin) used by the modal shells.
 * While active: focus moves to the first focusable element inside `ref`, Tab/Shift+Tab
 * wrap inside it, and focus returns to the previously focused element on release.
 */
export function useFocusTrap(ref: RefObject<HTMLElement | null>, active: boolean): void {
  useEffect(() => {
    const root = ref.current;
    if (!active || !root) {
      return;
    }

    const previous = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const first = focusables(root)[0];
    (first ?? root).focus({ preventScroll: true });

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key !== 'Tab') {
        return;
      }
      const items = focusables(root);
      if (items.length === 0) {
        event.preventDefault();
        return;
      }
      const firstItem = items[0];
      const lastItem = items[items.length - 1];
      if (event.shiftKey && document.activeElement === firstItem) {
        event.preventDefault();
        lastItem.focus();
      } else if (!event.shiftKey && document.activeElement === lastItem) {
        event.preventDefault();
        firstItem.focus();
      }
    };

    document.addEventListener('keydown', onKeyDown, true);

    return () => {
      document.removeEventListener('keydown', onKeyDown, true);
      if (previous && previous.isConnected) {
        previous.focus({ preventScroll: true });
      }
    };
  }, [ref, active]);
}

let scrollLocks = 0;

/**
 * useBodyScrollLock — port of the `.noscroll` modifier of `x-trap.noscroll`
 * (and the pages' `x-effect="document.body.style.overflow = …"`). Reference-counted
 * so stacked modals (e.g. a confirm over a form modal) release correctly.
 */
export function useBodyScrollLock(active: boolean): void {
  useEffect(() => {
    if (!active) {
      return;
    }
    scrollLocks += 1;
    if (scrollLocks === 1) {
      document.body.style.overflow = 'hidden';
    }
    return () => {
      scrollLocks = Math.max(0, scrollLocks - 1);
      if (scrollLocks === 0) {
        document.body.style.overflow = '';
      }
    };
  }, [active]);
}

/**
 * useEscapeKey — Alpine `x-on:keydown.escape.window`.
 */
export function useEscapeKey(active: boolean, onEscape: () => void): void {
  const handler = useRef(onEscape);
  handler.current = onEscape;

  useEffect(() => {
    if (!active) {
      return;
    }
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        handler.current();
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [active]);
}

/**
 * useClickOutside — Alpine `@click.outside`.
 */
export function useClickOutside(
  ref: RefObject<HTMLElement | null>,
  active: boolean,
  onOutside: () => void,
): void {
  const handler = useRef(onOutside);
  handler.current = onOutside;

  useEffect(() => {
    if (!active) {
      return;
    }
    const onPointer = (event: MouseEvent) => {
      const root = ref.current;
      if (root && event.target instanceof Node && !root.contains(event.target)) {
        handler.current();
      }
    };
    // Bubble phase (like Alpine `.outside`): the element's own click handler runs first, so a trigger
    // that toggles `open` is not immediately re-opened/closed by this listener.
    document.addEventListener('click', onPointer);
    return () => document.removeEventListener('click', onPointer);
  }, [ref, active]);
}
