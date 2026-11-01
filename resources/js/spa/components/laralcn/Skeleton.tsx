import type { HTMLAttributes } from 'react';
import { cn } from '../../lib/cn';

/** Skeleton — React port of resources/views/components/laralcn/skeleton.blade.php. */
export function Skeleton({ className, ...rest }: HTMLAttributes<HTMLDivElement>) {
  return <div className={cn('animate-pulse rounded-md bg-accent', className)} {...rest} />;
}
