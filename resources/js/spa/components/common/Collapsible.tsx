import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';

interface CollapsibleContextValue {
  open: boolean;
  setOpen: (open: boolean | ((value: boolean) => boolean)) => void;
}

const CollapsibleContext = createContext<CollapsibleContextValue | null>(null);

function useCollapsible(): CollapsibleContextValue {
  const ctx = useContext(CollapsibleContext);
  if (!ctx) {
    throw new Error('Collapsible.Trigger / Collapsible.Content must be inside <Collapsible>.');
  }
  return ctx;
}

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

/** Disclosure. `persistKey` remembers open or closed. `forceOpen` wins over the stored value. */
export function Collapsible({
  defaultOpen = false,
  persistKey,
  forceOpen = false,
  children,
}: {
  defaultOpen?: boolean;
  persistKey?: string | null;
  forceOpen?: boolean;
  children?: ReactNode;
}) {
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

  return (
    <CollapsibleContext.Provider value={{ open, setOpen }}>
      <div data-state={open ? 'open' : 'closed'} className="w-full">
        {children}
      </div>
    </CollapsibleContext.Provider>
  );
}

function CollapsibleTrigger({ children }: { children?: ReactNode }) {
  const { open, setOpen } = useCollapsible();
  return (
    <button
      type="button"
      aria-expanded={open ? 'true' : 'false'}
      className="flex h-8 w-full shrink-0 items-center gap-2 rounded-md px-2 text-left text-label font-medium text-foreground outline-none hover:bg-[color-mix(in_srgb,var(--muted-foreground)_12%,transparent)] focus-visible:shadow-focus group-data-[collapsible=icon]:-mt-8 group-data-[collapsible=icon]:opacity-0"
      onClick={() => setOpen((value) => !value)}
    >
      {children}
    </button>
  );
}

function CollapsibleContent({ children }: { children?: ReactNode }) {
  const { open } = useCollapsible();
  return (
    <div data-state={open ? 'open' : 'closed'} className="grid transition-[grid-template-rows] duration-200 data-[state=closed]:grid-rows-[0fr] data-[state=open]:grid-rows-[1fr]">
      <div className="overflow-hidden" aria-hidden={open ? 'false' : 'true'}>
        {children}
      </div>
    </div>
  );
}

export function useCollapsibleOpen(): boolean {
  return useCollapsible().open;
}

Collapsible.Trigger = CollapsibleTrigger;
Collapsible.Content = CollapsibleContent;
