import type { ReactNode } from 'react';

/** POST {panel}/logout with @csrf, like every Blade sign-out form (Filament's logout route). */
export function csrfToken(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

export function LogoutForm({ action, className, children }: { action: string; className?: string; children: ReactNode }) {
  return (
    <form method="POST" action={action} className={className}>
      <input type="hidden" name="_token" value={csrfToken()} autoComplete="off" />
      {children}
    </form>
  );
}
