import type { ReactNode } from 'react';
import { Tooltip } from '@/components/common/Tooltip';
import { cn } from '@/lib/cn';

/**
 * Exercise or therapist card. Props: image, title, meta, badges, actions, overlay, overlayEnd, selected, onClick, size (`sm` = compact, for dense grids).
 * `clampTitle` wraps the title over two lines instead of one. `fill` makes the card as tall as its grid row, with the footer at the bottom.
 * `muted` dims the image and text on a muted surface (an inactive item); the footer keeps its full strength.
 */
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
  clampTitle = false,
  fill = false,
  muted = false,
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
  clampTitle?: boolean;
  fill?: boolean;
  muted?: boolean;
}) {
  const compact = size === 'sm';
  const hasActions = actions !== undefined && actions !== null;
  const hasOverlay = (overlay !== undefined && overlay !== null) || (overlayEnd !== undefined && overlayEnd !== null);
  const titleSize = compact ? 'text-sm' : 'text-base';
  const titleClass = clampTitle ? `min-h-10 min-w-0 line-clamp-2 break-words leading-5 ${titleSize} font-semibold` : `min-w-0 truncate ${titleSize} font-semibold`;
  const aspect = compact ? 'aspect-[3/2]' : 'aspect-[4/3]';
  const shell = cn(
    'overflow-hidden rounded-lg border border-border bg-card shadow-card transition-[transform,box-shadow,border-color] duration-150',
    fill && 'flex h-full flex-col',
    muted && 'bg-muted',
    selected && 'border-primary ring-2 ring-primary/30',
    onClick !== undefined && 'hover:-translate-y-0.5 hover:border-primary/30 hover:shadow-md',
  );
  const media = typeof image === 'string' && image !== '' ? <img src={image} alt="" className="h-full w-full object-cover" /> : image;
  const mediaPane = (
    <div className={cn('relative overflow-hidden bg-primary/5', aspect)}>
      {muted ? <div className="h-full w-full opacity-[0.72]">{media}</div> : media}
    </div>
  );
  const cornerOverlays = hasOverlay ? (
    <div className={cn('pointer-events-none absolute inset-x-0 top-0 z-10', aspect)}>
      {overlay !== undefined && overlay !== null ? (
        <div className="pointer-events-auto absolute start-2 top-2">{overlay}</div>
      ) : null}
      {overlayEnd !== undefined && overlayEnd !== null ? (
        <div className="pointer-events-auto absolute end-2 top-2 text-primary drop-shadow-sm">{overlayEnd}</div>
      ) : null}
    </div>
  ) : null;

  const heading = typeof title === 'string' && title !== '' ? (
    <Tooltip label={title}>
      <h3 className={titleClass}>{title}</h3>
    </Tooltip>
  ) : (
    <h3 className={titleClass}>{title}</h3>
  );

  const copy = (
    <div className={cn(compact ? 'grid min-w-0 gap-0.5 p-2.5' : 'grid min-w-0 gap-1 p-4', fill && 'content-start', muted && 'opacity-[0.72]')}>
      {badges !== undefined && badges !== null ? <div className={compact ? 'flex flex-wrap items-center gap-1' : 'flex flex-wrap items-center gap-2'}>{badges}</div> : null}
      {heading}
      {meta !== undefined && meta !== null && meta !== '' ? <p className={compact ? 'min-w-0 text-label text-muted-foreground' : 'min-w-0 text-sm text-muted-foreground'}>{meta}</p> : null}
    </div>
  );

  const footer = hasActions ? (
    <div className={cn(compact ? 'flex w-full items-center justify-around border-t border-border px-2.5 py-1.5' : 'flex w-full items-center justify-around border-t border-border px-4 py-3', fill && 'mt-auto')}>
      {actions}
    </div>
  ) : null;

  // Whole-card click and footer/corner controls can't share one <button>; overlays sit above the hit target.
  if (onClick !== undefined) {
    return (
      <article className={cn(shell, 'relative')}>
        <button
          type="button"
          onClick={onClick}
          aria-pressed={selected ? 'true' : 'false'}
          className="w-full cursor-pointer text-start focus-visible:shadow-focus"
        >
          {mediaPane}
          {copy}
        </button>
        {cornerOverlays}
        {footer}
      </article>
    );
  }

  return (
    <article className={cn(shell, hasOverlay && 'relative')}>
      {mediaPane}
      {cornerOverlays}
      {copy}
      {footer}
    </article>
  );
}
