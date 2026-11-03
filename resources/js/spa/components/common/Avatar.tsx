import type { ReactNode } from 'react';

/** Account image, or the first letter when there is no image. */
export function Avatar({
  src,
  alt = '',
  fallback,
  shape = 'circle',
  size = 'sm',
  tone = 'neutral',
}: {
  src?: string | null;
  alt?: string;
  fallback?: ReactNode;
  shape?: 'circle' | 'rounded';
  size?: 'sm' | 'md';
  tone?: 'neutral' | 'primary';
}) {
  const radius = shape === 'rounded' ? 'rounded-lg' : 'rounded-full';
  const box = size === 'md' ? 'size-10' : 'size-8';
  const fill = tone === 'primary'
    ? 'bg-[color-mix(in_srgb,var(--color-primary)_16%,var(--color-surface))] text-control font-semibold text-primary'
    : 'bg-[color-mix(in_srgb,var(--color-muted)_20%,var(--color-surface))] text-sm font-medium text-foreground';

  return (
    <span className={`relative flex ${box} shrink-0 overflow-hidden ${radius}`}>
      {src ? (
        <img src={src} alt={alt} className="aspect-square size-full object-cover" />
      ) : (
        <span className={`flex size-full items-center justify-center ${fill} ${radius}`} aria-hidden="true">
          {fallback}
        </span>
      )}
    </span>
  );
}
