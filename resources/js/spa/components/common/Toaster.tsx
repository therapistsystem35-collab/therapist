import { cn } from '@/lib/cn';
import { Toaster as Sonner } from '@/components/ui/sonner';

/**
 * Toast host (sonner), mounted once per shell. `toast()` / `clientToast()` in lib/toast publish into it.
 * Bottom right, away from the page header and its actions, so a toast never covers the button that fired it.
 * Rich colors: each tone is a soft tint with a light edge and the tone's text (tokens set in ui/sonner), not a
 * white card with a strong colored border. `pointer-events-auto` keeps toasts clickable while a Radix modal sets
 * `pointer-events: none` on <body>.
 */
export function Toaster() {
  return (
    <Sonner
      position="bottom-right"
      closeButton
      richColors
      className="pointer-events-auto"
      toastOptions={{
        classNames: {
          toast: 'font-sans! shadow-card!',
          title: cn('text-sm font-semibold!'),
          description: cn('text-label opacity-90'),
        },
      }}
    />
  );
}
