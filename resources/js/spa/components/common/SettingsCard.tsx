import type { ReactNode } from 'react';

export interface SettingsCardProps {
  title?: ReactNode;
  description?: ReactNode;
  /** Sits right after the title: pass an `InfoTip`. */
  tip?: ReactNode;
  /** The end side of the header, e.g. an "Add location" button. */
  headerActions?: ReactNode;
  /** The card's buttons (Save). End-aligned while stacked; start-aligned in the split layout. */
  actions?: ReactNode;
  /** `split` (the default) puts the title and description in a 13rem start column from 1440px; `stacked` never does. */
  layout?: 'split' | 'stacked';
  /** `card` (the default) is production's `tm-settings-card`: 1.5 line height on the title, a medium-weight description. `sheet` is its `tm-settings-sheet` (Profile, Currency, Time zone, Storage, Devices): tighter title, regular description. */
  kind?: 'card' | 'sheet';
  children?: ReactNode;
}

/**
 * The card of the Settings page: white, 1px border, 1rem radius. Title and description sit above the fields, or from 1440px
 * in a 13rem start column beside them (`layout="split"`). `children` are the fields. Omit title and description to drop the header column.
 */
export function SettingsCard({ title, description, tip, headerActions, actions, layout = 'split', kind = 'card', children }: SettingsCardProps) {
  const split = layout === 'split';
  const sheet = kind === 'sheet';
  const hasTitle = title !== undefined && title !== null && title !== '';
  const hasDescription = description !== undefined && description !== null && description !== '';
  const hasTip = tip !== undefined && tip !== null;
  const hasHeader = hasTitle || hasDescription || hasTip;
  const hasHeaderActions = headerActions !== undefined && headerActions !== null;
  const hasActions = actions !== undefined && actions !== null;
  const column = split ? 'min-[1440px]:col-start-2' : '';
  // The split header spans exactly the rows the card uses, so no empty row adds a gap under the title column.
  const rows = (hasHeader ? 1 : 0) + (hasHeaderActions ? 1 : 0) + (hasActions ? 1 : 0);
  const headerSpan = rows === 3 ? 'min-[1440px]:row-[1/span_3]' : rows === 2 ? 'min-[1440px]:row-[1/span_2]' : 'min-[1440px]:row-[1/span_1]';

  return (
    <section
      className={`grid min-w-0 grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-[0.95rem] rounded-2xl border border-border bg-card px-4 py-5 shadow-xs sm:px-6 ${
        sheet ? 'max-[1439px]:gap-y-[0.7rem] ' : ''}${split && hasHeader ? 'min-[1440px]:grid-cols-[13rem_minmax(0,1fr)] min-[1440px]:gap-x-10' : ''
      }`}
    >
      {hasHeader ? (
        <header className={`grid min-w-0 content-start gap-[0.35rem] max-[640px]:col-span-2 ${sheet ? 'max-[1439px]:col-span-2 max-[1439px]:flex max-[1439px]:flex-wrap max-[1439px]:items-baseline max-[1439px]:gap-x-3 max-[1439px]:border-b max-[1439px]:border-border max-[1439px]:pb-[0.55rem] ' : ''}${split ? `min-[1440px]:col-start-1 ${headerSpan}` : ''}`}>
          {hasTitle || hasTip ? (
            <div className="flex items-center gap-2">
              {hasTitle ? <h2 className={`text-body-lg font-[650] tracking-[-0.01em] text-foreground ${kind === 'sheet' ? 'leading-tight max-[1439px]:text-[1.125rem] max-[1439px]:tracking-[-0.02em]' : 'leading-normal'}`}>{title}</h2> : null}
              {tip}
            </div>
          ) : null}
          {hasDescription ? <p className={`text-muted-foreground ${kind === 'sheet' ? 'text-small leading-[1.35] max-sm:basis-full min-[1440px]:leading-[1.45]' : 'text-xs leading-[1.45] font-medium min-[1440px]:text-[0.8125rem]'}`}>{description}</p> : null}
        </header>
      ) : null}
      {hasHeaderActions ? <div className={`flex items-start justify-end gap-2 max-[640px]:col-span-2 max-[640px]:[&>*]:w-full ${column}`}>{headerActions}</div> : null}
      <div className={`col-span-2 grid min-w-0 grid-cols-1 content-start gap-4 ${split && hasHeader ? 'min-[1440px]:col-span-1 min-[1440px]:col-start-2' : ''}`}>{children}</div>
      {hasActions ? <div className={`col-span-2 flex flex-wrap items-center justify-end gap-2 ${split && hasHeader ? 'min-[1440px]:col-span-1 min-[1440px]:col-start-2 min-[1440px]:justify-start' : ''} max-[640px]:[&>*]:w-full max-[640px]:[&>*]:justify-center`}>{actions}</div> : null}
    </section>
  );
}
