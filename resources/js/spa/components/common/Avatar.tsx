import type { ReactNode } from 'react';
import { Avatar as UiAvatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { cn } from '@/lib/cn';

export type AvatarTone = 'neutral' | 'primary' | 'auto';

/** Soft, AA-friendly tints from the status/brand palette — stable when hashed from letters. */
const AUTO_FALLBACK = [
  'bg-primary/15 font-semibold text-primary',
  'bg-success/10 font-semibold text-success-soft-foreground',
  'bg-warning/10 font-semibold text-warning-soft-foreground',
  'bg-destructive/10 font-semibold text-destructive-soft-foreground',
] as const;

/** Pick a soft color from the first letters of a name or initials (same seed → same color). */
export function avatarToneClass(seed: string): (typeof AUTO_FALLBACK)[number] {
  const normalized = seed.trim().toUpperCase();
  let hash = 0;
  for (let i = 0; i < normalized.length; i += 1) {
    hash = (hash + normalized.charCodeAt(i) * (i + 1)) % 2147483647;
  }
  return AUTO_FALLBACK[normalized.length === 0 ? 0 : hash % AUTO_FALLBACK.length]!;
}

/** Account image, on shadcn's Avatar. Shows the first letter until the image loads, or when it fails. */
export function Avatar({
  src,
  alt = '',
  fallback,
  shape = 'circle',
  size = 'sm',
  tone = 'neutral',
  seed,
}: {
  src?: string | null;
  alt?: string;
  fallback?: ReactNode;
  shape?: 'circle' | 'rounded';
  size?: 'sm' | 'md';
  /** `auto` colors the letter fallback from `seed` (or a string `fallback`) by letter. */
  tone?: AvatarTone;
  /** Overrides the string used for `tone="auto"` when `fallback` is not plain text. */
  seed?: string;
}) {
  const radius = shape === 'rounded' ? 'rounded-lg' : undefined;
  const autoSeed = seed ?? (typeof fallback === 'string' ? fallback : '');
  const fallbackClass = cn(
    radius,
    tone === 'primary' && 'bg-primary/15 font-semibold text-primary',
    tone === 'auto' && avatarToneClass(autoSeed),
  );

  return (
    <UiAvatar size={size === 'md' ? 'lg' : 'default'} className={radius}>
      {src ? <AvatarImage src={src} alt={alt} className="object-cover" /> : null}
      <AvatarFallback aria-hidden="true" className={fallbackClass}>
        {fallback}
      </AvatarFallback>
    </UiAvatar>
  );
}
