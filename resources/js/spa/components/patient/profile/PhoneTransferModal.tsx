import { useEffect, useId, useRef } from 'react';
import { createPortal } from 'react-dom';
import { t } from '@/lib/i18n/t';
import { CloseGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import { withNodes } from './withNodes';

/**
 * "Transfer portal login?" in the production confirm-modal markup (pt-prof-overlay / pt-prof-modal, as the Filament
 * x-confirm-modal): an alert dialog on the body, focus on Cancel, Tab kept inside, focus returned on close. Esc, the
 * overlay, the close button and Cancel are blocked while busy.
 */
export function PhoneTransferModal({
  open,
  busy,
  newPhone,
  oldPhone,
  onClose,
  onConfirm,
}: {
  open: boolean;
  busy: boolean;
  newPhone: string;
  oldPhone: string;
  onClose: () => void;
  onConfirm: () => void;
}) {
  const titleId = useId();
  const dialog = useRef<HTMLDivElement>(null);
  const cancel = useRef<HTMLButtonElement>(null);
  const busyRef = useRef(busy);
  busyRef.current = busy;
  const closeRef = useRef(onClose);
  closeRef.current = onClose;

  useEffect(() => {
    if (!open) {
      return;
    }
    const opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const previousOverflow = document.documentElement.style.overflow;
    document.documentElement.style.overflow = 'hidden';
    cancel.current?.focus();

    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        if (!busyRef.current) {
          closeRef.current();
        }
        return;
      }
      if (event.key !== 'Tab' || !dialog.current) {
        return;
      }
      const focusable = Array.from(dialog.current.querySelectorAll<HTMLElement>('button:not([disabled])'));
      if (focusable.length === 0) {
        return;
      }
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
      document.documentElement.style.overflow = previousOverflow;
      opener?.focus();
    };
  }, [open]);

  if (!open) {
    return null;
  }

  const close = () => {
    if (!busy) {
      onClose();
    }
  };

  return createPortal(
    <div
      className="pt-prof-overlay"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) {
          close();
        }
      }}
    >
      <div ref={dialog} id="phone-transfer-modal" className="pt-prof-modal pt-prof-modal--confirm" role="alertdialog" aria-modal="true" aria-labelledby={titleId}>
        <div className="pt-prof-modal__header">
          <h2 id={titleId} className="pt-prof-modal__title">
            {t('patient.profile_page.transfer_portal_login')}
          </h2>
          <button type="button" className="pt-prof-modal__close" disabled={busy} aria-label={t('patient.profile_page.close')} onClick={close}>
            <CloseGlyph />
          </button>
        </div>
        <div className="pt-prof-confirm-body">
          <p className="pt-prof-confirm-text">
            {withNodes(t('patient.profile_page.are_you_sure_you_want_to_add_this_phone', { new: '\u0001new\u0001', old: '\u0001old\u0001' }), {
              new: (
                <strong className="pt-prof-confirm-name">
                  <bdi>{newPhone}</bdi>
                </strong>
              ),
              old: (
                <strong className="pt-prof-confirm-name">
                  <bdi>{oldPhone}</bdi>
                </strong>
              ),
            })}
          </p>
        </div>
        <div className="pt-prof-footer pt-prof-footer--confirm">
          <button ref={cancel} type="button" className="pt-prof-btn pt-prof-btn--cancel" disabled={busy} onClick={close}>
            {t('patient.profile_page.cancel')}
          </button>
          <button type="button" className="pt-prof-btn pt-prof-btn--danger" disabled={busy} aria-busy={busy} onClick={onConfirm}>
            <span className="pt-prof-busy">
              {busy ? <span className="pt-prof-spinner" aria-hidden="true" /> : null}
              <span className="pt-prof-busy__label">{busy ? t('patient.profile_page.transferring') : t('patient.profile_page.confirm_transfer')}</span>
            </span>
          </button>
        </div>
      </div>
    </div>,
    document.body,
  );
}
