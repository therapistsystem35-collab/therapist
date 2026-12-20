import { useEffect, useState } from 'react';

function readStored(key: string | null | undefined): boolean | null {
  if (!key) {
    return null;
  }
  try {
    const stored = window.localStorage.getItem(key);
    return stored === 'true' ? true : stored === 'false' ? false : null;
  } catch {
    return null;
  }
}

/** Open state for a disclosure. `persistKey` remembers it in localStorage; `forceOpen` wins over the stored value. */
export function useCollapsiblePersist({
  defaultOpen = false,
  persistKey,
  forceOpen = false,
}: {
  defaultOpen?: boolean;
  persistKey?: string | null;
  forceOpen?: boolean;
}): [boolean, (open: boolean) => void] {
  const [open, setOpen] = useState<boolean>(() => {
    if (forceOpen) {
      return true;
    }
    return readStored(persistKey) ?? defaultOpen;
  });

  useEffect(() => {
    if (!persistKey) {
      return;
    }
    try {
      window.localStorage.setItem(persistKey, open ? 'true' : 'false');
    } catch {
      // private mode / blocked storage
    }
  }, [persistKey, open]);

  return [open, setOpen];
}
