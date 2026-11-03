import type { ReactNode } from 'react';
import { Outlet } from 'react-router-dom';

/** Public host shell for appointment links, exercise share, and error pages. */
export function PublicLayout() {
  return <Outlet />;
}

export function PublicShell({ children }: { children: ReactNode }): ReactNode {
  return (
    <div className="flex min-h-screen w-full flex-col items-center bg-background px-4 py-8 text-foreground">
      <div className="flex w-full max-w-xl flex-col gap-4">{children}</div>
    </div>
  );
}
