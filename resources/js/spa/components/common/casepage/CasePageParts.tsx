import type { ReactNode } from 'react';
import { LockIcon } from '@/components/common/icons';

/*
 * The frame of the physio case page (Filament patientCaseDetail.css, mobile-flow.css): the title row with its actions,
 * the closed-case callout and the phone anchor nav. The page passes the copy and the buttons.
 */

/** The h1 and the header actions (.pcd-page-header): a row from 768px, stacked below; sticky under 1024px as on the other record pages. */
export function CaseHeader({ title, actions }: { title: ReactNode; actions?: ReactNode }) {
  return (
    <header className="flex flex-col gap-3 max-lg:sticky max-lg:top-0 max-lg:z-[21] max-lg:bg-background max-lg:py-2 md:flex-row md:items-end md:justify-between md:gap-4 lg:gap-4">
      <h1 className="m-0 min-w-0 text-xl font-medium text-foreground [overflow-wrap:anywhere] md:text-2xl">{title}</h1>
      {actions !== undefined ? (
        <div className="flex w-full flex-wrap items-center gap-2 md:w-auto md:shrink-0 md:justify-end">{actions}</div>
      ) : null}
    </header>
  );
}

/** "This case is closed" (.pcd-callout--warning): amber, with a lock. */
export function CaseClosedNotice({ children }: { children?: ReactNode }) {
  return (
    <div role="status" className="flex items-start gap-2.5 rounded-[10px] border border-soft-warning-hover-border bg-soft-warning px-3.5 py-2.5 text-[13px] leading-normal text-warning-soft-foreground [&_strong]:font-semibold">
      <LockIcon aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-warning-dot-foreground" />
      <p className="m-0">{children}</p>
    </div>
  );
}

export type CaseAnchorItem = { id: string; label: string; href?: string; onSelect?: () => void };

const ANCHOR =
  'flex min-h-11 items-center justify-center rounded-sm px-0.5 py-1.5 text-[13px] font-normal text-foreground no-underline [overflow-wrap:anywhere] hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';

/** The phone nav under the record tabs (.patient-mobile-case-nav): Overview, Sessions, Templates, Files. Hidden from 1024px. */
export function CaseAnchorNav({ label, items }: { label: string; items: CaseAnchorItem[] }) {
  return (
    <nav aria-label={label} className="grid auto-cols-fr grid-flow-col gap-1 rounded-[10px] border border-border bg-card p-1 lg:hidden">
      {items.map((item) =>
        item.href !== undefined ? (
          <a key={item.id} href={item.href} className={ANCHOR} onClick={item.onSelect}>
            {item.label}
          </a>
        ) : (
          <button key={item.id} type="button" className={ANCHOR} onClick={item.onSelect}>
            {item.label}
          </button>
        ),
      )}
    </nav>
  );
}
