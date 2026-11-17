import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Icon, type IconComponent } from './icons';

/*
 * One patient's visits as a timeline (Filament .pac-chain on the physio appointment chain page,
 * public/css/filament/Physio/Patient/patientAppointmentsChain.css). Colors: styles/appointment-palette.css.
 */

/** The display status of a visit (PatientAppointmentsResource `status_value`). Anything else is drawn grey. */
export type AppointmentStatus = 'scheduled' | 'completed' | 'missed' | 'cancelled';

const DOT: Record<AppointmentStatus, string> = {
  scheduled: 'bg-appt-scheduled shadow-[0_0_0_2px_var(--appt-scheduled-ring)]',
  completed: 'bg-appt-completed shadow-[0_0_0_2px_var(--appt-completed-ring)]',
  missed: 'bg-appt-missed shadow-[0_0_0_2px_var(--appt-missed-ring)]',
  cancelled: 'bg-appt-cancelled shadow-[0_0_0_2px_var(--appt-cancelled-ring)]',
};
const DOT_OTHER = 'bg-appt-cancelled shadow-[0_0_0_2px_var(--appt-rail)]';

const PILL: Record<AppointmentStatus, string> = {
  scheduled: 'bg-appt-scheduled-pill text-appt-scheduled-pill-foreground',
  completed: 'bg-appt-completed-pill text-appt-completed-pill-foreground',
  missed: 'bg-appt-missed-pill text-appt-missed-pill-foreground',
  cancelled: 'bg-appt-cancelled-pill text-appt-cancelled-pill-foreground',
};

/** Type badges by PatientAppointmentsResource `type_class` (.d-type-badge.*). */
const TYPE: Record<string, string> = {
  initial: 'bg-appt-initial text-appt-initial-foreground',
  'follow-up': 'bg-appt-scheduled-pill text-appt-scheduled-pill-foreground',
  're-assessment': 'bg-appt-reassessment text-appt-reassessment-foreground',
  discharge: 'bg-appt-discharge text-appt-discharge-foreground',
};
const TYPE_OTHER = 'bg-appt-type text-appt-type-foreground';

/** The 13px glyph of the chain's small controls (.pp-icon--sm). */
const SMALL_ICON = 'inline-flex shrink-0 [&_svg]:size-[13px]';

function isStatus(value: string): value is AppointmentStatus {
  return value === 'scheduled' || value === 'completed' || value === 'missed' || value === 'cancelled';
}

/** Missed and cancelled visits branch to the end side; the active path stays on the start side. */
function branches(status: string): boolean {
  return status === 'missed' || status === 'cancelled';
}

/** A visit's status pill (.d-status-pill): 11px semibold on its status tint. */
export function AppointmentStatusPill({ status, children }: { status: string; children?: ReactNode }) {
  return (
    <span
      data-slot="appointment-status"
      data-status={status}
      className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] leading-[1.4] font-semibold', isStatus(status) ? PILL[status] : TYPE_OTHER)}
    >
      {children}
    </span>
  );
}

/** A visit's type badge (.d-type-badge): 11px semibold on a 6px radius, colored by type. */
export function AppointmentTypeBadge({ type, children }: { type: string; children?: ReactNode }) {
  return (
    <span
      data-slot="appointment-type"
      data-type={type}
      className={cn('inline-flex items-center rounded-[6px] px-2 py-0.5 text-[11px] font-semibold', TYPE[type] ?? TYPE_OTHER)}
    >
      {children}
    </span>
  );
}

/**
 * A count in the chain header (.pac-stats__chip): `all` is the neutral total, a status wears its pill colors.
 * 13px semibold, 28px tall; 36px below lg, as the Filament tablet and phone layout has it.
 */
