import { createContext, createElement, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { useBlocker, type Location } from 'react-router-dom';

/**
 * The case page's unsaved-changes registry (Filament's per-island `data-unsaved-key`, store `unsavedChanges`).
 * A part of the page with edits that no modal guards (the session panel's inline treatment editor, Edit Session,
 * Add Payment) reports its state with `useCaseUnsaved(key, dirty)`. The page reads whether anything is dirty to
 * guard leaving: a navigation, the tab closing, and selecting another session.
 */

type Registry = {
  report: (key: string, dirty: boolean) => void;
  dirty: boolean;
};

const NOOP: Registry = { report: () => undefined, dirty: false };
const RegistryContext = createContext<Registry>(NOOP);

/** Wraps the case page. Outside it (the panel rendered alone) `useCaseUnsaved` does nothing. */
export function CaseUnsavedProvider({ children }: { children?: ReactNode }) {
  const [keys, setKeys] = useState<ReadonlySet<string>>(() => new Set());

  const report = useCallback((key: string, dirty: boolean) => {
    setKeys((current) => {
      if (current.has(key) === dirty) {
        return current;
      }
      const next = new Set(current);
      if (dirty) {
        next.add(key);
      } else {
        next.delete(key);
      }
      return next;
    });
  }, []);

  const value = useMemo<Registry>(() => ({ report, dirty: keys.size > 0 }), [report, keys]);

  return createElement(RegistryContext.Provider, { value }, children);
}

/** Reports whether the part named `key` holds unsaved edits; it is cleared when the part unmounts. */
export function useCaseUnsaved(key: string, dirty: boolean): void {
  const { report } = useContext(RegistryContext);

  useEffect(() => {
    report(key, dirty);
  }, [report, key, dirty]);

  useEffect(() => () => report(key, false), [report, key]);
}

/** True while any registered part has unsaved edits. For the page that wraps the provider. */
export function useCaseHasUnsaved(): boolean {
  return useContext(RegistryContext).dirty;
}

/**
 * Runs `action` at once when nothing is dirty; otherwise holds it for the page's "Discard unsaved changes?" prompt.
 * `pending` is the held action, `confirm` runs it, `cancel` drops it.
 */
export function useCaseGuard(dirty: boolean) {
  const [pending, setPending] = useState<(() => void) | null>(null);
  const dirtyRef = useRef(dirty);
  dirtyRef.current = dirty;

  const guard = useCallback((action: () => void) => {
    if (dirtyRef.current) {
      setPending(() => action);
      return;
    }
    action();
  }, []);

  return {
    guard,
    pending,
    confirm: () => {
      const action = pending;
      setPending(null);
      action?.();
    },
    cancel: () => setPending(null),
  };
}

/**
 * The page's whole leave guard: `guard` for the page's own switches (tab, session, previous / next), and a router
 * blocker for every other navigation (a link, Back, Forward) that `leaves(current, next)` says would drop the dirty
 * part. One prompt serves both: `asking` opens it, `confirm` and `cancel` answer it.
 *
 * A switch the user has already confirmed is let through the blocker, so nobody is asked twice; `pass` does the same
 * for a navigation the page makes on its own (picking the latest session, clearing a deleted one).
 */
export function useCaseLeaveGuard(dirty: boolean, leaves: (current: Location, next: Location) => boolean) {
  const { guard, pending, confirm, cancel } = useCaseGuard(dirty);
  const passing = useRef(false);

  const pass = useCallback((action: () => void) => {
    passing.current = true;
    try {
      action();
    } finally {
      // The router checks its blocker synchronously inside the navigation `action` starts; anything later is checked again.
      window.setTimeout(() => {
        passing.current = false;
      }, 0);
    }
  }, []);

  const blocker = useBlocker(({ currentLocation, nextLocation }) => {
    if (passing.current) {
      passing.current = false;
      return false;
    }
    return dirty && leaves(currentLocation, nextLocation);
  });
  const blocked = blocker.state === 'blocked';

  return {
    guard,
    pass,
    asking: pending !== null || blocked,
    confirm: () => {
      if (pending !== null) pass(confirm);
      if (blocked) blocker.proceed();
    },
    cancel: () => {
      cancel();
      if (blocked) blocker.reset();
    },
  };
}
