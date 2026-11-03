import { createContext, useContext, type ReactNode } from 'react';
import {
  Collapsible as CollapsibleRoot,
  CollapsibleContent as CollapsiblePanel,
  CollapsibleTrigger as CollapsibleButton,
} from '@/components/ui/collapsible';
import { useCollapsiblePersist } from './useCollapsiblePersist';

const CollapsibleOpenContext = createContext<boolean | null>(null);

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
  const [open, setOpen] = useCollapsiblePersist({ defaultOpen, persistKey, forceOpen });

  return (
    <CollapsibleOpenContext.Provider value={open}>
      <CollapsibleRoot open={open} onOpenChange={setOpen} className="w-full">
        {children}
      </CollapsibleRoot>
    </CollapsibleOpenContext.Provider>
  );
}

function CollapsibleTrigger({ children }: { children?: ReactNode }) {
  return (
    <CollapsibleButton className="flex h-8 w-full shrink-0 items-center gap-2 rounded-md px-2 text-left text-label font-medium text-foreground outline-none hover:bg-accent hover:text-accent-foreground focus-visible:shadow-focus group-data-[collapsible=icon]:-mt-8 group-data-[collapsible=icon]:opacity-0">
      {children}
    </CollapsibleButton>
  );
}

function CollapsibleContent({ children }: { children?: ReactNode }) {
  return (
    <CollapsiblePanel className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down">
      {children}
    </CollapsiblePanel>
  );
}

export function useCollapsibleOpen(): boolean {
  const open = useContext(CollapsibleOpenContext);
  if (open === null) {
    throw new Error('Collapsible.Trigger / Collapsible.Content must be inside <Collapsible>.');
  }
  return open;
}

Collapsible.Trigger = CollapsibleTrigger;
Collapsible.Content = CollapsibleContent;
