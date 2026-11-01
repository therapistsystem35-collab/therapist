import type { ReactNode } from 'react';
import { Input } from '../../components/form/Input';

/** POST {panel}/logout with the CSRF token from the document meta tag. */
export function csrfToken(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

export function LogoutForm({ action, children }: { action: string; children: ReactNode }) {
  return (
    <form method="POST" action={action} className="contents">
      <Input type="hidden" name="_token" value={csrfToken()} autoComplete="off" />
      {children}
    </form>
  );
}
