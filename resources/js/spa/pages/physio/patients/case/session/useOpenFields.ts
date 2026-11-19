import { useState } from 'react';

/**
 * The fields of a modal the page always renders: they start from `initial()` each time the modal opens, and `dirty`
 * is true while it is open and they differ from that start (it feeds the case page's unsaved-changes guard).
 */
export function useOpenFields<T extends object>(open: boolean, initial: () => T) {
  const [fields, setFields] = useState<T>(initial);
  const [base, setBase] = useState<T>(fields);
  const [wasOpen, setWasOpen] = useState(open);

  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      const next = initial();
      setFields(next);
      setBase(next);
    }
  }

  return {
    fields,
    set: (patch: Partial<T>) => setFields((current) => ({ ...current, ...patch })),
    dirty: open && JSON.stringify(fields) !== JSON.stringify(base),
  };
}
