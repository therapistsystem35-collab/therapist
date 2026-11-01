import { useId, useRef, useState, type ReactNode } from 'react';
import { cn } from '../../lib/cn';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';

/**
 * Popover — the same panel as DropdownMenu (border, bg-popover, shadow, z-50),
 * opened as a dialog rather than a menu. InfoTip stays the info-icon popover.
 */
export function Popover({
  trigger,
  children,
  align = 'start',
  className,
}: {
  trigger: ReactNode;
  children: ReactNode | ((close: () => void) => ReactNode);
  align?: 'start' | 'end';
  className?: string;
}) {
  const [open, setOpen] = useState(false);
  const rootRef = useRef<HTMLDivElement>(null);
  const panelId = useId();
  const close = () => setOpen(false);

  useClickOutside(rootRef, open, close);
  useEscapeKey(open, close);

  return (
    <div ref={rootRef} className="relative inline-block text-left">
      <div onClick={() => setOpen((value) => !value)} aria-expanded={open ? 'true' : 'false'} aria-haspopup="dialog" aria-controls={panelId}>
        {trigger}
      </div>
      {open && (
        <div
          id={panelId}
          role="dialog"
          className={cn(
            'absolute z-50 mt-2 min-w-[8rem] rounded-md border bg-popover p-3 text-popover-foreground shadow-md',
            align === 'end' ? 'right-0 origin-top-right' : 'left-0 origin-top-left',
            className,
          )}
        >
          {typeof children === 'function' ? children(close) : children}
        </div>
      )}
    </div>
  );
}
