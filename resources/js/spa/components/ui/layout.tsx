import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '../../lib/cn';

/** Stack — a vertical group. Gap steps are the spacing scale already in the theme. */
export function Stack({ gap = '4', className, children, ...rest }: HTMLAttributes<HTMLDivElement> & { gap?: '2' | '3' | '4' | '6'; children?: ReactNode }) {
  return (
    <div className={cn('flex flex-col', gap === '2' && 'gap-2', gap === '3' && 'gap-3', gap === '4' && 'gap-4', gap === '6' && 'gap-6', className)} {...rest}>
      {children}
    </div>
  );
}

/**
 * Grid — `div.tm-grid` (two columns, one column below 767px).
 * `names` is the three-column name row (`.tm-grid--names`).
 */
export function Grid({ names = false, className, children, ...rest }: HTMLAttributes<HTMLDivElement> & { names?: boolean; children?: ReactNode }) {
  return (
    <div className={cn('tm-grid', names && 'tm-grid--names', className)} {...rest}>
      {children}
    </div>
  );
}

/** Cluster — a wrapping row, the same flex pattern as card action rows. */
export function Cluster({ className, children, ...rest }: HTMLAttributes<HTMLDivElement> & { children?: ReactNode }) {
  return (
    <div className={cn('flex flex-wrap items-center gap-2', className)} {...rest}>
      {children}
    </div>
  );
}
