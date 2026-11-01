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
    <div className="tl-toast-host" role="status" aria-live="polite">
      {filament.map((item) => (
        <ToastCard key={item.id} id={item.id} tone={item.status} title={item.title} description={item.body} duration={item.duration} />
      ))}
      {client.map((item) => (
        <ToastCard key={item.id} id={item.id} tone={item.variant === 'pending' ? 'warning' : 'success'} title={item.title} description={item.body} duration={8000} />
      ))}
    </div>,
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

function ToastCard({ id, tone, title, description, duration }: { id: string; tone: string; title: string; description?: string | null; duration: number }) {
  const { phase, close } = useTransitionPhase(duration, 220, () => dismissToast(id));
  if (phase === 'enter-start') {
    return null;
  }

  return (
    <div className={`tl-toast tl-toast--${tone}`} role="status" hidden={phase === 'leave'}>
      <div className="tl-toast__copy">
        <p className="tl-toast__title">{title}</p>
        {description ? <p className="tl-toast__description">{description}</p> : null}
      </div>
      <button type="button" className="tl-toast__close" aria-label="Dismiss" onClick={close}>
        ×
      </button>
    </div>
  );
}
