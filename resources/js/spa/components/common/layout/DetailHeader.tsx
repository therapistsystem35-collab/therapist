import type { ReactNode } from 'react';

/** Avatar, name, badges, and actions at the top of a detail page. */
export function DetailHeader({
  avatar,
  title,
  meta,
  badges,
  actions,
}: {
  avatar?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  badges?: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <header className="flex flex-wrap items-start gap-4">
      {avatar !== undefined && avatar !== null ? <div className="shrink-0">{avatar}</div> : null}
      <div className="grid min-w-0 flex-1 gap-2">
        <h1 className="text-page-title font-semibold">{title}</h1>
        {meta !== undefined && meta !== null && meta !== '' ? <div className="text-sm text-muted-foreground">{meta}</div> : null}
        {badges !== undefined && badges !== null ? <div className="flex flex-wrap items-center gap-2">{badges}</div> : null}
      </div>
      {actions !== undefined && actions !== null ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
    </header>
  );
}
