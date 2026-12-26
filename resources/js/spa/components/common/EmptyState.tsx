import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import type { IconComponent } from './icons';

/**
 * Empty state, on shadcn's Empty. Pass a different title and description for a true-empty list
 * and for a filtered list with no matches, and pass no action while filters are active.
 */
export interface EmptyStateProps {
  title: ReactNode;
  description?: ReactNode;
  size?: 'default' | 'compact';
  icon?: IconComponent;
  iconSlot?: ReactNode;
  action?: ReactNode;
  /**
   * `physio`: the Filament record empty state (shared/empty-state.css). `admin`: compact, the title no larger than a section
   * title (16px), one sentence under it and at most one action. Default `default` (unchanged).
   */
  appearance?: 'default' | 'physio' | 'admin';
  /** The dashed "+ Add" footer of a physio empty record section (.pmh-empty__add). */
  addAction?: { label: ReactNode; onClick: () => void };
}

const PHYSIO = {
  compact: {
    root: 'gap-0 px-4 py-6 md:px-4 md:py-6',
    media: "rounded-lg p-3 [&_svg:not([class*='size-'])]:size-6",
    titleClass: 'mt-3 text-[0.9375rem]',
    description: 'text-[0.8125rem]',
    actions: 'mt-3.5',
  },
  default: {
    root: 'gap-0 px-5 py-16 md:px-5 md:py-16',
    media: "rounded-2xl p-5 [&_svg:not([class*='size-'])]:size-8",
    titleClass: 'mt-4 text-base',
    description: 'text-sm',
    actions: 'mt-5',
  },
} as const;

export function EmptyState({
  title,
  description,
  size = 'default',
  icon: IconComponent,
  iconSlot,
  action,
  appearance = 'default',
  addAction,
}: EmptyStateProps) {
  const hasDescription = description !== undefined && description !== null && description !== '';
  const physio = appearance === 'physio';
  const admin = appearance === 'admin';
  const look = PHYSIO[size];

  return (
    <Empty role="status" className={physio ? look.root : admin ? 'gap-3 p-4 md:p-6' : size === 'compact' ? 'gap-4 p-4 md:p-6' : undefined}>
      <EmptyHeader className={physio ? 'gap-0' : undefined}>
        {iconSlot ? (
          <EmptyMedia className="text-muted-foreground" aria-hidden="true">
            {iconSlot}
          </EmptyMedia>
        ) : (
          IconComponent && (
            <EmptyMedia
              variant="icon"
              aria-hidden="true"
              className={physio ? cn('mb-0 size-auto bg-empty-state-icon text-empty-state-icon-foreground', look.media) : undefined}
            >
              <IconComponent />
            </EmptyMedia>
          )
        )}
        <EmptyTitle className={physio ? cn('max-w-[22rem] leading-[1.4] font-semibold tracking-normal text-empty-state-title', look.titleClass) : admin ? 'text-base' : undefined}>
          <h3>{title}</h3>
        </EmptyTitle>
        {hasDescription && (
          <EmptyDescription className={physio ? cn('mt-1 max-w-[22rem] leading-[1.45] text-empty-state-description', look.description) : undefined}>
            {description}
          </EmptyDescription>
        )}
      </EmptyHeader>
      {action !== undefined && action !== null && (
        <EmptyContent className={physio ? cn('flex-row flex-wrap justify-center gap-2', look.actions) : undefined}>{action}</EmptyContent>
      )}
      {addAction !== undefined && (
        <div className="mt-0.5 flex w-full justify-center border-t border-dashed border-border px-3 pt-2.5 pb-1.5">
          <button
            type="button"
            onClick={addAction.onClick}
            className="inline-flex min-h-7 items-center gap-1 rounded-sm px-2.5 py-1 text-xs font-medium tracking-[0.01em] text-primary hover:bg-primary/12 hover:text-primary-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
          >
            <span aria-hidden="true" className="text-[13px] font-semibold">+</span>
            {addAction.label}
          </button>
        </div>
      )}
    </Empty>
  );
}
