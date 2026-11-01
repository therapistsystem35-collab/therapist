import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { dismissToast, subscribeToasts, type AnyToast, type ClientToast, type FilamentToast } from '../../lib/toast/toast';

/**
 * Toaster — renders lib/toast/toast.ts with the same markup as today:
 *   Filament flash toasts (Filament\Notifications\Notification::toEmbeddedHtml(), inside Filament's
 *   `div.fi-no.fi-align-right.fi-vertical-align-start[role=status]` container), and
 *   the realtime inbox toasts of resources/js/filament/filament-realtime.js (#tl-inbox-toast-host).
 * Both are appended to <body>, like the Livewire notifications component and the realtime script.
 */
export function Toaster() {
  const [items, setItems] = useState<AnyToast[]>([]);

  useEffect(() => subscribeToasts(setItems), []);

  const filament = items.filter((item): item is FilamentToast => item.kind === 'filament');
  const client = items.filter((item): item is ClientToast => item.kind === 'client');

  return createPortal(
    <>
      <div>
        <div className="fi-no fi-align-right fi-vertical-align-start" role="status">
          {filament.map((item) => (
            <FilamentNotification key={item.id} toast={item} />
          ))}
        </div>
      </div>
      {client.length > 0 && (
        <div id="tl-inbox-toast-host" className="tl-inbox-toast-host" aria-live="polite">
          {client.map((item) => (
            <InboxToast key={item.id} toast={item} />
          ))}
        </div>
      )}
    </>,
    document.body,
  );
}

/** enter-start → enter-end on the next frames, leave-start → leave-end, then removal (Alpine x-transition). */
function useTransitionPhase(duration: number, leaveMs: number, onDone: () => void) {
  const [phase, setPhase] = useState<'enter-start' | 'enter-end' | 'leave'>('enter-start');

  useEffect(() => {
    const frame = requestAnimationFrame(() => requestAnimationFrame(() => setPhase('enter-end')));
    return () => cancelAnimationFrame(frame);
  }, []);

  useEffect(() => {
    if (phase === 'leave') {
      const timer = window.setTimeout(onDone, leaveMs);
      return () => window.clearTimeout(timer);
    }
    if (phase === 'enter-end' && duration > 0) {
      const timer = window.setTimeout(() => setPhase('leave'), duration);
      return () => window.clearTimeout(timer);
    }
    return undefined;
  }, [phase, duration, leaveMs, onDone]);

  return { phase, close: () => setPhase('leave') };
}

const STATUS_ICON_PATH: Record<FilamentToast['status'], string> = {
  success: 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
  danger: 'm9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
  warning: 'M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z',
  info: 'm11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z',
};

function FilamentNotification({ toast }: { toast: FilamentToast }) {
  const { phase, close } = useTransitionPhase(toast.duration, 300, () => dismissToast(toast.id));
  const transition =
    phase === 'enter-start' ? 'fi-transition-enter-start' : phase === 'leave' ? 'fi-transition-leave-start fi-transition-leave-end' : 'fi-transition-enter-end';

  return (
    <div className={`fi-no-notification fi-status-${toast.status} ${transition}`}>
      <svg
        className={`fi-icon fi-size-md fi-no-notification-icon fi-color fi-color-${toast.status}`}
        xmlns="http://www.w3.org/2000/svg"
        fill="none"
        viewBox="0 0 24 24"
        strokeWidth="1.5"
        stroke="currentColor"
        aria-hidden="true"
        data-slot="icon"
      >
        <path strokeLinecap="round" strokeLinejoin="round" d={STATUS_ICON_PATH[toast.status]} />
      </svg>
      <div className="fi-no-notification-main">
        <div className="fi-no-notification-text">
          <h3 className="fi-no-notification-title">{toast.title}</h3>
          {toast.body ? <div className="fi-no-notification-body">{toast.body}</div> : null}
        </div>
      </div>
      <button type="button" onClick={close} className="fi-icon-btn fi-no-notification-close-btn">
        <svg className="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
          <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
        </svg>
      </button>
    </div>
  );
}

function InboxToast({ toast }: { toast: ClientToast }) {
  const { phase, close } = useTransitionPhase(8000, 220, () => dismissToast(toast.id));

  return (
    <div
      className={`tl-inbox-toast tl-inbox-toast--${toast.variant}${phase === 'enter-end' ? ' is-shown' : ''}${phase === 'leave' ? ' is-leaving' : ''}`}
      role="status"
    >
      <div className="tl-inbox-toast__icon" aria-hidden="true">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor">
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            d={
              toast.variant === 'pending'
                ? 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'
                : 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'
            }
          />
        </svg>
      </div>
      <div className="tl-inbox-toast__main">
        <p className="tl-inbox-toast__title">{toast.title || 'New notification'}</p>
        {toast.body ? <p className="tl-inbox-toast__body">{toast.body}</p> : null}
      </div>
      <button type="button" className="tl-inbox-toast__close" aria-label="Dismiss" onClick={close}>
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor">
          <path strokeLinecap="round" strokeLinejoin="round" d="M6 18 18 6M6 6l12 12" />
        </svg>
      </button>
    </div>
  );
}
