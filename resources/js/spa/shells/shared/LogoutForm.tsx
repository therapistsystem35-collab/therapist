import type { FormEvent, ReactNode, Ref } from 'react';
import { Input } from '@/components/common/Input';
import { clearSessionUiPrefs } from '@/lib/uiPrefs/sessionStore';

/** POST {panel}/logout with the CSRF token from the document meta tag. */
export function csrfToken(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/** Without children it is an empty form for `ref.current.requestSubmit()` (a menu item cannot be a submit button). */
export function LogoutForm({ action, ref, children }: { action: string; ref?: Ref<HTMLFormElement>; children?: ReactNode }) {
  return (
    <form
      ref={ref}
      method="POST"
      action={action}
      className="contents"
      onSubmit={(_event: FormEvent<HTMLFormElement>) => {
        clearSessionUiPrefs();
      }}
    >
      <Input type="hidden" name="_token" value={csrfToken()} autoComplete="off" />
      {children}
    </form>
  );
}
