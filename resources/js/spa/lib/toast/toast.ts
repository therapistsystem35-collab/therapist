import { toast as sonner } from 'sonner';

/**
 * Toasts — two kinds, both shown by <Toaster /> (components/common/Toaster.tsx, sonner), mounted once per shell:
 *
 * 1. toast({ title, body, status })  — flash notifications after an action. Default duration 6 s.
 * 2. clientToast(title, body, variant) — the realtime inbox / export toast, 8 s, same-text dedupe 2 s.
 */
export type ToastStatus = 'success' | 'danger' | 'warning' | 'info';

const SHOW = {
  success: sonner.success,
  danger: sonner.error,
  warning: sonner.warning,
  info: sonner.info,
} as const satisfies Record<ToastStatus, typeof sonner.success>;

let counter = 0;
let lastClientKey = '';
let lastClientAt = 0;

function nextId(): string {
  counter += 1;
  return `tl-toast-${Date.now().toString(36)}-${counter}`;
}

export function toast({
  id = nextId(),
  title,
  body,
  description,
  status,
  tone,
  duration = 6000,
}: {
  /** A fixed id replaces the visible toast with that id instead of stacking another one. */
  id?: string;
  title: string;
  body?: string | null;
  description?: string | null;
  status?: ToastStatus;
  tone?: ToastStatus | 'neutral';
  duration?: number;
}): string {
  const resolved: ToastStatus = tone === 'neutral' ? 'info' : (tone ?? status ?? 'success');
  SHOW[resolved](title, { id, description: description ?? body ?? undefined, duration });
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

  SHOW[variant === 'pending' ? 'warning' : 'success'](title || 'New notification', {
    id: nextId(),
    description: body ?? undefined,
    duration: 8000,
  });
}
