import type { ReactNode } from 'react';

/** Exercise or therapist card. Props: image, title, meta, badges, onClick, size (`sm` = compact, for dense grids). */
export function MediaCard({
  image,
  title,
  meta,
  badges,
  onClick,
  size = 'md',
}: {
  image?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  badges?: ReactNode;
  onClick?: () => void;
  size?: 'md' | 'sm';
}) {
  const compact = size === 'sm';
  const frame = (
    <div className="aspect-[4/3] overflow-hidden bg-primary/5">
      {typeof image === 'string' && image !== '' ? <img src={image} alt="" className="h-full w-full object-cover" /> : image}
    </div>
  );

  const copy = (
    <div className={compact ? 'grid gap-1 p-3' : 'grid gap-1 p-4'}>
      {badges !== undefined && badges !== null ? <div className={compact ? 'flex flex-wrap items-center gap-1.5' : 'flex flex-wrap items-center gap-2'}>{badges}</div> : null}
      <h3 className={compact ? 'text-sm font-semibold' : 'text-base font-semibold'}>{title}</h3>
      {meta !== undefined && meta !== null && meta !== '' ? <p className={compact ? 'text-label text-muted-foreground' : 'text-sm text-muted-foreground'}>{meta}</p> : null}
    </div>
  );

  if (onClick !== undefined) {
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
    </article>
  );
}
