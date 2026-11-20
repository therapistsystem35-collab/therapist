import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { GlobeIcon, Icon, PlusIcon, XIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Switch } from '@/components/common/Switch';

/** The practice time zone, as its raw id. `srLabel` is read before the id by a screen reader; `title` is the hover text. */
export function BookingTimezone({ zone, title, srLabel }: { zone: string; title: string; srLabel: string }) {
  return (
    <span title={title} className="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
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
    <section aria-labelledby={titleId} className={`flex min-w-0 flex-col gap-2 rounded-[0.875rem] border px-4 py-3.5 ${offered ? 'border-primary-border shadow-xs' : 'border-border'}`}>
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
  return <div className="@container flex min-w-0 flex-col">{children}</div>;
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
    <div className="flex min-w-0 flex-col gap-x-4 gap-y-1.5 border-t border-border py-2 first:border-t-0 @xl:grid @xl:grid-cols-[9.5rem_minmax(0,1fr)] @xl:items-start">
      <div className="flex min-h-9 min-w-0 items-center">
        <Switch id={id} size="sm" checked={open} onChange={onToggle} label={name} />
        {open ? <span className="sr-only">{openLabel}</span> : null}
      </div>
      <div className="flex min-w-0 flex-col items-start gap-2">
        {open ? children : <span className="inline-flex min-h-9 items-center text-small text-muted-foreground">{closedLabel}</span>}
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

  return (
    <div className="flex w-full min-w-0 flex-col gap-1">
      <div className="flex min-w-0 items-center gap-2">
        <div className="min-w-0 max-w-32 flex-1">
          <Input type="time" step={900} dir="ltr" aria-label={startLabel} invalid={invalid} value={start} onChange={(event) => onStart(event.target.value)} />
        </div>
        <span aria-hidden="true" className="text-muted-foreground">
          –
        </span>
        <div className="min-w-0 max-w-32 flex-1">
          <Input type="time" step={900} dir="ltr" aria-label={endLabel} invalid={invalid} value={end} onChange={(event) => onEnd(event.target.value)} />
        </div>
        <Button variant="ghost" iconOnly touch icon={<Icon icon={XIcon} />} title={removeLabel} onClick={onRemove}>
          {removeLabel}
        </Button>
      </div>
      {problem !== undefined ? (
        <p role="alert" className="text-small text-destructive">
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
      className="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-lg border border-dashed border-primary-border bg-transparent px-2.5 py-1 text-small font-medium text-primary-ink transition-colors hover:border-solid hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary max-lg:min-h-11"
    >
      <Icon icon={PlusIcon} />
      <span>{label}</span>
    </button>
  );
}
