import { createContext, useContext, useEffect, useState, type HTMLAttributes, type ReactNode } from 'react';
import { cn } from '../../lib/cn';

/**
 * Collapsible — React port of resources/views/components/laralcn/collapsible/{index,trigger,content}.blade.php.
 *
 *   div.group/collapsible[data-state=open|closed]
 *     button (trigger, aria-expanded)
 *     div.laralcn-collapsible-content[data-state] > div.laralcn-collapsible-content__inner[aria-hidden]
 *
 * Height animation comes from resources/css/laralcn-collapsible.css (grid-template-rows 0fr → 1fr).
 * `persistKey` stores open/closed in localStorage (sidebar nav groups use `laralcn.navGroup.{panel}.{md5(label)}`);
 * `forceOpen` wins over the stored value (group containing the active page).
 */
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

export interface CollapsibleProps extends Omit<HTMLAttributes<HTMLDivElement>, 'onChange'> {
  defaultOpen?: boolean;
  persistKey?: string | null;
  forceOpen?: boolean;
  children?: ReactNode;
}

export function Collapsible({ defaultOpen = false, persistKey, forceOpen = false, className, children, ...rest }: CollapsibleProps) {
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
      <div data-state={open ? 'open' : 'closed'} className={cn('group/collapsible', className)} {...rest}>
        {children}
      </div>
    </CollapsibleContext.Provider>
  );
}

function CollapsibleTrigger({ className, children, onClick, ...rest }: HTMLAttributes<HTMLButtonElement>) {
  const { open, setOpen } = useCollapsible();
  return (
    <button
      type="button"
      aria-expanded={open ? 'true' : 'false'}
      className={cn('outline-none focus-visible:ring-ring/50 focus-visible:ring-[3px]', className)}
      onClick={(event) => {
        setOpen((value) => !value);
        onClick?.(event);
      }}
      {...rest}
    >
      {children}
    </button>
  );
}

function CollapsibleContent({ className, children, ...rest }: HTMLAttributes<HTMLDivElement>) {
  const { open } = useCollapsible();
  return (
    <div data-state={open ? 'open' : 'closed'} className={cn('laralcn-collapsible-content', className)} {...rest}>
      <div className="laralcn-collapsible-content__inner" aria-hidden={open ? 'false' : 'true'}>
        {children}
      </div>
    </div>
  );
}

/** Expose `open` to children that render differently (e.g. the rotating chevron). */
export function useCollapsibleOpen(): boolean {
  return useCollapsible().open;
}

Collapsible.Trigger = CollapsibleTrigger;
Collapsible.Content = CollapsibleContent;
