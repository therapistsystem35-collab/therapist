import type { ReactNode, RefObject } from 'react';
import { cn } from '@/lib/cn';
import {
  authTurnstileClass,
  authTurnstileDummyFrameClass,
  authTurnstileDummyWidgetClass,
  authTurnstileFrameClass,
  authTurnstileStatusClass,
  authTurnstileWidgetClass,
} from './authClasses';

/**
 * Production's Turnstile block: the widget (rendered by Cloudflare into the .cf-turnstile element) and its live
 * status line. `dummy` is a Cloudflare test key, whose "For testing only" strip is clipped. The tl-login__turnstile
 * class is the screenshot harness's mask hook.
 */
export function AuthTurnstile({
  dummy,
  text,
  widgetRef,
  elementId,
  siteKey,
  statusId,
}: {
  dummy: boolean;
  text: string;
  widgetRef?: RefObject<HTMLDivElement | null>;
  elementId?: string;
  siteKey?: string;
  statusId?: string;
}): ReactNode {
  return (
    <div className={cn('tl-login__turnstile', authTurnstileClass)}>
      <div className={cn(authTurnstileFrameClass, dummy && authTurnstileDummyFrameClass)}>
        <div ref={widgetRef} id={elementId} className={cn('cf-turnstile', authTurnstileWidgetClass, dummy && authTurnstileDummyWidgetClass)} data-sitekey={siteKey} />
      </div>
      <span id={statusId} className={authTurnstileStatusClass} aria-live="polite" role="status">
        {text}
      </span>
    </div>
  );
}
