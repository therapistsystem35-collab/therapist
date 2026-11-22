import type { ReactNode } from 'react';

/** Avatar, name, badges, and actions at the top of a detail page. */
export function DetailHeader({
  avatar,
  title,
  meta,
  badges,
  actions,
  inline = false,
  layout = 'default',
}: {
  avatar?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  badges?: ReactNode;
  actions?: ReactNode;
  /** Name, meta and badges on one wrapping row beside the avatar, instead of stacked under the name. */
  inline?: boolean;
  /**
   * `identity` (admin): the badges sit on the title row, `meta` is a wrapping facts line under it, and the actions take a
   * third column from 1024px and a full-width row of their own below it. Ignores `inline`. Default `default` (unchanged).
   */
  layout?: 'default' | 'identity';
}) {
  if (layout === 'identity') {
    const hasAvatar = avatar !== undefined && avatar !== null;
    const hasMeta = meta !== undefined && meta !== null && meta !== '';
    const hasActions = actions !== undefined && actions !== null;
    const columns = hasAvatar ? 'grid-cols-[auto_1fr] lg:grid-cols-[auto_1fr_auto]' : 'grid-cols-1 lg:grid-cols-[1fr_auto]';
    const span = hasAvatar ? 'col-span-2' : 'col-span-1';

    return (
      <header className={`grid items-start lg:items-center gap-x-4 gap-y-3 ${columns}`}>
        {hasAvatar ? <div className="shrink-0">{avatar}</div> : null}
        <div className="grid min-w-0 gap-1">
          <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
            <h1 className="text-page-title font-semibold">{title}</h1>
            {badges !== undefined && badges !== null ? <div className="flex flex-wrap items-center gap-2">{badges}</div> : null}
          </div>
          {hasMeta ? <div className="text-sm text-muted-foreground">{meta}</div> : null}
        </div>
        {hasActions ? <div className={`flex flex-wrap items-center gap-2 ${span} lg:col-span-1`}>{actions}</div> : null}
      </header>
    );
  }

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
