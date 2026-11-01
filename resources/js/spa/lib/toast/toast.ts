/**
 * Toasts — the two kinds the panels show today:
 *
 * 1. toast({ title, body, status })  — Filament flash notifications (Notification::make()->…->send(), ≈252 call
 *    sites): `div.fi-no.fi-align-right.fi-vertical-align-start > div.fi-no-notification.fi-status-{status}`,
 *    restyled by shared/filament-toast.css. Default duration 6 s (Filament's default).
 * 2. clientToast(title, body, variant) — the inbox / export toast of resources/js/filament/filament-realtime.js
 *    (`#tl-inbox-toast-host > .tl-inbox-toast.tl-inbox-toast--{success|pending}`), 8 s, same-text dedupe 2 s.
 *
 * Rendered by <Toaster /> (components/toast/Toaster.tsx), mounted once per shell.
 */
export type ToastStatus = 'success' | 'danger' | 'warning' | 'info';

export type FilamentToast = {
  kind: 'filament';
  id: string;
  title: string;
  body?: string | null;
  status: ToastStatus;
  duration: number;
};

export type ClientToast = {
  kind: 'client';
  id: string;
  title: string;
  body?: string | null;
  variant: 'success' | 'pending';
};

export type AnyToast = FilamentToast | ClientToast;

type Listener = (toasts: AnyToast[]) => void;

let toasts: AnyToast[] = [];
const listeners = new Set<Listener>();
let counter = 0;
let lastClientKey = '';
let lastClientAt = 0;

function emit(): void {
  listeners.forEach((listener) => listener(toasts));
}

function nextId(): string {
  counter += 1;
  return `tl-toast-${Date.now().toString(36)}-${counter}`;
}

export function subscribeToasts(listener: Listener): () => void {
  listeners.add(listener);
  listener(toasts);
  return () => {
    listeners.delete(listener);
  };
}

export function dismissToast(id: string): void {
  toasts = toasts.filter((toast) => toast.id !== id);
  emit();
}

export function toast({
  title,
  body,
  description,
  status,
  tone,
  duration = 6000,
}: {
  title: string;
  body?: string | null;
  description?: string | null;
  status?: ToastStatus;
  tone?: ToastStatus | 'neutral';
  duration?: number;
}): string {
  const id = nextId();
  const resolved = tone === 'neutral' ? 'info' : (tone ?? status ?? 'success');
  toasts = [...toasts, { kind: 'filament', id, title, body: description ?? body, status: resolved, duration }];
  emit();
  return id;
}

export function clientToast(title: string, body?: string | null, variant: 'success' | 'pending' = 'success'): void {
  const key = `${title}|${body ?? ''}|${variant}`;
  const now = Date.now();
  if (key === lastClientKey && now - lastClientAt < 2000) {
    return;
  }
  lastClientKey = key;
  lastClientAt = now;

  toasts = [...toasts, { kind: 'client', id: nextId(), title: title || 'New notification', body, variant }];
  emit();
}