export function AppointmentCountChip({ status, children }: { status: AppointmentStatus | 'all'; children?: ReactNode }) {
  return (
    <span
      data-slot="appointment-count"
      data-status={status}
      className={cn(
        'inline-flex min-h-7 items-center rounded-full px-[0.7rem] py-[0.15rem] text-[0.8125rem] leading-[1.2] font-semibold whitespace-nowrap max-lg:min-h-9 max-lg:px-[0.85rem]',
        status === 'all' ? 'bg-muted-foreground/12 text-foreground' : PILL[status],
      )}
    >
      {children}
    </span>
  );
}

/** The patient name and the counts under the chain title (.pac-stats); the name is left to the record header below lg. */
export function AppointmentCounts({ name, children }: { name?: ReactNode; children?: ReactNode }) {
  return (
    <div className="mt-[0.35rem] flex flex-wrap items-center gap-x-[0.45rem] gap-y-[0.4rem] text-sm text-muted-foreground max-lg:mt-[0.6rem]">
      {name !== undefined ? (
        <>
          <span className="max-lg:hidden">{name}</span>
          <span aria-hidden="true" className="mx-[0.1rem] text-empty-foreground max-lg:hidden">·</span>
        </>
      ) : null}
      {children}
    </div>
  );
}

/** "Today" / "Upcoming" beside a visit's date (.pac-card__flag): 10px bold caps on a soft pill. */
export function AppointmentFlag({ tone, children }: { tone: 'today' | 'upcoming'; children?: ReactNode }) {
  return (
    <span
      className={cn(
        'inline-flex items-center rounded-full px-[0.45rem] py-[0.1rem] text-[0.625rem] font-bold tracking-[0.04em] uppercase',
        tone === 'today' ? 'bg-primary-soft text-primary-ink' : 'bg-appt-scheduled-pill text-appt-scheduled-pill-foreground',
      )}
    >
      {children}
    </span>
  );
}

/** A fact under a visit (.pac-card__meta-item): 12px muted with a 13px icon; `emphasis` is the case title's darker text. */
export function AppointmentMeta({ icon, emphasis = false, children }: { icon: IconComponent; emphasis?: boolean; children?: ReactNode }) {
  return (
    <span className={cn('inline-flex items-center gap-[0.3rem] text-xs font-medium', emphasis ? 'text-control-foreground' : 'text-muted-foreground')}>
      <span aria-hidden="true" className={SMALL_ICON}><Icon icon={icon} /></span>
      {children}
    </span>
  );
}

/** A visit's "Manage" button (.pac-card__manage): grey outline and fill, the accent tint on hover. */
export function AppointmentManageButton({ icon, onClick, children }: { icon?: IconComponent; onClick: () => void; children?: ReactNode }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="ms-auto inline-flex shrink-0 cursor-pointer items-center gap-[0.35rem] rounded-sm border border-border bg-band px-[0.7rem] py-[0.35rem] text-xs font-semibold text-control-foreground outline-none transition-[background-color,border-color,color] duration-150 hover:border-primary-border-strong hover:bg-primary-soft hover:text-primary-ink focus-visible:shadow-focus"
    >
      {icon !== undefined ? <span aria-hidden="true" className={SMALL_ICON}><Icon icon={icon} /></span> : null}
      {children}
    </button>
  );
}

/**
 * The timeline: a center rail with one node per visit. From 640px up, scheduled and completed visits sit on the
 * start side and missed and cancelled ones branch to the end side; below 640px every card sits after a start-side rail.
 */
export function AppointmentChain({ label, children }: { label: string; children?: ReactNode }) {
  return (
    <ol
      aria-label={label}
      className="relative m-0 mx-auto flex w-full max-w-[56rem] list-none flex-col p-0 before:pointer-events-none before:absolute before:start-[calc(50%-1px)] before:top-[1.4rem] before:bottom-[1.4rem] before:z-0 before:w-0.5 before:bg-appt-rail max-sm:before:start-[0.625rem]"
    >
      {children}
    </ol>
  );
}

