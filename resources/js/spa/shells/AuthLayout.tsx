import type { ReactNode } from 'react';
import { matchPath, Outlet, useLocation } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Card } from '@/components/common/Card';
import { t } from '@/lib/i18n/t';

/**
 * Auth host shell. Outer page chrome for /login and the Fortify auth screens.
 * Visual look lives here so pages/auth only compose kit controls.
 */
export function AuthLayout() {
  const { pathname } = useLocation();
  const gradient = ['/login', '/forgot-password', '/activate/:token'].some((path) => matchPath(path, pathname));

  return (
    <div className={`flex min-h-screen w-full flex-col items-center justify-center px-4 py-8 ${gradient ? 'isolate' : 'tl-support-background'}`}>
      {gradient && <AuthBackground />}
      <Outlet />
    </div>
  );
}

function AuthBackground() {
  return (
    <div aria-hidden="true" className="tl-auth-gradient pointer-events-none fixed inset-0 -z-10 overflow-hidden bg-(image:--login-gradient)">
      <div className="absolute inset-0 bg-(image:--login-glow)" />
      <div className="absolute inset-[-12%] bg-(image:--login-motif-back) bg-repeat bg-size-[960px_720px] bg-position-[8%_12%] will-change-transform animate-[login-bg-drift-back_110s_ease-in-out_infinite_alternate] motion-reduce:animate-none motion-reduce:will-change-auto motion-reduce:[transform:translate(-12px,8px)]" />
      <div className="absolute inset-y-[-8%] inset-x-[-10%] bg-(image:--login-motif-mid) bg-repeat bg-size-[720px_540px] bg-position-[0_0] will-change-transform animate-[login-bg-drift-mid_90s_ease-in-out_infinite_alternate] motion-reduce:animate-none motion-reduce:will-change-auto motion-reduce:[transform:none]" />
      <div className="absolute inset-y-[-6%] inset-x-[-8%] bg-(image:--login-motif-front) bg-repeat bg-size-[520px_400px] bg-position-[40%_30%] will-change-transform animate-[login-bg-drift-front_70s_ease-in-out_infinite_alternate] motion-reduce:animate-none motion-reduce:will-change-auto motion-reduce:[transform:translate(14px,-8px)]" />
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

export interface AuthFrameProps {
  title: string;
  context?: string;
  status?: string | null;
  error?: string | null;
  footer?: ReactNode;
  children?: ReactNode;
}

/**
 * Shared auth card: logo, title, optional context, status/error alerts, body.
 */
export function AuthFrame({ title, context, status, error, footer, children }: AuthFrameProps): ReactNode {
  return (
    <main className="auth-account flex w-full max-w-md flex-col gap-4">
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
        <div className="w-full text-center text-sm text-muted-foreground">{footer}</div>
      ) : null}
    </main>
  );
}
