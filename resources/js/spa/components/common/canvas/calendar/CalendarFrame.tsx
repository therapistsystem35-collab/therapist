import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { ChevronLeftIcon, ChevronRightIcon, Icon } from '@/components/common/icons';
import { Spinner } from '@/components/ui/spinner';

/**
 * The card around a calendar: Today and the arrows with the visible range as its heading, the view
 * switch on the end side, an optional tools row (search, filters) and the grid. One surface, so the
 * controls read as the calendar's own, like a desktop calendar app.
 */
export function CalendarFrame({
  title,
  navigationLabel,
  todayLabel,
  previousLabel,
  nextLabel,
  onToday,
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
  todayLabel: string;
  previousLabel: string;
  nextLabel: string;
  onToday: () => void;
  onPrevious: () => void;
  onNext: () => void;
  /** The range is loading: a spinner beside the heading, the grid stays usable. */
  busy?: boolean;
  views?: ReactNode;
  tools?: ReactNode;
  children: ReactNode;
}) {
  return (
    <section className="overflow-hidden rounded-xl border border-border bg-card shadow-card">
      <div className="flex flex-wrap items-center gap-3 border-b border-border px-4 py-3">
        <div role="group" aria-label={navigationLabel} className="flex min-w-0 flex-wrap items-center gap-2">
          <Button variant="secondary" size="sm" onClick={onToday}>{todayLabel}</Button>
          <span className="flex items-center">
            <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={ChevronLeftIcon} mirrored />} onClick={onPrevious}>{previousLabel}</Button>
            <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={ChevronRightIcon} mirrored />} onClick={onNext}>{nextLabel}</Button>
          </span>
          <h2 className="truncate text-lg font-semibold tracking-tight text-foreground" aria-live="polite">{title}</h2>
          {busy ? <Spinner className="size-4 text-muted-foreground" /> : null}
        </div>
        {views !== undefined ? <div className="ms-auto flex items-center gap-2">{views}</div> : null}
      </div>
      {tools !== undefined ? <div className="border-b border-border px-4 py-3">{tools}</div> : null}
      <div>{children}</div>
    </section>
  );
}
