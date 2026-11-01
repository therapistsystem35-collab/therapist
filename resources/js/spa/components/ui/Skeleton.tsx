const WIDTH = { sm: 'w-16', md: 'w-32', lg: 'w-full' } as const;

/** Pulsing placeholder bar. */
export function Skeleton({ width = 'md' }: { width?: 'sm' | 'md' | 'lg' }) {
  return <div className={`h-8 animate-pulse rounded-control bg-[color-mix(in_srgb,var(--color-muted)_25%,var(--color-surface))] ${WIDTH[width]}`} />;
}
