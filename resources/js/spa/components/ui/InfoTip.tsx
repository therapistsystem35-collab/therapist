import { useId, useRef, useState, type ReactNode } from 'react';
import { useClickOutside } from '../../lib/overlay';

/**
 * InfoTip — React port of resources/views/components/ui/info-tip.blade.php.
 * Click/tap/keyboard popover; content stays in the DOM (hidden) so screen readers can reach it.
 *
 *   span.ui-info-tip > button.ui-info-tip__btn[aria-expanded] (info svg 16px) + span.ui-info-tip__pop role=note
 */
export function InfoTip({ label = 'More info', id, children }: { label?: string; id?: string; children: ReactNode }) {
  const autoId = useId();
  const tipId = id ?? `info-tip-${autoId.replace(/:/g, '')}`;
  const [open, setOpen] = useState(false);
  const rootRef = useRef<HTMLSpanElement>(null);

  useClickOutside(rootRef, open, () => setOpen(false));

  return (
    <span
      ref={rootRef}
      className="ui-info-tip"
      onKeyDown={(event) => {
        if (event.key === 'Escape' && open) {
          event.stopPropagation();
          setOpen(false);
        }
      }}
    >
      <button
        type="button"
        className="ui-info-tip__btn"
        aria-label={label}
        aria-controls={tipId}
        aria-expanded={open ? 'true' : 'false'}
        onClick={() => setOpen((value) => !value)}
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <circle cx="12" cy="12" r="9" />
          <path d="M12 11v5" />
          <path d="M12 8h.01" />
        </svg>
      </button>
      <span id={tipId} className="ui-info-tip__pop" role="note" hidden={!open}>
        {children}
      </span>
    </span>
  );
}
