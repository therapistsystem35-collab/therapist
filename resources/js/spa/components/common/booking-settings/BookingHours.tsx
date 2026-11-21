import type { ReactNode } from 'react';
import { GlobeIcon, Icon, PlusIcon, XIcon } from '@/components/common/icons';
import { Input as ControlInput } from '@/components/ui/input';
import { cn } from '@/lib/cn';
import { BookingSwitch } from './BookingControls';
import { BOOKING_CONTROL } from './classes';

/** The practice time zone, as its raw id. `srLabel` is read before the id by a screen reader; `title` is the hover text. */
export function BookingTimezone({ zone, title, srLabel }: { zone: string; title: string; srLabel: string }) {
  return (
    <span title={title} className="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground [&_svg]:size-3.5">
      <Icon icon={GlobeIcon} />
      <span>
        <span className="sr-only">{srLabel} </span>
        {zone}
      </span>
    </span>
  );
}

/** One place: its name and address, the controls at the end of the header (Quick fill, the offered switch) and, when offered, its week. */
export function BookingLocation({ id, name, address, offered, actions, children }: { id: string; name: string; address?: string; offered: boolean; actions?: ReactNode; children?: ReactNode }) {
  const titleId = `booking-location-${id}`;

  return (
    <section aria-labelledby={titleId} className={`flex min-w-0 flex-col gap-2 rounded-[0.875rem] border px-4 py-3.5 ${offered ? 'border-primary-border shadow-[0_1px_2px_rgba(15,23,42,0.04)]' : 'border-border'}`}>
      <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5">
        <div className="flex min-w-0 flex-col gap-0.5">
          <h3 id={titleId} className="text-[0.9375rem] font-semibold text-foreground [overflow-wrap:anywhere]">
            {name}
          </h3>
          {address ? <p className="text-small leading-[1.45] text-muted-foreground">{address}</p> : null}
        </div>
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">{actions}</div>
      </header>
      {children}
    </section>
  );
}

/** The Monday-first list of days of a place. */
export function BookingWeek({ children }: { children?: ReactNode }) {
  return <div className="flex min-w-0 flex-col">{children}</div>;
}

/** One day: a small switch with its name; the ranges follow when it is open, "Closed" when not. */
export function BookingDay({
  id,
  name,
  open,
  openLabel,
  closedLabel,
  onToggle,
  children,
}: {
  id: string;
  name: string;
  open: boolean;
  openLabel: string;
  closedLabel: string;
  onToggle: (open: boolean) => void;
  children?: ReactNode;
}) {
  return (
    <div className={cn('flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-[#eef1f5] py-2 dark:border-white/10', '@xl:grid @xl:grid-cols-[9.5rem_minmax(0,1fr)] @xl:items-start @xl:gap-x-4')}>
      <div className="flex min-h-10 min-w-0 items-center gap-2.5">
        <BookingSwitch id={id} size="sm" checked={open} onChange={onToggle} />
        <label htmlFor={id} className={cn('cursor-pointer text-sm font-medium transition-colors', open ? 'text-foreground' : 'text-muted-foreground')}>
          {name}
        </label>
        {open ? <span className="sr-only">{openLabel}</span> : null}
      </div>
      <div className={cn('flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 @xl:min-h-10 @xl:basis-auto', open && 'basis-full')}>
        {open ? children : <span className="text-[0.8125rem] text-muted-foreground">{closedLabel}</span>}
      </div>
    </div>
  );
}

/** A from–to pair of time boxes (15-minute steps, always left to right), the remove button, and the problem with this range. */
export function BookingRange({
  startLabel,
  endLabel,
  start,
  end,
  onStart,
  onEnd,
  removeLabel,
  onRemove,
  problem,
}: {
  startLabel: string;
  endLabel: string;
  start: string;
  end: string;
  onStart: (value: string) => void;
  onEnd: (value: string) => void;
  removeLabel: string;
  onRemove: () => void;
  problem?: string;
}) {
  const invalid = problem !== undefined;
  const time = cn(BOOKING_CONTROL, 'min-w-0 w-full px-2 tabular-nums @xl:w-[8.25rem] @xl:px-[0.85rem] max-[480px]:[&::-webkit-calendar-picker-indicator]:hidden');

  return (
    <div className="flex w-full min-w-0 flex-col gap-1 @xl:w-auto">
      <div className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)_auto] items-center gap-1.5 @xl:inline-flex">
        <ControlInput type="time" step={900} dir="ltr" aria-label={startLabel} aria-invalid={invalid || undefined} value={start} onChange={(event) => onStart(event.target.value)} className={time} />
        <span aria-hidden="true" className="text-muted-foreground">
          –
        </span>
        <ControlInput type="time" step={900} dir="ltr" aria-label={endLabel} aria-invalid={invalid || undefined} value={end} onChange={(event) => onEnd(event.target.value)} className={time} />
        <button
          type="button"
          title={removeLabel}
          onClick={onRemove}
          className="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-muted-foreground transition-colors hover:bg-soft-danger hover:text-destructive max-lg:size-11 [&_svg]:size-[1.125rem]"
        >
          <Icon icon={XIcon} size="sm" />
          <span className="sr-only">{removeLabel}</span>
        </button>
      </div>
      {problem !== undefined ? (
        <p role="alert" className="max-w-md text-small text-destructive">
          {problem}
        </p>
      ) : null}
    </div>
  );
}

/** The dashed "Add hours" button of a day. */
export function BookingAddHours({ label, ariaLabel, onClick }: { label: string; ariaLabel: string; onClick: () => void }) {
  return (
    <button
      type="button"
      aria-label={ariaLabel}
      onClick={onClick}
      className="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-lg border border-dashed border-primary-border bg-transparent px-2.5 py-1 text-[0.8125rem] font-medium text-primary transition-colors hover:border-solid hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary max-lg:min-h-11"
    >
      <Icon icon={PlusIcon} />
      <span>{label}</span>
    </button>
  );
}
