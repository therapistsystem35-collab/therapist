import { useCallback, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/common/Button';
import { SoftButton } from '@/components/common/SoftButton';
import { CircleHelpIcon, Icon, XIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { ModalCloseButton } from '@/components/common/modal/ModalCloseButton';
import { cn } from '@/lib/cn';
import { useRestoreFocus } from '@/components/common/modal/useRestoreFocus';
import { useClickOutside } from '@/lib/overlay';
import { useT } from '@/lib/i18n/I18nProvider';
import { useAdminKit } from '@/lib/kit/adminKit';
import { ADMIN_MODAL_FOOTER } from '@/components/ui/adminLooks';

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

/**
 * `frame="physio"`: the Filament physio modal (public/css/filament/form-modal.css): a 20px radius, a subtle header and
 * footer between hairlines, and an unpadded body whose content lays itself out with ModalSection (common/SectionLabel).
 */
const PHYSIO = {
  content:
    '@container/modal max-h-[calc(100dvh-4rem)] rounded-modal border border-modal-border bg-background shadow-modal',
  headerClass: 'flex items-center justify-between gap-3 border-b border-modal-divider bg-modal-header px-6 pt-5 pb-4',
  titleClass: 'text-[1.05rem] font-bold text-modal-title [overflow-wrap:anywhere]',
  subtitleClass: 'mt-[0.2rem] text-[0.82rem] text-modal-subtitle [overflow-wrap:anywhere]',
  bodyClass: 'min-h-0 flex-1 overflow-y-auto overflow-x-hidden overscroll-contain modal-scrollbar text-foreground',
  footer: 'flex shrink-0 items-center justify-end gap-3 border-t border-modal-divider bg-modal-header px-6 py-5',
} as const;

/** `mobileFullScreen` (Physio/Patient/mobile-flow.css): below lg the physio modal fills the screen. */
const MOBILE_FULL = {
  content:
    'max-lg:inset-0 max-lg:top-0 max-lg:left-0 max-lg:h-dvh max-lg:max-h-dvh max-lg:w-full max-lg:max-w-full max-lg:sm:max-w-full max-lg:translate-x-0 max-lg:translate-y-0 max-lg:rounded-none max-lg:border-0',
  headerClass: 'max-lg:pt-[max(16px,env(safe-area-inset-top))]',
  /** Below 768px the footer stacks full width, Cancel above the primary (Filament physio-panel.css, order 1 and 2). */
  footer:
    'max-lg:sticky max-lg:bottom-0 max-lg:z-[2] max-lg:mt-3 max-lg:bg-background max-lg:pb-[max(16px,env(safe-area-inset-bottom))] max-md:flex-col max-md:items-stretch max-md:gap-2 max-md:[&>*]:min-h-12 max-md:[&>*]:w-full',
} as const;

export interface FormModalProps {
  title: ReactNode;
  subtitle?: ReactNode;
  titleHelp?: ReactNode;
  dialogId?: string;
  open: boolean;
  onClose: () => void;
  locked?: boolean;
  busy?: boolean;
  submitDisabled?: boolean;
  submitLabel?: ReactNode;
  cancelLabel?: ReactNode;
  busyLabel?: ReactNode;
  onSubmit?: () => void;
  formId?: string;
  beforeClose?: (close: () => void) => void;
  /** `files`: the Filament global docs modal, 1040px wide and min(720px, 100dvh - 2rem) tall. */
  size?: 'md' | 'lg' | 'wide' | 'xl' | 'narrow' | 'files' | 'detail' | 'form' | 'location';
  /** Hand focus back to the element that opened the modal when it closes. Default: on in the admin panel, off elsewhere. */
  restoreFocus?: boolean;
  /** `physio`: the Filament physio modal frame (see PHYSIO). Default `default` (unchanged). */
  frame?: 'default' | 'physio';
  /** With `frame="physio"`: full screen below lg (the patient flow modals). Default false. */
  mobileFullScreen?: boolean;
  /** Header background. Default `default` (unchanged); `subtle` is the Filament modal header. */
  headerTone?: 'default' | 'subtle';
  /** The body drops its padding, gap and scroll so the content lays itself out (FilesBrowser). Default false. */
  bodyFlush?: boolean;
  dirtyKey?: string;
  dirty?: boolean;
  /**
   * Default true. False drops the "Discard unsaved changes?" prompt: Esc, an overlay click and × close straight
   * through `onClose`, for modals that keep their own draft (the patient booking modal).
   */
  confirmDiscard?: boolean;
  headerTrailing?: ReactNode;
  /**
   * Custom footer actions (Search / Create, multi-step flows). Renders in the separated footer strip.
   * When set, `submitLabel` / Cancel / `onSubmit` / `formId` are ignored for the footer.
   */
  footer?: ReactNode;
  /** With a custom `footer`, also renders the kit Cancel before it (through `requestClose`). Default false. */
  footerCancel?: boolean;
  /** Opt-in extra classes, merged last. Default: none (output unchanged). */
  contentClassName?: string;
  bodyClassName?: string;
  footerClassName?: string;
  overlayClassName?: string;
  children?: ReactNode;
}

const SIZE = {
  narrow: 'sm:max-w-md',
  md: 'sm:max-w-lg',
  lg: 'sm:max-w-3xl',
  wide: 'sm:max-w-4xl',
  xl: 'sm:max-w-6xl',
  files: 'h-[min(720px,calc(100dvh-2rem))] max-h-[calc(100dvh-2rem)] sm:max-w-[1040px]',
  /** The physio appointment detail modal (appointments.css .dc-modal, 620px). */
  detail: 'sm:max-w-[620px]',
  /** The physio form modal (form-modal.css, 680px). The case modal (48rem) is `lg`. */
  form: 'sm:max-w-[680px]',
  /** The Settings clinic location modal (settings.css .appt-location-modal, 34rem). */
  location: 'sm:max-w-[34rem]',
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
  submitDisabled = false,
  submitLabel,
  cancelLabel,
  busyLabel,
  onSubmit,
  formId,
  beforeClose,
  size = 'md',
  frame = 'default',
  restoreFocus,
  mobileFullScreen = false,
  headerTone = 'default',
  bodyFlush = false,
  dirtyKey,
  dirty,
  confirmDiscard = true,
  headerTrailing,
  footer,
  footerCancel = false,
  contentClassName,
  bodyClassName,
  footerClassName,
  overlayClassName,
  children,
}: FormModalProps) {
  const { t } = useT();
  const admin = useAdminKit();
  const returnFocus = useRestoreFocus(open, restoreFocus);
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
    if (unsaved && confirmDiscard) {
      setConfirmingDiscard(true);
      return;
    }
    onClose();
  }, [pending, beforeClose, unsaved, confirmDiscard, onClose]);

  const trackEdit = useCallback((event: FormEvent<HTMLDivElement>) => {
    if (isFieldEdit(event.target)) {
      setEdited(true);
    }
  }, []);

  useClickOutside(helpRef, helpOpen, () => setHelpOpen(false));

  const hasHelp = titleHelp !== undefined && titleHelp !== null && titleHelp !== '';
  const hasSubtitle = !hasHelp && subtitle !== undefined && subtitle !== null && subtitle !== '';
  const helpId = `${dialogId}-help`;
  const physio = frame === 'physio';
  const fullScreen = physio && mobileFullScreen;

  return (
    <>
      <Dialog open={open} onOpenChange={(next) => { if (!next) requestClose(); }}>
        <DialogContent
          id={dialogId}
          data-unsaved-key={dirtyKey}
          data-unsaved={unsaved ? 'true' : undefined}
          onChange={trackEdit}
          showCloseButton={false}
          overlayClassName={overlayClassName}
          onCloseAutoFocus={returnFocus}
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
          className={cn(
            'flex flex-col gap-0 overflow-hidden bg-background p-0',
            physio ? PHYSIO.content : 'max-h-[90vh] rounded-lg shadow-overlay',
            SIZE[size],
            fullScreen && MOBILE_FULL.content,
            contentClassName,
          )}
        >
          <div
            className={cn(
              physio ? PHYSIO.headerClass : 'flex items-start justify-between gap-3 border-b px-5 py-4',
              !physio && HEADER_TONE[headerTone],
              fullScreen && MOBILE_FULL.headerClass,
            )}
          >
            <div ref={helpRef} className={physio ? 'min-w-0 flex-1' : undefined}>
              <div className="flex items-center gap-2">
                <DialogTitle className={physio ? PHYSIO.titleClass : 'text-base font-semibold text-foreground'}>{title}</DialogTitle>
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
                hasSubtitle && <DialogDescription className={physio ? PHYSIO.subtitleClass : 'mt-1 text-sm'}>{subtitle}</DialogDescription>
              )}
            </div>
            <div className={physio ? 'flex shrink-0 items-center gap-1' : 'flex items-center gap-2'}>
              {headerTrailing}
              {physio ? (
                <ModalCloseButton label={t('kit.close')} disabled={pending} touch={fullScreen} onClick={requestClose} />
              ) : (
                <Button variant="ghost" size="sm" iconOnly disabled={pending} onClick={requestClose} icon={<XIcon aria-hidden="true" />}>
                  {t('kit.close')}
                </Button>
              )}
            </div>
          </div>

          <div data-modal-body className={bodyClassName ? cn(physio ? PHYSIO.bodyClass : bodyFlush ? MODAL_BODY_FLUSH : MODAL_BODY, bodyClassName) : physio ? PHYSIO.bodyClass : bodyFlush ? MODAL_BODY_FLUSH : MODAL_BODY}>{children}</div>
          {footer !== undefined || submitLabel !== undefined ? (
            <div
              data-slot="modal-footer"
              className={
                physio
                  ? cn(PHYSIO.footer, fullScreen && MOBILE_FULL.footer, footerClassName)
                  : cn('flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-border bg-muted/40 px-5 py-4', admin && ADMIN_MODAL_FOOTER, footerClassName)
              }
            >
              {footer !== undefined ? (
                <>
                  {footerCancel ? (
                    physio ? (
                      <SoftButton tone="neutral" size="modal" disabled={pending} onClick={requestClose}>
                        {cancelLabel}
                      </SoftButton>
                    ) : (
                      <Button variant="secondary" disabled={pending} onClick={requestClose}>
                        {cancelLabel}
                      </Button>
                    )
                  ) : null}
                  {footer}
                </>
              ) : physio ? (
                <>
                  <SoftButton tone="neutral" size="modal" disabled={pending} onClick={requestClose}>
                    {cancelLabel}
                  </SoftButton>
                  <SoftButton
                    writes
                    tone="primary"
                    size="modal"
                    disabled={submitDisabled}
                    busy={pending}
                    busyLabel={busyLabel}
                    {...(formId !== undefined ? { type: 'submit' as const, form: formId } : { onClick: onSubmit })}
                  >
                    {submitLabel}
                  </SoftButton>
                </>
              ) : (
                <>
                  <Button variant="secondary" disabled={pending} onClick={requestClose}>
                    {cancelLabel}
                  </Button>
                  {formId !== undefined ? (
                    <Button writes disabled={submitDisabled} variant="primary" type="submit" form={formId} busy={pending} busyLabel={busyLabel}>
                      {submitLabel}
                    </Button>
                  ) : (
                    <Button writes disabled={submitDisabled} variant="primary" busy={pending} busyLabel={busyLabel} onClick={onSubmit}>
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
