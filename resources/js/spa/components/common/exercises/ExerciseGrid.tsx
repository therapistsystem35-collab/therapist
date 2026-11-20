import type { ReactNode } from 'react';
import { t } from '@/lib/i18n/t';
import { Skeleton } from '@/components/ui/skeleton';

const GRID = 'grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5';

/** The exercise cards' grid. With `tableOnLarge` the grid gives way to the table from lg up (phones always get cards). */
export function ExerciseGrid({ children, tableOnLarge = false }: { children: ReactNode; tableOnLarge?: boolean }) {
  return <div className={tableOnLarge ? `${GRID} lg:hidden` : GRID}>{children}</div>;
}

/** Shows its children from lg up (the grid/table switch and the table). */
export function LargeScreenOnly({ children }: { children: ReactNode }) {
  return <div className="hidden lg:block">{children}</div>;
}

/** Grid placeholders while the first page loads: each is a card, an image block, three text bars and a footer bar. */
export function ExerciseGridSkeleton() {
  return (
    <div aria-busy="true" className={GRID}>
      <span className="sr-only">{t('kit.loading')}</span>
      {Array.from({ length: 10 }, (_, index) => (
        <div key={index} className="flex flex-col overflow-hidden rounded-lg border border-border bg-card shadow-card">
          <div className="aspect-[3/2] bg-primary/5" />
          <div className="grid gap-2 p-2.5">
            <Skeleton className="h-4 w-16" />
            <Skeleton className="h-4 w-full" />
            <Skeleton className="h-3 w-2/3" />
          </div>
          <div className="border-t border-border p-2.5">
            <Skeleton className="h-8 w-full" />
          </div>
        </div>
      ))}
    </div>
  );
}
