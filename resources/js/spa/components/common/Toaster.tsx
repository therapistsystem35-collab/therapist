import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { dismissToast, subscribeToasts, type AnyToast, type ClientToast, type FilamentToast } from '@/lib/toast/toast';

const TONE: Record<string, string> = {
  success: 'border-success',
  warning: 'border-warning',
  danger: 'border-danger',
  info: 'border-primary',
  neutral: 'border-primary',
};

/** Toast stack. `toast()` publishes into this host. */
export function Toaster() {
  const [items, setItems] = useState<AnyToast[]>([]);

  useEffect(() => subscribeToasts(setItems), []);

  const filament = items.filter((item): item is FilamentToast => item.kind === 'filament');
  const client = items.filter((item): item is ClientToast => item.kind === 'client');

  return createPortal(
    <div className="pointer-events-none fixed right-4 top-4 z-[80] flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2" role="status" aria-live="polite">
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
    <div className={`pointer-events-auto flex items-start gap-3 rounded-control border bg-surface p-3 text-foreground shadow-overlay ${TONE[tone] ?? 'border-primary'}`} role="status" hidden={phase === 'leave'}>
      <div className="min-w-0 flex-1">
        <p className="text-control font-semibold">{title}</p>
        {description ? <p className="mt-0.5 text-label text-muted-foreground">{description}</p> : null}
      </div>
      <button type="button" className="text-muted-foreground" aria-label="Dismiss" onClick={close}>
        ×
      </button>
    </div>
  );
}
