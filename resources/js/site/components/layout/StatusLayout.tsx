import type { ReactNode } from 'react';
import type { IconComponent } from '@/components/common/icons';

export type StatusTone = 'info' | 'warning' | 'danger';

const TONE: Record<StatusTone, string> = {
  info: 'bg-primary/12 text-primary',
  warning: 'bg-warning/10 text-warning',
  danger: 'bg-destructive/10 text-destructive',
};

/**
 * A full-height page with one centred card and no site nav: the HTTP error and maintenance pages
 * (was resources/views/errors/layout.blade.php). `title` is the page's <h1>. Renders on the server
 * and needs no JavaScript, so the prerendered 500/502/503 pages use it too.
 */
export function StatusLayout({
  icon: IconComponent,
  tone = 'info',
  code,
  title,
  message,
  actions,
}: {
  icon: IconComponent;
  tone?: StatusTone;
  code?: ReactNode;
  title: ReactNode;
  message?: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <div className="flex min-h-dvh items-center justify-center bg-site-surface px-5 py-10 font-sans text-foreground">
      <main
        id="main-content"
        className="flex w-full max-w-md flex-col items-center gap-6 rounded-2xl border border-border bg-card px-7 py-8 text-center shadow-elevated"
      >
        <span aria-hidden="true" className={`flex size-16 items-center justify-center rounded-full ${TONE[tone]} [&_svg]:size-8`}>
          <IconComponent />
        </span>
        <div className="flex flex-col gap-2">
          {code !== undefined ? <p className="text-5xl font-bold tracking-tight text-foreground">{code}</p> : null}
          <h1 className="text-2xl font-semibold text-foreground">{title}</h1>
          {message !== undefined ? <p className="text-sm leading-relaxed text-muted-foreground">{message}</p> : null}
        </div>
        {actions !== undefined ? <div className="flex w-full flex-wrap items-center justify-center gap-3">{actions}</div> : null}
      </main>
    </div>
  );
}
