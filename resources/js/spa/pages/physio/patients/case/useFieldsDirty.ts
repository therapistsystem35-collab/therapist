import { useState } from 'react';

/**
 * True once a modal's fields differ from what they held when it opened. FormModal sees typing in text fields on its
 * own; this covers the choices it cannot see (severity cells, sliders, date pickers).
 */
export function useFieldsDirty(open: boolean, fields: object): boolean {
  const json = JSON.stringify(fields);
  const [wasOpen, setWasOpen] = useState(open);
  const [snapshot, setSnapshot] = useState<string | null>(open ? json : null);

  if (open !== wasOpen) {
    setWasOpen(open);
    setSnapshot(open ? json : null);
  }

  return open && snapshot !== null && snapshot !== json;
}
