import type { ReactNode } from 'react';

/** Avatar, name, badges, and actions at the top of a detail page. */
export function DetailHeader({
  avatar,
  title,
  meta,
  badges,
  actions,
  inline = false,
}: {
  avatar?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  badges?: ReactNode;
  actions?: ReactNode;
  /** Name, meta and badges on one wrapping row beside the avatar, instead of stacked under the name. */
  inline?: boolean;
}) {
  return (
    <header className={`flex flex-wrap gap-4 ${inline ? 'items-center' : 'items-start'}`}>
      {avatar !== undefined && avatar !== null ? <div className="shrink-0">{avatar}</div> : null}
      <div className={inline ? 'flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-2' : 'grid min-w-0 flex-1 gap-2'}>
        <h1 className="text-page-title font-semibold">{title}</h1>
        {meta !== undefined && meta !== null && meta !== '' ? <div className="text-sm text-muted-foreground">{meta}</div> : null}
        {badges !== undefined && badges !== null ? <div className="flex flex-wrap items-center gap-2">{badges}</div> : null}
      </div>
      {actions !== undefined && actions !== null ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
    </header>
  );
}
