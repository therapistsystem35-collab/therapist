import type { ReactNode } from 'react';
import { Text } from '@/components/common/Text';
import { PanelLink } from '@/lib/navigation/PanelLink';

/**
 * Layout pieces of the admin pages that need more than the page layout allowlist (wide-screen columns, sticky side
 * columns, divided rows). Each keeps the exact classes the pages used, so moving markup here changes nothing on screen.
 */

const ADMIN_GRID = {
  2: 'grid gap-3 xl:grid-cols-2',
  3: 'grid gap-3 xl:grid-cols-3',
  stepped: 'grid gap-3 md:grid-cols-2 xl:grid-cols-3',
} as const;

/** Cards side by side from 1280px (`stepped`: two from 768px, three from 1280px), one column below. */
export function AdminGrid({ columns, live, children }: { columns: keyof typeof ADMIN_GRID; live?: 'polite'; children?: ReactNode }) {
  return (
    <div className={ADMIN_GRID[columns]} aria-live={live}>
      {children}
    </div>
  );
}

/** The side column of a two-column settings page; it stays in view while the other column scrolls (768px and up). */
export function AdminStickyColumn({ children }: { children?: ReactNode }) {
  return <div className="min-w-0 md:sticky md:top-3">{children}</div>;
}

/** Stacked lines of a mobile row; long numbers and names wrap anywhere instead of overflowing. */
export function AdminWrapLines({ children }: { children?: ReactNode }) {
  return <span className="grid gap-1 [overflow-wrap:anywhere]">{children}</span>;
}

/** A muted "none" value in a fact list (no plan, no subscription). */
export function AdminMutedValue({ children }: { children?: ReactNode }) {
  return <span className="text-sm font-medium text-muted-foreground">{children}</span>;
}

/** One entry of a list whose entries are split by a hairline (none above the first). */
export function AdminDividedRow({ children }: { children?: ReactNode }) {
  return <div className="grid gap-1 border-t border-border pt-3 first:border-0 first:pt-0">{children}</div>;
}

/** A metric name with its help tip, kept on one line next to the value. */
export function AdminMetricLabel({ children }: { children?: ReactNode }) {
  return <span className="inline-flex max-w-full items-center gap-1 align-middle">{children}</span>;
}

/** The body of a metric help tip: the metric name in bold, then its explanation. */
export function AdminMetricHelp({ label, help }: { label: ReactNode; help: ReactNode }) {
  return (
    <>
      <span className="block font-semibold">{label}</span>
      <span className="mt-1 block">{help}</span>
    </>
  );
}

/** A filter control under its visible label; on wide screens it takes a larger share of the filter row. */
export function AdminLabelledFilter({ label, children }: { label: string; children?: ReactNode }) {
  return (
    <div className="flex min-w-0 flex-col gap-1 md:flex-[1.5_1_14rem]">
      <Text as="span" size="label" weight="medium" tone="muted">{label}</Text>
      {children}
    </div>
  );
}

/** The small "+2 more" link under a table cell that opens the full list on the detail page. */
export function AdminMoreLink({ to, children }: { to: string; children?: ReactNode }) {
  return (
    <PanelLink className="text-label font-medium text-primary-ink hover:underline" to={to}>
      {children}
    </PanelLink>
  );
}
