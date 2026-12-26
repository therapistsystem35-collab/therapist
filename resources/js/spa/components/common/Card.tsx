import { useCompactAdmin } from '@/lib/kit/adminKit';
import type { ReactNode } from 'react';
import { Card as UiCard, CardAction, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/lib/cn';

/** Soft status surface for timeline / status-linked cards (border + light tint). */
export type CardTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

const TONE_SURFACE: Record<CardTone, string> = {
  neutral: '',
  primary: 'border-primary/35 bg-primary/5',
  success: 'border-success/35 bg-success/5',
  warning: 'border-warning/35 bg-warning/5',
  danger: 'border-destructive/35 bg-destructive/5',
};

/**
 * Surface card, on shadcn's Card. Title, subtitle, body, and actions, with the app's dense padding.
 * `header` replaces title/subtitle when the page needs a custom identity row.
 * `headerActions` sit beside the title (a "View all" link, a period picker); `actions` sit in the footer.
 * `tone` adds a soft status border + tint (appointment chain).
 * `variant="hero"` renders children bare in a row-on-md, clipped, shadowed surface on the animated logo gradient (dashboard hero, `.tl-hero-gradient` in app.css); it skips the header, body and footer slots.
 * `divided={false}` drops the rule under the header, so the title block flows into the body (dashboard panels).
 * `spacing="relaxed"` is 16px all round (top, title to body, bottom, sides) for the case page; the default stays 12px.
 */
export function Card({
  title,
  subtitle,
  header,
  headerActions,
  actions,
  tone = 'neutral',
  divided = true,
  variant = 'default',
  spacing = 'default',
  stackHeaderActions = false,
  children,
}: {
  title?: ReactNode;
  subtitle?: ReactNode;
  header?: ReactNode;
  headerActions?: ReactNode;
  actions?: ReactNode;
  tone?: CardTone;
  divided?: boolean;
  variant?: 'default' | 'hero';
  spacing?: 'default' | 'relaxed';
  /** Below 1024px the header actions take their own row under the title and subtitle, so a long title never squeezes them. Default off (unchanged). */
  stackHeaderActions?: boolean;
  children?: ReactNode;
}) {
  const compact = useCompactAdmin();
  if (variant === 'hero') {
    return <UiCard className="tl-hero-gradient relative isolate gap-0 overflow-hidden border-0 py-0 text-white shadow-card md:flex-row md:items-stretch">{children}</UiCard>;
  }

  const hasHeader = header !== undefined && header !== null;
  const hasHeaderActions = headerActions !== undefined && headerActions !== null;
  const relaxed = spacing === 'relaxed';
  const singleRowActions = !hasHeader && hasHeaderActions && subtitle === undefined;

  return (
    <UiCard className={cn('gap-0 py-0 shadow-card', TONE_SURFACE[tone], compact && 'min-w-0 rounded-lg [&>[data-slot=card-header]]:rounded-t-lg')}>
      {(hasHeader || title !== undefined || subtitle !== undefined || hasHeaderActions) && (
        <CardHeader className={cn(relaxed ? 'p-4' : 'px-4 py-3', divided ? (relaxed ? 'border-b [.border-b]:pb-4' : 'border-b') : 'pb-0', hasHeader ? 'grid-rows-1 items-center gap-3' : singleRowActions ? 'grid-rows-1 items-center gap-1' : 'gap-1', compact && divided && !relaxed && 'bg-muted/40 py-2.5 [.border-b]:pb-2.5', stackHeaderActions && 'max-lg:has-data-[slot=card-action]:grid-cols-1!')}>
          {hasHeader ? (
            <div className="min-w-0">{header}</div>
          ) : (
            <>
              {title !== undefined && (
                <CardTitle>
                  <h2 className="text-section-title leading-snug">{title}</h2>
                </CardTitle>
              )}
              {subtitle !== undefined && <CardDescription>{subtitle}</CardDescription>}
            </>
          )}
          {hasHeaderActions && <CardAction className={cn('flex flex-wrap items-center gap-2 self-center', stackHeaderActions && 'max-lg:col-start-1 max-lg:row-span-1 max-lg:row-start-auto max-lg:justify-self-start', relaxed && (hasHeader || singleRowActions) && 'row-span-1')}>{headerActions}</CardAction>}
        </CardHeader>
      )}
      {children !== undefined && children !== null && children !== false ? <CardContent className={relaxed ? 'p-4' : 'px-4 py-3'}>{children}</CardContent> : null}
      {actions !== undefined && <CardFooter className={cn('flex-wrap gap-2 border-t px-4', relaxed ? 'py-4 [.border-t]:pt-4' : 'py-3 [.border-t]:pt-3')}>{actions}</CardFooter>}
    </UiCard>
  );
}
