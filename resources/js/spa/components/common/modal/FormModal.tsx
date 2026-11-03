import { useCallback, useRef, useState, type ReactNode } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/common/Button';
import { CircleHelpIcon, Icon, XIcon } from '@/components/common/icons';
import { cn } from '@/lib/cn';
import { useClickOutside } from '@/lib/overlay';

/**
 * Form modal on the Radix dialog (focus trap, scroll lock, focus return, one Esc closes one layer).
 * The page always renders it; the content mounts while open.
 * Esc, an overlay click, ×, and Cancel all go through `requestClose`: `locked` and `busy` block it,
 * and `beforeClose` can keep it open. A validation failure must not close the modal: callers close
 * only after a successful submit.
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
  dirtyKey?: string;
  headerTrailing?: ReactNode;
  children?: ReactNode;
}

const SIZE = { narrow: 'sm:max-w-md', md: 'sm:max-w-lg', wide: 'sm:max-w-4xl' } as const;

/** A click on a toast (sonner renders outside the dialog) must not count as an outside click. */
function isToastTarget(target: EventTarget | null): boolean {
  return target instanceof Element && target.closest('[data-sonner-toaster]') !== null;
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
  size = 'md',
  dirtyKey,
  headerTrailing,
  children,
}: FormModalProps) {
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

  useClickOutside(helpRef, helpOpen, () => setHelpOpen(false));

  const hasHelp = titleHelp !== undefined && titleHelp !== null && titleHelp !== '';
  const hasSubtitle = !hasHelp && subtitle !== undefined && subtitle !== null && subtitle !== '';
  const helpId = `${dialogId}-help`;

  return (
    <Dialog open={open} onOpenChange={(next) => { if (!next) requestClose(); }}>
      <DialogContent
        id={dialogId}
        data-unsaved-key={dirtyKey}
        showCloseButton={false}
        {...(hasSubtitle ? {} : { 'aria-describedby': undefined })}
        onEscapeKeyDown={(event) => {
          if (hasHelp && helpOpen) {
            event.preventDefault();
            setHelpOpen(false);
          }
        }}
        onInteractOutside={(event) => {
          if (isToastTarget(event.target)) {
            event.preventDefault();
          }
        }}
        className={cn('flex max-h-[90vh] flex-col gap-0 overflow-hidden rounded-card bg-surface p-0 shadow-overlay', SIZE[size])}
      >
        <div className="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
          <div ref={helpRef}>
            <div className="flex items-center gap-2">
              <DialogTitle className="text-base font-semibold text-foreground">{title}</DialogTitle>
              {hasHelp && (
                <Button
                  variant="ghost"
                  size="sm"
                  iconOnly
                  onClick={() => setHelpOpen((value) => !value)}
                  aria-expanded={helpOpen ? 'true' : 'false'}
                  aria-controls={helpId}
                  icon={<Icon icon={CircleHelpIcon} size="sm" />}
                >
                  About this form
                </Button>
              )}
            </div>
            {hasHelp ? (
              <div id={helpId} role="region" aria-label="Form guidance" hidden={!helpOpen}>
                <p className="mt-1 text-control text-muted-foreground">{titleHelp}</p>
              </div>
            ) : (
              hasSubtitle && <DialogDescription className="mt-1 text-control">{subtitle}</DialogDescription>
            )}
          </div>
          <div className="flex items-center gap-2">
            {headerTrailing}
            <Button variant="ghost" size="sm" iconOnly disabled={pending} onClick={requestClose} icon={<XIcon size={18} aria-hidden="true" />}>
              Close
            </Button>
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
      </DialogContent>
    </Dialog>
  );
}
