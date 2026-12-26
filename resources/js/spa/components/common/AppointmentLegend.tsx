import { useState } from 'react';
import { Popover as PopoverRoot, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/cn';
import { Building2Icon, HouseIcon, Icon, InfoIcon } from './icons';
import type { AppointmentStatus } from './AppointmentChain';

/*
 * The appointment chain's key (Filament .pac-legend: the "i" button and its card): status dots, type squares and the
 * two location icons. Radix popover: the button names it and carries aria-expanded / aria-controls, Esc and an outside
 * click close it, and focus moves into the card and back to the button. Colors: styles/appointment-palette.css.
 */

export type AppointmentLegendType = 'initial' | 'followup' | 'reassessment' | 'discharge';

const STATUS_DOT: Record<AppointmentStatus, string> = {
  scheduled: 'bg-appt-scheduled',
  completed: 'bg-appt-completed',
  missed: 'bg-appt-missed',
  cancelled: 'bg-appt-cancelled',
};

const TYPE_MARK: Record<AppointmentLegendType, string> = {
  initial: 'bg-appt-initial-mark',
  followup: 'bg-appt-followup-mark',
  reassessment: 'bg-appt-reassessment-mark',
  discharge: 'bg-appt-discharge-mark',
};

const HEADING = 'mt-[0.65rem] mb-[0.4rem] text-[0.6875rem] font-bold tracking-[0.06em] text-muted-foreground uppercase first:mt-0';
const LIST = 'm-0 grid list-none gap-[0.35rem] p-0';
const ROW = 'flex items-center gap-2 text-[0.8125rem] font-medium text-control-foreground';

export function AppointmentLegend({
  label,
  headings,
  statuses,
  types,
  locations,
}: {
  /** The button's name and the card's label ("Appointment legends"). */
  label: string;
  headings: { status: string; type: string; location: string };
  statuses: { status: AppointmentStatus; label: string }[];
  types: { type: AppointmentLegendType; label: string }[];
  locations: { location: 'clinic' | 'private'; label: string }[];
}) {
  const [open, setOpen] = useState(false);

  return (
    <PopoverRoot open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <button
          type="button"
          aria-label={label}
          className="inline-flex size-[2.05rem] shrink-0 cursor-pointer items-center justify-center rounded-[0.55rem] border border-control-border bg-background text-muted-foreground outline-none transition-[background-color,border-color,color] duration-150 hover:border-primary-border-strong hover:bg-primary-soft hover:text-primary focus-visible:shadow-focus aria-expanded:border-primary-border-strong aria-expanded:bg-primary-soft aria-expanded:text-primary max-lg:size-11 [&_svg]:size-[13px]"
        >
          <Icon icon={InfoIcon} />
        </button>
      </PopoverTrigger>
      <PopoverContent
        align="end"
        sideOffset={7}
        aria-label={label}
        className="w-[min(17.5rem,calc(100vw-2rem))] rounded-lg px-[0.95rem] py-[0.85rem] shadow-appt-legend"
      >
        <p className={HEADING}>{headings.status}</p>
        <ul className={LIST}>
          {statuses.map((item) => (
            <li key={item.status} className={ROW}>
              <span aria-hidden="true" className={cn('size-2 shrink-0 rounded-full', STATUS_DOT[item.status])} />
              {item.label}
            </li>
          ))}
        </ul>
        <p className={HEADING}>{headings.type}</p>
        <ul className={LIST}>
          {types.map((item) => (
            <li key={item.type} className={ROW}>
              <span aria-hidden="true" className={cn('size-2.5 shrink-0 rounded-[2px]', TYPE_MARK[item.type])} />
              {item.label}
            </li>
          ))}
        </ul>
        <p className={HEADING}>{headings.location}</p>
        <ul className={LIST}>
          {locations.map((item) => (
            <li key={item.location} className={ROW}>
              <span aria-hidden="true" className="inline-flex shrink-0 text-muted-foreground [&_svg]:size-[13px]">
                <Icon icon={item.location === 'private' ? HouseIcon : Building2Icon} />
              </span>
              {item.label}
            </li>
          ))}
        </ul>
      </PopoverContent>
    </PopoverRoot>
  );
}
