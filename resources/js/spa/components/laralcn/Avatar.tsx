import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';

/**
 * Avatar — React port of resources/views/components/laralcn/avatar.blade.php.
 *   span.relative.flex.size-8.shrink-0.overflow-hidden.rounded-full > img.aspect-square.size-full.object-cover | span (fallback)
 */
export interface AvatarProps {
  src?: string | null;
  alt?: string;
  fallback?: ReactNode;
  fallbackClassName?: string;
  className?: string;
}

export function Avatar({ src, alt = '', fallback, fallbackClassName, className }: AvatarProps) {
  return (
    <span className={cn('relative flex size-8 shrink-0 overflow-hidden rounded-full', className)}>
      {src ? (
        <img src={src} alt={alt} className="aspect-square size-full object-cover" />
      ) : (
        <span
          className={cn('flex size-full items-center justify-center rounded-full bg-muted text-sm font-medium text-muted-foreground', fallbackClassName)}
          aria-hidden="true"
        >
          {fallback}
        </span>
      )}
    </span>
  );
}
