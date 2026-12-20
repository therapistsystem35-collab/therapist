import { useLayoutEffect, useRef, type SyntheticEvent } from 'react';

/** True in the admin panel, which sets `data-portal="admin"` on the document root (the hook admin.css keys on). */
function inAdminPortal(): boolean {
  return typeof document !== 'undefined' && document.documentElement.dataset.portal === 'admin';
}

/**
 * Radix returns focus to a `Dialog.Trigger` only, and these modals are opened by state, so a keyboard user lands on the page
 * body after closing one. This remembers the element that had focus when the modal opened and hands it back on close.
 *
 * `enabled` is the opt-in: `undefined` means on in the admin panel only, so Physio and Patient keep today's behaviour.
 * Pass the returned handler as the dialog content's `onCloseAutoFocus`.
 */
export function useRestoreFocus(open: boolean, enabled?: boolean): (event: Event | SyntheticEvent) => void {
  const opener = useRef<HTMLElement | null>(null);

  // A layout effect runs before Radix moves focus into the dialog (its focus scope uses a passive effect).
  useLayoutEffect(() => {
    if (open) {
      const active = document.activeElement;
      opener.current = active instanceof HTMLElement && active !== document.body ? active : null;
    }
  }, [open]);

  return (event) => {
    if (!(enabled ?? inAdminPortal())) {
      return;
    }
    const target = opener.current;
    opener.current = null;
    if (target?.isConnected) {
      event.preventDefault();
      target.focus();
    }
  };
}
