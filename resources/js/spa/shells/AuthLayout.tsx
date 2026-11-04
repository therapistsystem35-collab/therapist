import type { ReactNode } from 'react';
import { Outlet } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Card } from '@/components/common/Card';
import { t } from '@/lib/i18n/t';

/**
 * Auth host shell. Outer page chrome for /login and the Fortify auth screens.
 * Visual look lives here so pages/auth only compose kit controls.
 */
export function AuthLayout() {
  return (
    <div className="flex min-h-screen w-full flex-col items-center justify-center bg-primary/8 px-4 py-8">
      <Outlet />
    </div>
  );
}

function AuthLogo(): ReactNode {
  return (
    <span className="flex h-11 w-48 items-center justify-center overflow-hidden">
      <img
        src="/Images/Logo-dashboards.webp"
        alt={t('account.shell_auth_layout.theralink_logo')}
        className="block h-10 w-auto max-w-none origin-center scale-[2.2]"
        width={703}
        height={497}
      />
    </span>
  );
}

/**
 * Shared auth card: logo, title, optional context, status/error alerts, body.
 */
export function AuthFrame({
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
    <div className="flex w-full max-w-md flex-col gap-4">
      {beforeCard}
      <Card
        title={
          <span className="flex flex-col items-center gap-3 text-center">
            <AuthLogo />
            <span>{title}</span>
          </span>
        }
        subtitle={context}
      >
        <div className="flex flex-col gap-3">
          {status ? <Alert tone="success">{status}</Alert> : null}
          {error ? <Alert tone="danger">{error}</Alert> : null}
          {children}
        </div>
      </Card>
      {footer !== undefined && footer !== null && footer !== false ? (
        <div className="w-full text-center text-control text-muted-foreground">{footer}</div>
      ) : null}
    </div>
  );
}
