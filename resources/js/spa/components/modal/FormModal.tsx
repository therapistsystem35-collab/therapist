import { useCallback, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { cn } from '../../lib/cn';
import { Button } from '../ui/Button';
import { useBodyScrollLock, useClickOutside, useEscapeKey, useFocusTrap } from '../../lib/overlay';

/**
 * FormModal — React port of resources/views/components/form-modal.blade.php (Pattern A).
 * Spec: docs/[09] Sweid/react-conversion/pages/_shared/components.md §2.1
 *
 * Same markup/classes as the expanded Blade:
 *   div.tm-overlay[.tl-modal-overlay][.is-open][.tm-overlay--locked] role=dialog
 *   └ div.tm-modal > .tm-modal__header (.tm-modal__heading, .tm-modal__header-trailing) + .tm-modal__body
 *
 * Behavior parity:
 * - Always mounted; visibility is the `.is-open` class (form-modal.css: `.tm-overlay { display:none }`).
 * - Closes on overlay click, Esc and ×; all blocked while `locked` (Blade `lockWhen`).
 * - `beforeClose` replaces the Physio unsaved-changes guard (`dirtyKey` → $store.unsavedChanges.requestClose):
 *   call `close()` to proceed or skip it to keep the modal open.
 * - A validation failure must NOT close the modal: callers close only after a successful submit.
 */
export interface FormModalProps {
  title: ReactNode;
  subtitle?: ReactNode;
  /** Tap-to-reveal help copy beside the title (replaces the subtitle when set). */
  titleHelp?: ReactNode;
  dialogId?: string;
  open: boolean;
  onClose: () => void;
  /** Blade `lockWhen`: true while submitting — blocks every close path and disables ×. */
  locked?: boolean;
  /** Same lock, named the way the design-system contract names it. */
  busy?: boolean;
  /** When set, the modal draws the footer with Button. The page does not pass footer buttons. */
  submitLabel?: ReactNode;
  cancelLabel?: ReactNode;
  busyLabel?: ReactNode;
  onSubmit?: () => void;
  /** Blade `dirtyKey` guard; receives the real close function. */
  beforeClose?: (close: () => void) => void;
  overlayClass?: string;
  modalClass?: string;
  /** Render in document.body + `tl-modal-overlay` (viewport-centred). */
  teleport?: boolean;
  /** Blade `dirtyKey` → `data-unsaved-key` attribute on the overlay. */
  dirtyKey?: string;
  headerTrailing?: ReactNode;
  children?: ReactNode;
}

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
  overlayClass,
  modalClass,
  teleport = false,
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
      className={cn(
        'tm-overlay',
        teleport && 'tl-modal-overlay',
        open && 'is-open',
        pending && 'tm-overlay--locked',
        overlayClass,
      )}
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
      <div className={cn('tm-modal', modalClass)} onClick={(event) => event.stopPropagation()}>
        <div className="tm-modal__header">
          <div
            ref={helpRef}
            className={cn('tm-modal__heading', hasHelp && 'tm-modal__heading--with-help')}
            onKeyDown={(event) => {
              if (hasHelp && event.key === 'Escape' && helpOpen) {
                event.stopPropagation();
                setHelpOpen(false);
              }
            }}
          >
            <div className="tm-modal__title-row">
              <h2 id={titleId} className="tm-modal__title">
                {title}
              </h2>
              {hasHelp && (
                <button
                  type="button"
                  className="tm-modal__help-btn"
                  onClick={() => setHelpOpen((value) => !value)}
                  aria-expanded={helpOpen ? 'true' : 'false'}
                  aria-controls={helpId}
                  aria-label="About this form"
                >
                  <span className="tm-modal__help-btn-glyph" aria-hidden="true">
                    ?
                  </span>
                </button>
              )}
            </div>
            {hasHelp ? (
              <div
                id={helpId}
                className="tm-modal__help-panel"
                role="region"
                aria-label="Form guidance"
                hidden={!helpOpen}
              >
                <p className="tm-modal__help-text">{titleHelp}</p>
              </div>
            ) : (
              subtitle !== undefined &&
              subtitle !== null &&
              subtitle !== '' && <p className="tm-modal__subtitle">{subtitle}</p>
            )}
          </div>
          <div className="tm-modal__header-trailing">
            {headerTrailing}
            <button
              type="button"
              className="tm-modal__close"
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

        <div className="tm-modal__body">{children}</div>
        {submitLabel !== undefined && (
          <div className="tm-footer">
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
