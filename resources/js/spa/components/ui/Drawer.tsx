import { XMarkIcon } from '@heroicons/react/24/outline';
import { useId, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { useBodyScrollLock, useEscapeKey, useFocusTrap } from '../../lib/overlay';

/** Side panel. Props: open, title, onClose, children. */
export function Drawer({ open, title, onClose, children }: { open: boolean; title: ReactNode; onClose: () => void; children?: ReactNode }) {
  const overlayRef = useRef<HTMLDivElement>(null);
  const titleId = useId();

  useFocusTrap(overlayRef, open);
  useBodyScrollLock(open);
  useEscapeKey(open, onClose);

  if (!open || typeof document === 'undefined') {
    return null;
  }

  return createPortal(
    <div ref={overlayRef} className="fixed inset-0 z-[80]">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
        className="absolute inset-y-0 end-0 z-10 flex h-full w-full max-w-md flex-col bg-surface shadow-overlay"
      >
        <div className="flex items-center gap-3 border-b border-border px-4 py-3">
          <h2 id={titleId} className="min-w-0 flex-1 text-base font-semibold">
            {title}
          </h2>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="inline-flex size-10 items-center justify-center rounded-control text-muted hover:bg-primary/10 hover:text-primary focus-visible:shadow-focus"
          >
            <XMarkIcon className="size-5" aria-hidden="true" />
          </button>
        </div>
        <div className="min-h-0 flex-1 overflow-y-auto p-4">{children}</div>
      </div>
      <button type="button" aria-label="Close panel" onClick={onClose} className="absolute inset-0 bg-black/40" />
    </div>,
    document.body,
  );
}
