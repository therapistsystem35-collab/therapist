import { useCallback, useRef, useState, type ReactNode } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/common/Button';
import { CircleHelpIcon, Icon, XIcon } from '@/components/common/icons';
import { cn } from '@/lib/cn';
import { useClickOutside } from '@/lib/overlay';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * Form modal on the Radix dialog (focus trap, scroll lock, focus return, one Esc closes one layer).
 * The page always renders it; the content mounts while open.
 * Esc, an overlay click, ×, and Cancel all go through `requestClose`: `locked` and `busy` block it,
 * and `beforeClose` can keep it open. A validation failure must not close the modal: callers close
 * only after a successful submit.
 */
/**
 * The modal body owns the layout of what a page puts in it (before Phase 9 a Physio-only stylesheet did this):
 * a 1rem column; plain <form> / <fieldset> stack the same way; a plain <label> stacks its text over its control;
 * a plain <table> is a label/value sheet. Kit components carry their own classes and are not affected.
 */
const MODAL_BODY = [
  'flex flex-col gap-4 overflow-y-auto px-5 py-4 text-foreground',
  '[&_form]:flex [&_form]:min-w-0 [&_form]:flex-col [&_form]:gap-4',
  '[&_fieldset:not(.contents)]:m-0 [&_fieldset:not(.contents)]:flex [&_fieldset:not(.contents)]:min-w-0 [&_fieldset:not(.contents)]:flex-col [&_fieldset:not(.contents)]:gap-4 [&_fieldset:not(.contents)]:border-0 [&_fieldset:not(.contents)]:p-0',
  '[&_label:not([class])]:flex [&_label:not([class])]:flex-col [&_label:not([class])]:gap-1.5 [&_label:not([class])]:text-label [&_label:not([class])]:font-medium',
  '[&_table]:w-full [&_table]:border-collapse [&_table]:text-control',
  '[&_:is(th,td)]:border-b [&_:is(th,td)]:px-0 [&_:is(th,td)]:py-3 [&_:is(th,td)]:text-start [&_:is(th,td)]:align-top',
  '[&_th]:w-32 [&_th]:text-label [&_th]:font-medium [&_th]:text-muted-foreground',
].join(' ');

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
  cancelLabel,
  busyLabel,
  onSubmit,
  beforeClose,
  size = 'md',
  dirtyKey,
  headerTrailing,
  children,
}: FormModalProps) {
  const { t } = useT();
  cancelLabel ??= t('kit.cancel');
  busyLabel ??= t('kit.loading_ellipsis');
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
        className={cn('flex max-h-[90vh] flex-col gap-0 overflow-hidden rounded-lg bg-background p-0 shadow-overlay', SIZE[size])}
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
                >{t('kit.app.common_modal_form_modal.about_this_form')}</Button>
              )}
            </div>
            {hasHelp ? (
              <div id={helpId} role="region" aria-label={t('kit.form_guidance')} hidden={!helpOpen}>
                <p className="mt-1 text-control text-muted-foreground">{titleHelp}</p>
              </div>
            ) : (
              hasSubtitle && <DialogDescription className="mt-1 text-control">{subtitle}</DialogDescription>
            )}
          </div>
          <div className="flex items-center gap-2">
            {headerTrailing}
            <Button variant="ghost" size="sm" iconOnly disabled={pending} onClick={requestClose} icon={<XIcon size={18} aria-hidden="true" />}>
              {t('kit.close')}
            </Button>
          </div>
        </div>

        <div data-modal-body className={MODAL_BODY}>{children}</div>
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
