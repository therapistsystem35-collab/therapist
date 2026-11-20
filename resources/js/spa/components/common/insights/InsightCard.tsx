import { useId, type ReactNode } from 'react';
import { InfoTip } from '@/components/common/InfoTip';

export type InsightCardMinHeight = 'none' | 'chart' | 'completion' | 'list';

/** Reserved heights step down at the 52rem container width, where card rows stack (Filament's analytics.css). */
const MIN_HEIGHT: Record<InsightCardMinHeight, string> = {
  none: '',
  chart: 'min-h-[286px] @min-[52rem]:min-h-[312px]',
  completion: 'min-h-[252px] @min-[52rem]:min-h-[272px]',
  list: 'min-h-[286px] @min-[52rem]:min-h-[310px]',
};

export interface InsightCardTip {
  /** The info button's accessible name: "About peak appointment hours". */
  label: string;
  text: string;
  align?: 'start' | 'center' | 'end';
}

/**
 * The card of the Analytics and Income Statement pages: an uppercase eyebrow, a 15px title with an optional info tip,
 * then the body. Slots: `headerEnd` (a badge and an export button beside the title), `legend` (an `InsightLegend`),
 * `summary` (an `InsightSummary`). `tipPlacement="end"` pushes the tip to the far edge of the title row.
 * `minHeight` reserves the Filament card height so the page does not jump while charts load; `density="roomy"` is the
 * income statement's 20px 24px padding and 14px title.
 */
export function InsightCard({
  eyebrow,
  title,
  tip,
  tipPlacement = 'inline',
  headerEnd,
  legend,
  summary,
  minHeight = 'none',
  density = 'default',
  stackHeaderEnd = false,
  children,
}: {
  eyebrow?: string;
  title: string;
  tip?: InsightCardTip;
  tipPlacement?: 'inline' | 'end';
  headerEnd?: ReactNode;
  legend?: ReactNode;
  summary?: ReactNode;
  minHeight?: InsightCardMinHeight;
  density?: 'default' | 'roomy';
  /** Below 1024px the `headerEnd` controls stack at full width under the title (the income statement's Quick Entry). */
  stackHeaderEnd?: boolean;
  children?: ReactNode;
}) {
  const titleId = useId();
  const roomy = density === 'roomy';
  const tipNode = tip ? (
    <InfoTip label={tip.label} align={tip.align}>
      {tip.text}
    </InfoTip>
  ) : null;

  return (
    <section aria-labelledby={titleId} className={`flex min-w-0 flex-col rounded-lg border border-border bg-card shadow-card ${roomy ? 'px-6 py-5' : 'p-4'} ${MIN_HEIGHT[minHeight]}`}>
      {eyebrow ? <span className={`block text-[11px] font-semibold uppercase tracking-[0.06em] text-muted-foreground ${roomy ? 'mb-0.5' : 'mb-1'}`}>{eyebrow}</span> : null}
      <div className="mb-1.5 flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <div className={`flex min-w-0 items-center gap-1.5 ${tipPlacement === 'end' ? 'flex-1 justify-between' : ''}`}>
          <h2 id={titleId} className={`m-0 font-semibold text-foreground ${roomy ? 'text-sm' : 'text-[15px]'}`}>
            {title}
          </h2>
          {tipNode}
        </div>
        {headerEnd ? <div className={`flex flex-wrap items-center gap-2 ${stackHeaderEnd ? 'max-lg:w-full max-lg:flex-col max-lg:items-stretch max-lg:[&>*]:w-full' : ''}`}>{headerEnd}</div> : null}
      </div>
      {legend}
      {summary}
      {children}
    </section>
  );
}
