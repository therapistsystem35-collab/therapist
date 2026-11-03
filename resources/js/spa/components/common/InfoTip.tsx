import { useId, useRef, useState, type ReactNode } from 'react';
import { useClickOutside } from '@/lib/overlay';
import { Icon, InfoIcon } from './icons';

/** Click, tap, or keyboard popover. Content stays in the DOM so screen readers can reach it. */
export function InfoTip({ label = 'More info', id, children }: { label?: string; id?: string; children: ReactNode }) {
  const autoId = useId();
  const tipId = id ?? `info-tip-${autoId.replace(/:/g, '')}`;
  const [open, setOpen] = useState(false);
  const rootRef = useRef<HTMLSpanElement>(null);

  useClickOutside(rootRef, open, () => setOpen(false));

  return (
    <span
      ref={rootRef}
      className="relative inline-flex"
      onKeyDown={(event) => {
        if (event.key === 'Escape' && open) {
          event.stopPropagation();
          setOpen(false);
        }
      }}
    >
      <button
        type="button"
        className="inline-flex size-6 items-center justify-center rounded-full text-muted-foreground outline-none focus-visible:shadow-focus"
        aria-label={label}
        aria-controls={tipId}
        aria-expanded={open ? 'true' : 'false'}
        onClick={() => setOpen((value) => !value)}
      >
        <Icon icon={InfoIcon} />
      </button>
      <span
        id={tipId}
        className="absolute left-0 top-full z-50 mt-1 w-64 rounded-control border border-border bg-surface p-3 text-control text-foreground shadow-card"
        role="note"
        hidden={!open}
      >
        {children}
      </span>
    </span>
  );
}
