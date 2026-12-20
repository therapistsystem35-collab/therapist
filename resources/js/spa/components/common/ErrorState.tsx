import type { ReactNode } from 'react';
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { useT } from '@/lib/i18n/I18nProvider';
import { Button, ButtonAnchor } from './Button';
import { CircleHelpIcon, HouseIcon, Icon, RefreshCwIcon, TriangleAlertIcon } from './icons';

/**
 * Failure state, on shadcn's Empty (EmptyState's sibling). `load`: a section's data request failed
 * (pass the query's refetch as onRetry). `crash`: a render or chunk error. `not_found`: unknown URL.
 * Copy lives in the kit catalog, which ships with the entry, so it renders even when chunks cannot load.
 */
export type ErrorStateKind = 'load' | 'crash' | 'not_found';

export interface ErrorStateProps {
  kind?: ErrorStateKind;
  title?: ReactNode;
  description?: ReactNode;
  /** Shows "Try again" (`reload` for a crash). */
  onRetry?: () => void;
  retrying?: boolean;
  /** A full page load to the portal home, which also drops any broken client state. */
  homeHref?: string;
  /** `compact` for a section, card or modal body. */
  size?: 'default' | 'compact';
  /** Centred on the viewport, for a screen with no shell around it. */
  fullPage?: boolean;
}

const ICON = {
  load: TriangleAlertIcon,
  crash: TriangleAlertIcon,
  not_found: CircleHelpIcon,
} as const;

export function ErrorState({ kind = 'load', title, description, onRetry, retrying = false, homeHref, size = 'default', fullPage = false }: ErrorStateProps) {
  const { t } = useT();
  const IconComponent = ICON[kind];
  const hasActions = onRetry !== undefined || homeHref !== undefined;

  const content = (
    <Empty role="alert" className={size === 'compact' ? 'gap-4 p-4 md:p-6' : undefined}>
      <EmptyHeader>
        <EmptyMedia variant="icon" aria-hidden="true">
          <IconComponent />
        </EmptyMedia>
        <EmptyTitle>
          <h2>{title ?? t(`kit.error_state.${kind}_title`)}</h2>
        </EmptyTitle>
        <EmptyDescription>{description ?? t(`kit.error_state.${kind}_description`)}</EmptyDescription>
      </EmptyHeader>
      {hasActions && (
        <EmptyContent>
          <div className="flex flex-wrap items-center justify-center gap-3">
            {onRetry !== undefined && (
              <Button icon={<Icon icon={RefreshCwIcon} size="sm" />} busy={retrying} onClick={onRetry}>
                {t(kind === 'crash' ? 'kit.error_state.reload' : 'kit.error_state.retry')}
              </Button>
            )}
            {homeHref !== undefined && (
              <ButtonAnchor href={homeHref} variant={onRetry !== undefined ? 'secondary' : 'primary'} icon={<Icon icon={HouseIcon} size="sm" />}>
                {t('kit.error_state.home')}
              </ButtonAnchor>
            )}
          </div>
        </EmptyContent>
      )}
    </Empty>
  );

  return fullPage ? <div className="flex min-h-dvh items-center justify-center bg-background p-6">{content}</div> : content;
}
