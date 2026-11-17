import { useCallback, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/common/Button';
import { CircleHelpIcon, Icon, XIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { cn } from '@/lib/cn';
import { useClickOutside } from '@/lib/overlay';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * Form modal on the Radix dialog (focus trap, scroll lock, focus return, one Esc closes one layer).
 * The page always renders it; the content mounts while open.
 * Esc, an overlay click, ×, and Cancel all go through `requestClose`: `locked` and `busy` block it,
 * and `beforeClose` can keep it open. A validation failure must not close the modal: callers close
 * only after a successful submit.
 * Unsaved changes: once the user edits a text field, textarea or select inside the modal, `requestClose`
 * asks before discarding. Pages whose edits the modal can't see (pickers, canvases), or that save
 * without closing, pass `dirty` instead.
 * A page with its own `<form id onSubmit>` passes that id as `formId`: the footer submit button then submits
 * the form (`type="submit" form={formId}`), so a click and Enter in a field take the same path; `onSubmit` is unused.
 */
/**
 * The modal body owns the layout of what a page puts in it:
 * a 1rem column; plain <form> / <fieldset> stack the same way; a plain <label> stacks its text over its control;
 * a plain <table> is a label/value sheet. Kit components carry their own classes and are not affected.
 */
const MODAL_BODY = [
  'min-h-0 flex-1 flex flex-col gap-4 overflow-y-auto overflow-x-hidden px-5 py-4 text-foreground',
  '[&_form]:flex [&_form]:min-w-0 [&_form]:flex-col [&_form]:gap-4',
  '[&_fieldset:not(.contents)]:m-0 [&_fieldset:not(.contents)]:flex [&_fieldset:not(.contents)]:min-w-0 [&_fieldset:not(.contents)]:flex-col [&_fieldset:not(.contents)]:gap-4 [&_fieldset:not(.contents)]:border-0 [&_fieldset:not(.contents)]:p-0',
  '[&_label:not([class])]:flex [&_label:not([class])]:flex-col [&_label:not([class])]:gap-1.5 [&_label:not([class])]:text-label [&_label:not([class])]:font-medium',
  '[&_table]:w-full [&_table]:border-collapse [&_table]:text-sm',
  '[&_:is(th,td)]:border-b [&_:is(th,td)]:px-0 [&_:is(th,td)]:py-3 [&_:is(th,td)]:text-start [&_:is(th,td)]:align-top',
  '[&_th]:w-32 [&_th]:text-label [&_th]:font-medium [&_th]:text-muted-foreground',
].join(' ');

/** `bodyFlush`: the content owns its padding, scrolling and footer (FilesBrowser); the Filament global docs modal body. */
const MODAL_BODY_FLUSH = 'min-h-0 flex-1 flex flex-col overflow-hidden text-foreground';

/** `headerTone="subtle"`: the Filament modal header (bg-subtle, a border-tile bottom line). */
const HEADER_TONE = { default: 'border-border', subtle: 'border-tile bg-subtle' } as const;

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
  formId?: string;
  beforeClose?: (close: () => void) => void;
  /** `files`: the Filament global docs modal, 1040px wide and min(720px, 100dvh - 2rem) tall. */
  size?: 'md' | 'lg' | 'wide' | 'xl' | 'narrow' | 'files';
  /** Header background. Default `default` (unchanged); `subtle` is the Filament modal header. */
  headerTone?: 'default' | 'subtle';
  /** The body drops its padding, gap and scroll so the content lays itself out (FilesBrowser). Default false. */
  bodyFlush?: boolean;
  dirtyKey?: string;
  dirty?: boolean;
  headerTrailing?: ReactNode;
  /**
   * Custom footer actions (Search / Create, multi-step flows). Renders in the separated footer strip.
   * When set, `submitLabel` / Cancel / `onSubmit` / `formId` are ignored for the footer.
   */
  footer?: ReactNode;
  /** With a custom `footer`, also renders the kit Cancel before it (through `requestClose`). Default false. */
  footerCancel?: boolean;
  children?: ReactNode;
}

const SIZE = {
  narrow: 'sm:max-w-md',
  md: 'sm:max-w-lg',
  lg: 'sm:max-w-3xl',
  wide: 'sm:max-w-4xl',
  xl: 'sm:max-w-6xl',
  files: 'h-[min(720px,calc(100dvh-2rem))] max-h-[calc(100dvh-2rem)] sm:max-w-[1040px]',
} as const;

const UNTRACKED_INPUT_TYPES = new Set(['search', 'file', 'hidden']);

/** A click on a toast (sonner renders outside the dialog) must not count as an outside click. */
function isToastTarget(target: EventTarget | null): boolean {
  return target instanceof Element && target.closest('[data-sonner-toaster]') !== null;
}

/** True for a change the user made to a form field (search boxes and file pickers don't count). */
function isFieldEdit(target: EventTarget | null): boolean {
  if (target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement) {
    return true;
  }
  return target instanceof HTMLInputElement && !UNTRACKED_INPUT_TYPES.has(target.type);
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
  formId,
  beforeClose,
  size = 'md',
  headerTone = 'default',
  bodyFlush = false,
  dirtyKey,
  dirty,
  headerTrailing,
  footer,
  footerCancel = false,
  children,
}: FormModalProps) {
  const { t } = useT();
  cancelLabel ??= t('kit.cancel');
  busyLabel ??= t('kit.loading_ellipsis');
  const [helpOpen, setHelpOpen] = useState(false);
  const [edited, setEdited] = useState(false);
  const [confirmingDiscard, setConfirmingDiscard] = useState(false);
  const [wasOpen, setWasOpen] = useState(open);
  const helpRef = useRef<HTMLDivElement>(null);
  const pending = locked || busy;
  const unsaved = dirty ?? edited;

  if (open !== wasOpen) {
    setWasOpen(open);
    setEdited(false);
    setConfirmingDiscard(false);
  }

  const requestClose = useCallback(() => {
    if (pending) {
      return;
    }
    if (beforeClose) {
      beforeClose(onClose);
      return;
    }
    if (unsaved) {
      setConfirmingDiscard(true);
      return;
    }
    onClose();
  }, [pending, beforeClose, unsaved, onClose]);

  const trackEdit = useCallback((event: FormEvent<HTMLDivElement>) => {
    if (isFieldEdit(event.target)) {
      setEdited(true);
    }
  }, []);

  useClickOutside(helpRef, helpOpen, () => setHelpOpen(false));

  const hasHelp = titleHelp !== undefined && titleHelp !== null && titleHelp !== '';
  const hasSubtitle = !hasHelp && subtitle !== undefined && subtitle !== null && subtitle !== '';
  const helpId = `${dialogId}-help`;

  return (
    <>
      <Dialog open={open} onOpenChange={(next) => { if (!next) requestClose(); }}>
        <DialogContent
          id={dialogId}
          data-unsaved-key={dirtyKey}
          data-unsaved={unsaved ? 'true' : undefined}
          onChange={trackEdit}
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
          <div className={cn('flex items-start justify-between gap-3 border-b px-5 py-4', HEADER_TONE[headerTone])}>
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
                    icon={<Icon icon={CircleHelpIcon} />}
                  >{t('kit.app.common_modal_form_modal.about_this_form')}</Button>
                )}
              </div>
              {hasHelp ? (
                <div id={helpId} role="region" aria-label={t('kit.form_guidance')} hidden={!helpOpen}>
                  <p className="mt-1 text-sm text-muted-foreground">{titleHelp}</p>
                </div>
              ) : (
                hasSubtitle && <DialogDescription className="mt-1 text-sm">{subtitle}</DialogDescription>
              )}
            </div>
            <div className="flex items-center gap-2">
              {headerTrailing}
              <Button variant="ghost" size="sm" iconOnly disabled={pending} onClick={requestClose} icon={<XIcon aria-hidden="true" />}>
                {t('kit.close')}
              </Button>
            </div>
          </div>

          <div data-modal-body className={bodyFlush ? MODAL_BODY_FLUSH : MODAL_BODY}>{children}</div>
          {footer !== undefined || submitLabel !== undefined ? (
            <div className="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-border bg-muted/40 px-5 py-4">
              {footer !== undefined ? (
                <>
                  {footerCancel ? (
                    <Button variant="secondary" disabled={pending} onClick={requestClose}>
                      {cancelLabel}
                    </Button>
                  ) : null}
                  {footer}
                </>
              ) : (
                <>
                  <Button variant="secondary" disabled={pending} onClick={requestClose}>
                    {cancelLabel}
                  </Button>
                  {formId !== undefined ? (
                    <Button variant="primary" type="submit" form={formId} busy={pending} busyLabel={busyLabel}>
                      {submitLabel}
                    </Button>
                  ) : (
                    <Button variant="primary" busy={pending} busyLabel={busyLabel} onClick={onSubmit}>
                      {submitLabel}
                    </Button>
                  )}
                </>
              )}
            </div>
          ) : null}
        </DialogContent>
      </Dialog>
      <ConfirmModal
        title={t('kit.unsaved_title')}
        dialogId={`${dialogId}-discard`}
        open={open && confirmingDiscard}
        onClose={() => setConfirmingDiscard(false)}
        onConfirm={() => {
          setConfirmingDiscard(false);
          onClose();
        }}
        confirmLabel={t('kit.discard')}
        cancelLabel={t('kit.keep_editing')}
        variant="danger"
      >
        <p>{t('kit.unsaved_body')}</p>
      </ConfirmModal>
    </>
  );
}
