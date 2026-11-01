import { useRef, useState, type ReactNode } from 'react';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';

export type DropdownAlign = 'start' | 'center' | 'end';

const ALIGN: Record<DropdownAlign, string> = {
  end: 'right-0 origin-top-right',
  center: 'left-1/2 -translate-x-1/2 origin-top',
  start: 'left-0 origin-top-left',
};

/** Menu opened from a trigger. Children may be a function that receives `close`. */
export function DropdownMenu({
  trigger,
  align = 'start',
  children,
}: {
  trigger: ReactNode;
  align?: DropdownAlign;
  children: ReactNode | ((close: () => void) => ReactNode);
}) {
  const [open, setOpen] = useState(false);
  const rootRef = useRef<HTMLDivElement>(null);
  const close = () => setOpen(false);

  useClickOutside(rootRef, open, close);
  useEscapeKey(open, close);

  return (
    <div ref={rootRef} className="relative inline-block text-left">
      <div onClick={() => setOpen((value) => !value)} aria-expanded={open ? 'true' : 'false'} aria-haspopup="menu">
        {trigger}
      </div>
      {open && (
        <div role="menu" className={`absolute z-50 mt-2 min-w-56 overflow-auto rounded-control border border-border bg-surface p-1 text-foreground shadow-card ${ALIGN[align]}`}>
          {typeof children === 'function' ? children(close) : children}
        </div>
      )}
    </div>
  );
}
