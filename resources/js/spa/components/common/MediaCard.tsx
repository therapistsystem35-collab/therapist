import type { ReactNode } from 'react';
import { Tooltip } from '@/components/common/Tooltip';
import { cn } from '@/lib/cn';

/** Exercise or therapist card. Props: image, title, meta, badges, actions, overlay, overlayEnd, selected, onClick, size (`sm` = compact, for dense grids). */
export function MediaCard({
  image,
  title,
  meta,
  badges,
  actions,
  overlay,
  overlayEnd,
  selected = false,
  onClick,
  size = 'md',
}: {
  image?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  badges?: ReactNode;
  actions?: ReactNode;
  /** Top-start corner over the image (e.g. select checkbox). */
  overlay?: ReactNode;
  /** Top-end corner over the image (e.g. pin control). */
  overlayEnd?: ReactNode;
  selected?: boolean;
  onClick?: () => void;
  size?: 'md' | 'sm';
}) {
  const compact = size === 'sm';
  const hasActions = actions !== undefined && actions !== null;
  const titleClass = compact ? 'min-w-0 truncate text-sm font-semibold' : 'min-w-0 truncate text-base font-semibold';
  const shell = cn(
    'overflow-hidden rounded-lg border border-border bg-card shadow-card',
    selected && 'border-primary ring-2 ring-primary/30',
  );
  const frame = (
    <div className={`relative overflow-hidden bg-primary/5 ${compact ? 'aspect-[3/2]' : 'aspect-[4/3]'}`}>
      {typeof image === 'string' && image !== '' ? <img src={image} alt="" className="h-full w-full object-cover" /> : image}
      {overlay !== undefined && overlay !== null ? (
        <div className="absolute start-2 top-2 z-10">{overlay}</div>
      ) : null}
      {overlayEnd !== undefined && overlayEnd !== null ? (
        <div className="absolute end-2 top-2 z-10 text-primary drop-shadow-sm">{overlayEnd}</div>
      ) : null}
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
    <div className={compact ? 'flex w-full items-center justify-around border-t border-border px-2.5 py-1.5' : 'flex w-full items-center justify-around border-t border-border px-4 py-3'}>
      {actions}
    </div>
  ) : null;

  // Whole-card click and footer actions can't share one <button>; prefer the article + footer.
  if (onClick !== undefined && !hasActions) {
    return (
      <button
        type="button"
        onClick={onClick}
        aria-pressed={selected ? 'true' : 'false'}
        className={cn('w-full text-start focus-visible:shadow-focus', shell)}
      >
        {frame}
        {copy}
      </button>
    );
  }

  return (
    <article className={shell}>
      {frame}
      {copy}
      {footer}
    </article>
  );
}
