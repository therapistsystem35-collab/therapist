import { useRef, useState, type ReactNode } from 'react';
import { cn } from '../../lib/cn';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';

/**
 * DropdownMenu — React port of resources/views/components/laralcn/dropdown-menu.blade.php
 * (header avatar menus).
 *
 *   div.relative.inline-block.text-left
 *     div[aria-haspopup=menu][aria-expanded] > {trigger}
 *     div[role=menu].absolute.z-50.mt-2.min-w-[8rem]… (align classes)  > {children}
 *
 * `children` may be a function receiving `close()` so menu items can close the menu.
 */
export type DropdownAlign = 'start' | 'center' | 'end';

const ALIGN: Record<DropdownAlign, string> = {
  end: 'right-0 origin-top-right',
  center: 'left-1/2 -translate-x-1/2 origin-top',
  start: 'left-0 origin-top-left',
};

export interface DropdownMenuProps {
  trigger: ReactNode;
  align?: DropdownAlign;
  className?: string;
  children: ReactNode | ((close: () => void) => ReactNode);
}

export function DropdownMenu({ trigger, align = 'start', className, children }: DropdownMenuProps) {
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
        <div
          role="menu"
          className={cn(
            'absolute z-50 mt-2 min-w-[8rem] overflow-x-hidden overflow-y-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-md',
            ALIGN[align],
            className,
          )}
        >
          {typeof children === 'function' ? children(close) : children}
        </div>
      )}
    </div>
  );
}
