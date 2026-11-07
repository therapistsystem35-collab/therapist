import type { ReactNode } from 'react';
import { Card as UiCard, CardAction, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';

/**
 * Surface card, on shadcn's Card. Title, subtitle, body, and actions, with the app's dense padding.
 * `headerActions` sit beside the title (a "View all" link, a period picker); `actions` sit in the footer.
 */
export function Card({
  title,
  subtitle,
  headerActions,
  actions,
  children,
}: {
  title?: ReactNode;
  subtitle?: ReactNode;
  headerActions?: ReactNode;
  actions?: ReactNode;
  children?: ReactNode;
}) {
  const hasHeaderActions = headerActions !== undefined && headerActions !== null;

  return (
    <UiCard className="gap-0 py-0">
      {(title !== undefined || subtitle !== undefined || hasHeaderActions) && (
        <CardHeader className="gap-1 border-b px-4 py-3 [.border-b]:pb-3">
          {title !== undefined && (
            <CardTitle>
              <h2 className="text-section-title leading-snug">{title}</h2>
            </CardTitle>
          )}
          {subtitle !== undefined && <CardDescription>{subtitle}</CardDescription>}
          {hasHeaderActions && <CardAction className="flex flex-wrap items-center gap-2">{headerActions}</CardAction>}
        </CardHeader>
      )}
      {children !== undefined && children !== null && children !== false ? <CardContent className="px-4 py-3">{children}</CardContent> : null}
      {actions !== undefined && <CardFooter className="flex-wrap gap-2 border-t px-4 py-3 [.border-t]:pt-3">{actions}</CardFooter>}
    </UiCard>
  );
}
