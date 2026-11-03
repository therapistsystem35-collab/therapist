const WIDTH = { sm: 'w-16', md: 'w-32', lg: 'w-full' } as const;

/** Pulsing placeholder bar. */
export function Skeleton({ width = 'md' }: { width?: 'sm' | 'md' | 'lg' }) {
  return <div className={`h-8 animate-pulse rounded-control bg-[color-mix(in_srgb,var(--muted-foreground)_25%,var(--background))] ${WIDTH[width]}`} />;
}
