import type { ComponentType, ReactNode, SVGProps } from 'react';

/**
 * EmptyState — React port of resources/views/components/ui/empty-state.blade.php.
 * Spec: docs/[09] Sweid/react-conversion/pages/_shared/components.md §4
 *
 *   div.tl-empty-state.tl-empty-state--{default|compact} role=status
 *     div.tl-empty-state__icon-wrap > icon (.tl-empty-state__icon)
 *     h3.tl-empty-state__title · p.tl-empty-state__description · div.tl-empty-state__actions
 *
 * Rules (EmptyStateComponentGuardTest + .cursor/rules): use different title/description for
 * true-empty vs filtered no-results, and pass NO `actions` while filters are active.
 *
 * Icons: Blade `icon="inbox"` maps to `heroicon-o-inbox`; here pass the Heroicon component
 * (`icon={InboxIcon}` from '@heroicons/react/24/outline'), or custom markup via `iconSlot`.
 */
export interface EmptyStateProps {
  title: ReactNode;
  description?: ReactNode;
  size?: 'default' | 'compact';
  icon?: ComponentType<SVGProps<SVGSVGElement>>;
  /** Blade `<x-slot:icon>` — overrides `icon`. */
  iconSlot?: ReactNode;
  /** Design-system action. Pages still on the Blade port pass `actions`. */
  action?: ReactNode;
  actions?: ReactNode;
}

export function EmptyState({ title, description, size = 'default', icon: IconComponent, iconSlot, action, actions }: EmptyStateProps) {
  const actionSlot = action ?? actions;
  const sizeClass = size === 'compact' ? 'tl-empty-state--compact' : 'tl-empty-state--default';
  const hasDescription = description !== undefined && description !== null && description !== '';

  return (
    <div role="status" className={`tl-empty-state ${sizeClass}`}>
      {iconSlot ? (
        <div className="tl-empty-state__icon-wrap" aria-hidden="true">
          {iconSlot}
        </div>
      ) : (
        IconComponent && (
          <div className="tl-empty-state__icon-wrap" aria-hidden="true">
            <IconComponent className="tl-empty-state__icon" />
          </div>
        )
      )}
      <h3 className="tl-empty-state__title">{title}</h3>
      {hasDescription && <p className="tl-empty-state__description">{description}</p>}
      {actionSlot !== undefined && actionSlot !== null && <div className="tl-empty-state__actions">{actionSlot}</div>}
    </div>
  );
}
