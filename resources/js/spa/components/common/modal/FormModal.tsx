import { useCallback, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Button } from '@/components/common/Button';
import { useBodyScrollLock, useClickOutside, useEscapeKey, useFocusTrap } from '@/lib/overlay';

/**
 * Form modal. Always mounted. Closes on overlay click, Esc, and the close button.
 * `locked` and `busy` block every close path. `beforeClose` can keep it open.
 * A validation failure must not close the modal: callers close only after a successful submit.
 */
export interface FormModalProps {
  title: ReactNode;
  subtitle?: ReactNode;
  titleHelp?: ReactNode;
  dialogId?: string;
  open: boolean;
  onClose: () => void;
  locked?: boolean;
  busy?: boolean;
  submitLabel?: ReactNode;
  cancelLabel?: ReactNode;
  busyLabel?: ReactNode;
  onSubmit?: () => void;
  beforeClose?: (close: () => void) => void;
  size?: 'md' | 'wide' | 'narrow';
  teleport?: boolean;
  dirtyKey?: string;
  headerTrailing?: ReactNode;
  children?: ReactNode;
}

const SIZE = { narrow: 'max-w-md', md: 'max-w-lg', wide: 'max-w-4xl' } as const;

export function FormModal({
  title,
  subtitle,
  titleHelp,
  dialogId = 'form-modal',
  open,
  onClose,
  locked = false,
  busy = false,
  submitLabel,
  cancelLabel = 'Cancel',
  busyLabel = 'Loading…',
  onSubmit,
  beforeClose,
  size = 'md',
  teleport = true,
  dirtyKey,
  headerTrailing,
  children,
}: FormModalProps) {
  const overlayRef = useRef<HTMLDivElement>(null);
  const [helpOpen, setHelpOpen] = useState(false);
  const helpRef = useRef<HTMLDivElement>(null);
  const pending = locked || busy;

  const requestClose = useCallback(() => {
    if (pending) {
      return;
    }
    if (beforeClose) {
      beforeClose(onClose);
      return;
    }
    onClose();
  }, [pending, beforeClose, onClose]);

  useFocusTrap(overlayRef, open);
  useBodyScrollLock(open);
  useEscapeKey(open, requestClose);
  useClickOutside(helpRef, helpOpen, () => setHelpOpen(false));

  const hasHelp = titleHelp !== undefined && titleHelp !== null && titleHelp !== '';
  const titleId = `${dialogId}-title`;
  const helpId = `${dialogId}-help`;

  const overlay = (
    <div
      ref={overlayRef}
      className={`fixed inset-0 z-50 items-center justify-center bg-black/45 p-4 ${open ? 'flex' : 'hidden'}`}
      role="dialog"
      aria-modal="true"
      aria-labelledby={titleId}
      data-unsaved-key={dirtyKey}
      tabIndex={-1}
      onClick={(event) => {
        if (event.target === event.currentTarget) {
          requestClose();
        }
      }}
    >
      <div
        className={`flex max-h-[90vh] w-full flex-col overflow-hidden rounded-card border border-border bg-surface shadow-overlay ${SIZE[size]}`}
        onClick={(event) => event.stopPropagation()}
      >
        <div className="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
          <div
            ref={helpRef}
            onKeyDown={(event) => {
              if (hasHelp && event.key === 'Escape' && helpOpen) {
                event.stopPropagation();
                setHelpOpen(false);
              }
            }}
          >
            <div className="flex items-center gap-2">
              <h2 id={titleId} className="text-base font-semibold text-foreground">
                {title}
              </h2>
              {hasHelp && (
                <button
                  type="button"
                  className="inline-flex size-6 items-center justify-center rounded-full text-muted-foreground"
                  onClick={() => setHelpOpen((value) => !value)}
                  aria-expanded={helpOpen ? 'true' : 'false'}
                  aria-controls={helpId}
                  aria-label="About this form"
                >
                  ?
                </button>
              )}
            </div>
            {hasHelp ? (
              <div id={helpId} role="region" aria-label="Form guidance" hidden={!helpOpen}>
                <p className="mt-1 text-control text-muted-foreground">{titleHelp}</p>
              </div>
            ) : (
              subtitle !== undefined && subtitle !== null && subtitle !== '' && <p className="mt-1 text-control text-muted-foreground">{subtitle}</p>
            )}
          </div>
          <div className="flex items-center gap-2">
            {headerTrailing}
            <button
              type="button"
              className="rounded-control p-1 text-muted-foreground outline-none focus-visible:shadow-focus disabled:opacity-60"
              onClick={(event) => {
                event.stopPropagation();
                requestClose();
              }}
              disabled={pending}
              aria-label="Close"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <path d="M18 6 6 18M6 6l12 12" />
              </svg>
            </button>
          </div>
        </div>

        <div data-modal-body className="overflow-y-auto px-5 py-4">{children}</div>
        {submitLabel !== undefined && (
          <div className="flex justify-end gap-2 border-t border-border px-5 py-4">
            <Button variant="secondary" disabled={pending} onClick={requestClose}>
              {cancelLabel}
            </Button>
            <Button variant="primary" busy={pending} busyLabel={busyLabel} onClick={onSubmit}>
              {submitLabel}
            </Button>
          </div>
        )}
      </div>
    </div>
  );

  return teleport && typeof document !== 'undefined' ? createPortal(overlay, document.body) : overlay;
}
