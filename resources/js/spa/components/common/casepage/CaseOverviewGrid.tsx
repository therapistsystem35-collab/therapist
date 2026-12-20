import type { ReactNode } from 'react';

/*
 * The Overview's wide layout (1024px and up). Row 0, when given: the full-width safety banner. Row 1: the pain trend in the wide column, the narrow cards in the side
 * column; both columns stretch to the taller one, and the trend card (and its chart) grows with it. Row 2: clinical summary with notes and discharge in the second column. Below 1024px the page uses `CaseTabGrid` instead.
 *
 * The stretch selectors depend on the markup of components/ui/card.tsx: the card root is `data-slot="card"` (flex
 * column) and its body is the direct child `data-slot="card-content"` (Card.tsx renders them in that nesting).
 */
const MAIN_COLUMN =
  'flex min-w-0 flex-col gap-4 [&>[data-slot=card]]:flex-1 [&>[data-slot=card]>[data-slot=card-content]]:flex [&>[data-slot=card]>[data-slot=card-content]]:flex-1 [&>[data-slot=card]>[data-slot=card-content]]:flex-col';
const SIDE_COLUMN = 'flex min-w-0 flex-col gap-4 [&>[data-slot=card]:last-child]:flex-1';

export function CaseOverviewGrid({
  trend,
  side,
  summary,
  notes,
  discharge,
  banner,
}: {
  trend: ReactNode;
  side: ReactNode;
  summary: ReactNode;
  notes: ReactNode;
  discharge: ReactNode;
  banner?: ReactNode;
}) {
  const hasBanner = banner !== null && banner !== undefined && banner !== false && banner !== '';

  return (
    <div className="flex flex-col gap-4">
      {hasBanner ? banner : null}
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]">
        <div className={MAIN_COLUMN}>{trend}</div>
        <div className={SIDE_COLUMN}>{side}</div>
      </div>
      <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        {summary}
        <div className="flex min-w-0 flex-col gap-4">{notes}{discharge}</div>
      </div>
    </div>
  );
}
