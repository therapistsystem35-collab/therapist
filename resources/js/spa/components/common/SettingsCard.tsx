import type { ReactNode } from 'react';

export interface SettingsCardProps {
  title: ReactNode;
  description?: ReactNode;
  /** Sits right after the title: pass an `InfoTip`. */
  tip?: ReactNode;
  /** The end side of the header, e.g. an "Add location" button. */
  headerActions?: ReactNode;
  /** The card's buttons (Save). End-aligned while stacked; start-aligned in the split layout. */
  actions?: ReactNode;
  /** `split` (the default) puts the title and description in a 13rem start column from 1440px; `stacked` never does. */
  layout?: 'split' | 'stacked';
  children?: ReactNode;
}

/**
 * The card of the Settings page: white, 1px border, 1rem radius. Title and description sit above the fields, or from 1440px
 * in a 13rem start column beside them (`layout="split"`). `children` are the fields.
 */
export function SettingsCard({ title, description, tip, headerActions, actions, layout = 'split', children }: SettingsCardProps) {
  const split = layout === 'split';
  const hasDescription = description !== undefined && description !== null && description !== '';
  const hasHeaderActions = headerActions !== undefined && headerActions !== null;
  const hasActions = actions !== undefined && actions !== null;
  const column = split ? 'min-[1440px]:col-start-2' : '';

  return (
    <section
      className={`grid min-w-0 grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-4 rounded-2xl border border-border bg-card px-6 py-5 shadow-xs ${
        split ? 'min-[1440px]:grid-cols-[13rem_minmax(0,1fr)] min-[1440px]:gap-x-10' : ''
      }`}
    >
      <header className={`grid min-w-0 content-start gap-1 ${split ? 'min-[1440px]:col-start-1 min-[1440px]:row-[1/span_3]' : ''}`}>
        <div className="flex items-center gap-2">
          <h2 className="text-body-lg font-[650] tracking-[-0.01em] text-foreground">{title}</h2>
          {tip}
        </div>
        {hasDescription ? <p className="text-small leading-[1.45] text-muted-foreground">{description}</p> : null}
      </header>
      {hasHeaderActions ? <div className={`flex items-start justify-end gap-2 ${column}`}>{headerActions}</div> : null}
      <div className={`col-span-2 grid min-w-0 content-start gap-4 ${split ? 'min-[1440px]:col-span-1 min-[1440px]:col-start-2' : ''}`}>{children}</div>
      {hasActions ? <div className={`col-span-2 flex flex-wrap items-center justify-end gap-2 ${split ? 'min-[1440px]:col-span-1 min-[1440px]:col-start-2 min-[1440px]:justify-start' : ''}`}>{actions}</div> : null}
    </section>
  );
}
