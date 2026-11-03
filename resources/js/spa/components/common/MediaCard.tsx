import type { ReactNode } from 'react';

/** Exercise or therapist card. Props: image, title, meta, badges, onClick. */
export function MediaCard({
  image,
  title,
  meta,
  badges,
  onClick,
}: {
  image?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  badges?: ReactNode;
  onClick?: () => void;
}) {
  const frame = (
    <div className="aspect-[4/3] overflow-hidden bg-primary/5">
      {typeof image === 'string' && image !== '' ? <img src={image} alt="" className="h-full w-full object-cover" /> : image}
    </div>
  );

  const copy = (
    <div className="grid gap-1 p-4">
      {badges !== undefined && badges !== null ? <div className="flex flex-wrap items-center gap-2">{badges}</div> : null}
      <h3 className="text-base font-semibold">{title}</h3>
      {meta !== undefined && meta !== null && meta !== '' ? <p className="text-sm text-muted-foreground">{meta}</p> : null}
    </div>
  );

  if (onClick !== undefined) {
    return (
      <button
        type="button"
        onClick={onClick}
        className="w-full overflow-hidden rounded-card border border-border bg-surface text-start shadow-card focus-visible:shadow-focus"
      >
        {frame}
        {copy}
      </button>
    );
  }

  return (
    <article className="overflow-hidden rounded-card border border-border bg-surface shadow-card">
      {frame}
      {copy}
    </article>
  );
}
