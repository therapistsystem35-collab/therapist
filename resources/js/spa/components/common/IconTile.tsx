import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * A tinted square that holds one icon (template kind, stat kind).
 * `outline` is the smaller bordered chip on a card surface (a quick action tile's icon).
 */
export function IconTile({ children, variant = 'tint' }: { children: ReactNode; variant?: 'tint' | 'outline' }) {
  return (
    <span
      className={cn(
        'flex shrink-0 items-center justify-center',
        variant === 'tint'
          ? 'size-10 rounded-md bg-primary/12 text-primary'
          : "size-8 rounded-sm border border-primary/28 bg-card text-primary-ink shadow-xs [&_svg:not([class*='size-'])]:size-4",
      )}
      aria-hidden={variant === 'outline' ? true : undefined}
    >
      {children}
    </span>
  );
}
