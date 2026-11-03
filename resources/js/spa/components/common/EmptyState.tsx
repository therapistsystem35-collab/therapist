import type { ComponentType, ReactNode, SVGProps } from 'react';

/**
 * Empty state. Pass a different title and description for a true-empty list
 * and for a filtered list with no matches, and pass no action while filters are active.
 */
export interface EmptyStateProps {
  title: ReactNode;
  description?: ReactNode;
  size?: 'default' | 'compact';
  icon?: ComponentType<SVGProps<SVGSVGElement>>;
  iconSlot?: ReactNode;
  action?: ReactNode;
  actions?: ReactNode;
}

export function EmptyState({ title, description, size = 'default', icon: IconComponent, iconSlot, action, actions }: EmptyStateProps) {
  const actionSlot = action ?? actions;
  const hasDescription = description !== undefined && description !== null && description !== '';
  const padding = size === 'compact' ? 'px-4 py-6' : 'px-6 py-10';

  return (
    <div role="status" className={`flex flex-col items-center gap-2 text-center ${padding}`}>
      {iconSlot ? (
        <div className="text-muted-foreground" aria-hidden="true">
          {iconSlot}
        </div>
      ) : (
        IconComponent && (
          <div className="text-muted-foreground" aria-hidden="true">
            <IconComponent className="size-8" />
          </div>
        )
      )}
      <h3 className="text-base font-semibold text-foreground">{title}</h3>
      {hasDescription && <p className="max-w-md text-control text-muted-foreground">{description}</p>}
      {actionSlot !== undefined && actionSlot !== null && <div className="mt-2">{actionSlot}</div>}
    </div>
  );
}
