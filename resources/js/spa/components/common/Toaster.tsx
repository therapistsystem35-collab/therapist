import { cn } from '@/lib/cn';
import { Toaster as Sonner } from '@/components/ui/sonner';

/**
 * Toast host (sonner), mounted once per shell. `toast()` / `clientToast()` in lib/toast publish into it.
 * Sonner's own CSS is unlayered, so the tone border needs `!` to beat it. `pointer-events-auto` keeps toasts
 * clickable while a Radix modal sets `pointer-events: none` on <body>.
 */
export function Toaster() {
  return (
    <Sonner
      position="top-right"
      closeButton
      className="pointer-events-auto"
      toastOptions={{
        classNames: {
          toast: 'shadow-overlay!',
          title: cn('text-control font-semibold'),
          description: cn('text-label text-muted-foreground!'),
          success: 'border-success!',
          error: 'border-destructive!',
          warning: 'border-warning!',
          info: 'border-primary!',
        },
      }}
    />
  );
}
