import type { ReactNode } from 'react';
import { Tooltip } from '@/components/common/Tooltip';

/** Exercise or therapist card. Props: image, title, meta, badges, actions, onClick, size (`sm` = compact, for dense grids). */
export function MediaCard({
  image,
  title,
  meta,
  badges,
  actions,
  onClick,
  size = 'md',
}: {
  image?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  badges?: ReactNode;
  actions?: ReactNode;
  onClick?: () => void;
  size?: 'md' | 'sm';
}) {
  const compact = size === 'sm';
  const hasActions = actions !== undefined && actions !== null;
  const titleClass = compact ? 'min-w-0 truncate text-sm font-semibold' : 'min-w-0 truncate text-base font-semibold';
  const frame = (
    <div className={`overflow-hidden bg-primary/5 ${compact ? 'aspect-[3/2]' : 'aspect-[4/3]'}`}>
      {typeof image === 'string' && image !== '' ? <img src={image} alt="" className="h-full w-full object-cover" /> : image}
    </div>
  );

  const heading = typeof title === 'string' && title !== '' ? (
    <Tooltip label={title}>
      <h3 className={titleClass}>{title}</h3>
    </Tooltip>
  ) : (
    <h3 className={titleClass}>{title}</h3>
  );

  const copy = (
    <div className={compact ? 'grid min-w-0 gap-0.5 p-2.5' : 'grid min-w-0 gap-1 p-4'}>
      {badges !== undefined && badges !== null ? <div className={compact ? 'flex flex-wrap items-center gap-1' : 'flex flex-wrap items-center gap-2'}>{badges}</div> : null}
      {heading}
      {meta !== undefined && meta !== null && meta !== '' ? <p className={compact ? 'min-w-0 text-label text-muted-foreground' : 'min-w-0 text-sm text-muted-foreground'}>{meta}</p> : null}
    </div>
  );

  const footer = hasActions ? (
    <div className={compact ? 'flex flex-wrap items-center gap-1.5 border-t border-border px-2.5 py-1.5' : 'flex flex-wrap items-center gap-2 border-t border-border px-4 py-3'}>
      {actions}
    </div>
  ) : null;

  // Whole-card click and footer actions can't share one <button>; prefer the article + footer.
  if (onClick !== undefined && !hasActions) {
    return (
      <button
        type="button"
        onClick={onClick}
        className="w-full overflow-hidden rounded-lg border border-border bg-card text-start shadow-card focus-visible:shadow-focus"
      >
        {frame}
        {copy}
      </button>
    );
  }

  return (
    <article className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
      {frame}
      {copy}
      {footer}
    </article>
  );
}
