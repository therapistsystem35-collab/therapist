import { Skeleton as UiSkeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/cn';

const WIDTH = { sm: 'w-16', md: 'w-32', lg: 'w-full' } as const;

/** Pulsing placeholder bar, on shadcn's Skeleton. */
export function Skeleton({ width = 'md' }: { width?: 'sm' | 'md' | 'lg' }) {
  return <UiSkeleton className={cn('h-8', WIDTH[width])} />;
}
