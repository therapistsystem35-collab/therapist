import { useState, type ReactElement, type ReactNode } from 'react';
import { Popover as PopoverRoot, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/cn';

const WIDTH = { auto: 'w-auto min-w-32', sm: 'w-56', md: 'w-72', lg: 'w-96' } as const;

/**
 * Panel opened from a trigger (Radix: Esc, outside click, focus return).
 * Uncontrolled by default; pass `open` + `onOpenChange` when the page needs to close it itself.
 * The trigger must accept a ref (kit Button does).
 */
export function Popover({
  trigger,
  children,
  align = 'start',
  open,
  onOpenChange,
  label,
  width = 'auto',
  id,
  contentClassName,
}: {
  trigger: ReactElement;
  children: ReactNode | ((close: () => void) => ReactNode);
  align?: 'start' | 'center' | 'end';
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
  label?: string;
  width?: keyof typeof WIDTH;
  id?: string;
  /** Extra classes on the panel, merged last (a page's own face, e.g. the patient dark filter popover). */
  contentClassName?: string;
}) {
  const [innerOpen, setInnerOpen] = useState(false);
  const controlled = open !== undefined;
  const isOpen = controlled ? open : innerOpen;
  const setOpen = (next: boolean) => {
    if (!controlled) {
      setInnerOpen(next);
    }
    onOpenChange?.(next);
  };

  return (
    <PopoverRoot open={isOpen} onOpenChange={setOpen}>
      <PopoverTrigger asChild>{trigger}</PopoverTrigger>
      <PopoverContent
        id={id}
        align={align}
        sideOffset={8}
        collisionPadding={{ top: 16, left: 16, right: 16, bottom: 88 }}
        aria-label={label}
        className={cn('max-w-[calc(100vw-2rem)] rounded-lg p-3 text-sm shadow-overlay', WIDTH[width], contentClassName)}
      >
        {typeof children === 'function' ? children(() => setOpen(false)) : children}
      </PopoverContent>
    </PopoverRoot>
  );
}
