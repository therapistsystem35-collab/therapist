import { useMemo } from 'react';

/*
 * The silent in-memory draft of a form modal (Filament modal-draft.js + the `formDrafts` store, minus its
 * blur-capture bug): closing with Esc, × or the overlay keeps what was typed, Cancel throws it away, a save
 * clears it, and reopening restores it. The draft lives in this module's Map, so it survives the modal
 * unmounting and a navigation between pages of the SPA, and is gone on a full reload. It is never written to
 * localStorage. One key per form and subject (`modal-booking:{patientId}`), shared by every page that opens it.
 *
 * The caller snapshots its own React state when the modal closes, so the latest typed value is kept even when
 * its field never lost focus.
 */
const drafts = new Map<string, object>();

export type ModalDraft<T extends object> = {
  /** The stored draft (a copy), or null. */
  read: () => T | null;
  save: (value: T) => void;
  clear: () => void;
};

export function useModalDraft<T extends object>(key: string): ModalDraft<T> {
  return useMemo(
    () => ({
      read: () => {
        const stored = drafts.get(key);
        return stored === undefined ? null : ({ ...stored } as T);
      },
      save: (value) => {
        drafts.set(key, { ...value });
      },
      clear: () => {
        drafts.delete(key);
      },
    }),
    [key],
  );
}

/** Forgets every draft. For tests; the app clears them by reloading. */
export function clearModalDrafts(): void {
  drafts.clear();
}
