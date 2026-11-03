import type { ReactNode } from 'react';
import { CssGate } from '@/components/common/loading/CssGate';
import { Button } from '@/components/common/Button';
import { useTurnstile as useTurnstileHook } from '../../lib/auth/useTurnstile';
import { AuthFrame } from '../../shells/AuthLayout';

export { useTurnstileHook as useTurnstile };

export function AuthScreen({
  title,
  context,
  status,
  error,
  beforeCard,
  footer,
  children,
}: {
  title: string;
  context?: string;
  status?: string | null;
  error?: string | null;
  beforeCard?: ReactNode;
  footer?: ReactNode;
  children?: ReactNode;
}): ReactNode {
  return (
    <>
      <CssGate state="hidden" />
      <AuthFrame title={title} context={context} status={status} error={error} beforeCard={beforeCard} footer={footer}>
        {children}
      </AuthFrame>
    </>
  );
}

export function AuthButton({ pending, children }: { pending: boolean; children: string }): ReactNode {
  return (
    <Button variant="primary" type="submit" disabled={pending} busy={pending} busyLabel={children}>
      {children}
    </Button>
  );
}

export function firstError(errors: Record<string, string[]> | undefined, field: string): string {
  return errors?.[field]?.[0] ?? '';
}
