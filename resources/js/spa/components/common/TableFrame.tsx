import type { ReactNode } from 'react';

/** The `ui/table` look (header, row borders, cell padding) applied to a plain <table> child. */
const FRAME = [
  'w-full min-w-0 overflow-x-auto rounded-md border border-border focus-visible:shadow-focus',
  '[&_table]:w-full [&_table]:border-collapse [&_table]:text-sm',
  '[&_tr]:border-b [&_tr]:border-border [&_tbody_tr:last-child]:border-0 [&_tbody_tr]:transition-colors [&_tbody_tr:hover]:bg-muted/50',
  '[&_th]:h-10 [&_th]:px-2 [&_th]:text-start [&_th]:align-middle [&_th]:font-medium [&_th]:whitespace-nowrap [&_th]:text-foreground',
  '[&_td]:p-2 [&_td]:align-middle [&_td]:whitespace-nowrap',
].join(' ');

/**
 * Scrollable, labelled frame for a hand-built <table> whose rows or cells the page must own
 * (heat-coloured cells, rows a script filters). Everything else uses DataTable.
 */
export function TableFrame({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className={FRAME} role="region" aria-label={label} tabIndex={0}>
      {children}
    </div>
  );
}
