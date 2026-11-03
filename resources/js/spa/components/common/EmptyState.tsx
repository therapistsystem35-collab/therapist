import type { ReactNode } from 'react';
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
  actions?: ReactNode;
}

export function EmptyState({ title, description, size = 'default', icon: IconComponent, iconSlot, action, actions }: EmptyStateProps) {
  const actionSlot = action ?? actions;
  const hasDescription = description !== undefined && description !== null && description !== '';

  return (
    <Empty role="status" className={size === 'compact' ? 'gap-4 p-4 md:p-6' : undefined}>
      <EmptyHeader>
        {iconSlot ? (
          <EmptyMedia className="text-muted-foreground" aria-hidden="true">
            {iconSlot}
          </EmptyMedia>
        ) : (
          IconComponent && (
            <EmptyMedia variant="icon" aria-hidden="true">
              <IconComponent />
            </EmptyMedia>
          )
        )}
        <EmptyTitle>
          <h3>{title}</h3>
        </EmptyTitle>
        {hasDescription && <EmptyDescription>{description}</EmptyDescription>}
      </EmptyHeader>
      {actionSlot !== undefined && actionSlot !== null && <EmptyContent>{actionSlot}</EmptyContent>}
    </Empty>
  );
}
