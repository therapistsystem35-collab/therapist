import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { ChevronLeftIcon, ChevronRightIcon, Icon } from '@/components/common/icons';
import { Spinner } from '@/components/ui/spinner';

/**
 * The card around a calendar: one header strip (tools, centered date, view switch on the end),
 * then the grid. No separate top chrome.
 */
export function CalendarFrame({
  title,
  navigationLabel,
  previousLabel,
  nextLabel,
  onPrevious,
  onNext,
  busy = false,
  views,
  tools,
  children,
}: {
  /** The visible range ("November 7, 2026", "Nov 1 – 7, 2026"). */
  title: ReactNode;
  navigationLabel: string;
  previousLabel: string;
  nextLabel: string;
  onPrevious: () => void;
  onNext: () => void;
  /** The range is loading: a spinner beside the heading, the grid stays usable. */
  busy?: boolean;
  views?: ReactNode;
  tools?: ReactNode;
  children: ReactNode;
}) {
  const navigation = (
    <div role="group" aria-label={navigationLabel} className="flex items-center justify-center gap-2">
      <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={ChevronLeftIcon} mirrored />} onClick={onPrevious}>{previousLabel}</Button>
      <span className="inline-flex min-w-0 items-center gap-2">
        <h2 className="truncate text-lg font-semibold tracking-tight text-foreground" aria-live="polite">{title}</h2>
        {busy ? <Spinner className="size-4 shrink-0 text-muted-foreground" /> : null}
      </span>
      <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={ChevronRightIcon} mirrored />} onClick={onNext}>{nextLabel}</Button>
    </div>
  );

  return (
    <section className="overflow-hidden rounded-xl border border-border bg-card shadow-card">
      <div className="relative flex flex-wrap items-center gap-3 border-b border-border px-4 py-3">
        {tools !== undefined ? <div className="min-w-0 flex-1">{tools}</div> : null}
        {/*
          Same strip as the filters: full-width above them on small screens, absolutely centered on
          the row from md up so the date sits in the middle without shoving the tools aside.
        */}
        <div className="order-first w-full md:pointer-events-none md:absolute md:inset-x-0 md:order-none md:flex md:justify-center">
          <div className="md:pointer-events-auto">{navigation}</div>
        </div>
        {views !== undefined ? <div className="ms-auto shrink-0">{views}</div> : null}
      </div>
      <div>{children}</div>
    </section>
  );
}
