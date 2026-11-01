import type { ReactNode } from 'react';

/** Account image, or the first letter when there is no image. */
export function Avatar({
  src,
  alt = '',
  fallback,
  shape = 'circle',
}: {
  src?: string | null;
  alt?: string;
  fallback?: ReactNode;
  shape?: 'circle' | 'rounded';
}) {
  const radius = shape === 'rounded' ? 'rounded-lg' : 'rounded-full';

  return (
    <span className={`relative flex size-8 shrink-0 overflow-hidden ${radius}`}>
      {src ? (
        <img src={src} alt={alt} className="aspect-square size-full object-cover" />
      ) : (
        <span className={`flex size-full items-center justify-center bg-[color-mix(in_srgb,var(--color-muted)_20%,var(--color-surface))] text-sm font-medium text-foreground ${radius}`} aria-hidden="true">
          {fallback}
        </span>
      )}
    </span>
  );
}
