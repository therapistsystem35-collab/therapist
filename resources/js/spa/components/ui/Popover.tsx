import { forwardRef, useId, useRef, useState, type ReactNode } from 'react';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';

/** Panel opened as a dialog. InfoTip stays the info-icon popover. */
export function Popover({
  trigger,
  children,
  align = 'start',
}: {
  trigger: ReactNode;
  children: ReactNode | ((close: () => void) => ReactNode);
  align?: 'start' | 'end';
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
          className={`absolute z-50 mt-2 min-w-32 rounded-control border border-border bg-surface p-3 text-control text-foreground shadow-card ${align === 'end' ? 'right-0 origin-top-right' : 'left-0 origin-top-left'}`}
        >
          {typeof children === 'function' ? children(close) : children}
        </div>
      )}
    </div>
  );
}

/** Positions a page-owned panel under its trigger. The page keeps the open state and outside-click ref. */
export const PopoverAnchor = forwardRef<HTMLDivElement, { children?: ReactNode }>(function PopoverAnchor({ children }, ref) {
  return (
    <div ref={ref} className="relative">
      {children}
    </div>
  );
});

/** The floating panel for a PopoverAnchor, opened under the trigger's end edge. */
export function PopoverPanel({
  id,
  width = 'sm',
  role,
  label,
  children,
}: {
  id: string;
  width?: 'sm' | 'md';
  role?: 'dialog';
  label?: string;
  children?: ReactNode;
}) {
  return (
    <div
      id={id}
      role={role}
      aria-label={label}
      className={`absolute end-0 z-20 mt-2 rounded-card border border-border bg-surface p-3 shadow-overlay ${width === 'md' ? 'w-72' : 'w-56'}`}
    >
      {children}
    </div>
  );
}
