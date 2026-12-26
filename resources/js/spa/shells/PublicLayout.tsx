import type { ReactNode } from 'react';

/** Public host shell for appointment links, exercise share, and error pages. */
export function PublicShell({ children }: { children: ReactNode }): ReactNode {
  return (
    <div className="flex min-h-screen w-full flex-col items-center tl-support-background px-4 py-8 text-foreground">
      <div className="flex w-full max-w-xl flex-col gap-4">{children}</div>
    </div>
  );
}