/**
 * One visit (.pac-node + .pac-card): the status dot on the rail and the card. The card is white with the card shadow;
 * a missed visit has a red border and tint, a cancelled one a grey fill, a past one a near-white fill (it wins over the
 * missed and cancelled tints, as the Filament cascade has it), and today's visit an accent border and ring.
 */
export function AppointmentChainNode({
  status,
  today = false,
  past = false,
  date,
  time,
  flag,
  badges,
  meta,
  action,
  notes,
}: {
  status: string;
  today?: boolean;
  past?: boolean;
  /** The bold date, usually a <time>. */
  date: ReactNode;
  /** The muted start time beside it. */
  time?: ReactNode;
  /** An AppointmentFlag. */
  flag?: ReactNode;
  /** AppointmentStatusPill and AppointmentTypeBadge, on the end side of the first row. */
  badges?: ReactNode;
  /** AppointmentMeta items. */
  meta?: ReactNode;
  /** An AppointmentManageButton. */
  action?: ReactNode;
  notes?: ReactNode;
}) {
  const end = branches(status);
  const fill = past ? 'bg-appt-card-past' : status === 'missed' ? 'bg-appt-card-missed' : status === 'cancelled' ? 'bg-band' : 'bg-card';
  const border = today ? 'border-primary-border-strong' : status === 'missed' ? 'border-appt-card-missed-border' : 'border-border';

  return (
    <li
      data-status={status}
      data-side={end ? 'end' : 'start'}
      className="relative z-[1] grid grid-cols-[minmax(0,1fr)_1.25rem_minmax(0,1fr)] items-start gap-[0.85rem] pb-[1.15rem] last:pb-0 max-sm:grid-cols-[1.25rem_minmax(0,1fr)]"
    >
      <div aria-hidden="true" className="relative z-[1] col-start-2 row-start-1 flex items-start justify-center max-sm:col-start-1">
        <span
          className={cn(
            'relative z-[1] shrink-0 rounded-full border-2 border-appt-dot-border',
            today ? 'mt-[0.95rem] size-[0.9rem]' : 'mt-[1.05rem] size-3',
            isStatus(status) ? DOT[status] : DOT_OTHER,
          )}
        />
      </div>
      <article
        className={cn(
          'row-start-1 min-w-0 rounded-[0.875rem] border px-[1.05rem] py-[0.95rem] transition-[border-color,box-shadow] duration-150 max-sm:col-start-2 dark:border-border dark:bg-card dark:shadow-none',
          end ? 'col-start-3' : 'col-start-1',
          fill,
          border,
          today ? 'shadow-[0_0_0_1px_var(--appt-today-ring),var(--shadow-card)]' : 'shadow-card',
        )}
      >
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="flex min-w-0 flex-wrap items-baseline gap-x-[0.55rem] gap-y-[0.4rem]">
            <span className="text-[0.9375rem] font-semibold tracking-[-0.01em] text-foreground">{date}</span>
            {time !== undefined && time !== null && time !== '' ? <span className="text-[0.8125rem] font-semibold text-muted-foreground">{time}</span> : null}
            {flag}
          </div>
          {badges !== undefined ? <div className="flex flex-wrap justify-end gap-[0.35rem] max-sm:justify-start">{badges}</div> : null}
        </div>
        {meta !== undefined || action !== undefined ? (
          <div className="mt-[0.65rem] flex items-center justify-between gap-[0.65rem]">
            <div className="flex min-w-0 flex-wrap items-center gap-x-[0.85rem] gap-y-[0.45rem]">{meta}</div>
            {action}
          </div>
        ) : null}
        {notes !== undefined && notes !== null && notes !== '' ? (
          <p className="mt-[0.7rem] mb-0 border-t border-appt-divider pt-[0.65rem] text-[0.8125rem] leading-[1.45] whitespace-pre-line text-appt-notes-foreground">{notes}</p>
        ) : null}
      </article>
    </li>
  );
}
