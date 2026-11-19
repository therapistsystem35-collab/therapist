import { createContext, createElement, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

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
