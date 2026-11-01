import type { HTMLAttributes } from 'react';
import { cn } from '../../lib/cn';

/** Separator — React port of resources/views/components/laralcn/separator.blade.php. */
export function Separator({
  orientation = 'horizontal',
  className,
  ...rest
}: HTMLAttributes<HTMLDivElement> & { orientation?: 'horizontal' | 'vertical' }) {
  const base = orientation === 'vertical' ? 'h-full w-px' : 'h-px w-full';
  return <div role="separator" aria-orientation={orientation} className={cn('shrink-0 bg-border', base, className)} {...rest} />;
}
