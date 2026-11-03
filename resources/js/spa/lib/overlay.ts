import { useEffect, useRef, type RefObject } from 'react';

/*
 * Modals, menus, popovers and the drawer are Radix (components/ui), which owns focus trap,
 * scroll lock, Esc and outside clicks. These two hooks are left for hand-built panels that
 * are not overlays yet (Notifications filters, the shell page search, the FormModal help text).
 */

/**
 * useEscapeKey — calls `onEscape` on a window-level Escape keydown while active.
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
 * useClickOutside — calls `onOutside` on a click outside `ref` while active.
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
    // Bubble phase: the element's own click handler runs first, so a trigger
    // that toggles `open` is not immediately re-opened/closed by this listener.
    document.addEventListener('click', onPointer);
    return () => document.removeEventListener('click', onPointer);
  }, [ref, active]);
}
