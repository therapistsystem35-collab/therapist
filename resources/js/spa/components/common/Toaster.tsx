import { useEffect } from 'react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { Toaster as Sonner } from '@/components/ui/sonner';

/** Space between a toast and the viewport edge: 24px on desktop, 16px on a phone (both inside the 16-24px band). */
const OFFSET = 24;
const MOBILE_OFFSET = 16;

/**
 * Sonner pauses a toast's timer while the pointer is over the stack (it "expands" on mouseenter), but focus
 * alone does not pause it and there is no prop for that. So a keyboard user who tabs into a toast (its close
 * button) gets the same pause: focus entering the stack replays sonner's own mouseenter, and focus leaving
 * replays mouseleave unless the pointer is still over it.
 */
function usePauseWhileFocused(): void {
  useEffect(() => {
    const stackOf = (node: EventTarget | null): Element | null => (node instanceof Element ? node.closest('[data-sonner-toaster]') : null);
    const stays = (stack: Element, next: EventTarget | null) => next instanceof Node && stack.contains(next);
    // Where the real pointer is (trusted events only, so the replays below never count as the pointer).
    let pointerOverStack = false;
    const onMouseOver = (event: MouseEvent) => {
      if (event.isTrusted) {
        pointerOverStack = stackOf(event.target) !== null;
      }
    };

    const onFocusIn = (event: FocusEvent) => {
      const stack = stackOf(event.target);
      if (stack !== null && !stays(stack, event.relatedTarget)) {
        stack.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
      }
    };
    const onFocusOut = (event: FocusEvent) => {
      const stack = stackOf(event.target);
      if (stack !== null && !stays(stack, event.relatedTarget) && !pointerOverStack) {
        stack.dispatchEvent(new MouseEvent('mouseout', { bubbles: true, relatedTarget: document.body }));
      }
    };

    document.addEventListener('mouseover', onMouseOver);
    document.addEventListener('focusin', onFocusIn);
    document.addEventListener('focusout', onFocusOut);
    return () => {
      document.removeEventListener('mouseover', onMouseOver);
      document.removeEventListener('focusin', onFocusIn);
      document.removeEventListener('focusout', onFocusOut);
    };
  }, []);
}

/**
 * Toast host (sonner), mounted once per shell. `toast()` / `clientToast()` in lib/toast publish into it.
 * Top right from md up, top center on a phone (the useIsMobile breakpoint), always inset from the viewport
 * edge so a toast never touches or gets clipped by it. A toast stays up while hovered or focused and has a
 * close button; how long it stays otherwise is set per tone in lib/toast.
 * Rich colors: each tone is a soft tint with a light edge and the tone's text (tokens set in ui/sonner), not a
 * white card with a strong colored border. `pointer-events-auto` keeps toasts clickable while a Radix modal sets
 * `pointer-events: none` on <body>.
 */
export function Toaster() {
  const isMobile = useIsMobile();
  const { t } = useT();
  usePauseWhileFocused();

  return (
    <Sonner
      containerAriaLabel={t('kit.toaster.notifications_region')}
      position={isMobile ? 'top-center' : 'top-right'}
      offset={OFFSET}
      mobileOffset={MOBILE_OFFSET}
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
