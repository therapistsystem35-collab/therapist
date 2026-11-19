import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Building2Icon, HouseIcon } from './icons';

/*
 * The small pills of the Filament physio appointment screens (styles/appointment-palette.css):
 * status pill, type badge, location chip and payment pill.
 */

/** The display status of a visit (PatientAppointmentsResource `status_value`). Anything else is drawn grey. */
export type AppointmentStatus = 'scheduled' | 'completed' | 'missed' | 'cancelled';

export const APPOINTMENT_PILL: Record<AppointmentStatus, string> = {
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

export function isAppointmentStatus(value: string): value is AppointmentStatus {
  return value === 'scheduled' || value === 'completed' || value === 'missed' || value === 'cancelled';
}

/** A visit's status pill (.d-status-pill): 11px semibold on its status tint. */
export function AppointmentStatusPill({ status, children }: { status: string; children?: ReactNode }) {
  return (
    <span
      data-slot="appointment-status"
      data-status={status}
      className={cn(
        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] leading-[1.4] font-semibold',
        isAppointmentStatus(status) ? APPOINTMENT_PILL[status] : TYPE_OTHER,
      )}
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

/** Where a visit takes place (.dc-location-chip): the clinic or a private location, with its glyph. */
export function LocationChip({ kind, children }: { kind: 'clinic' | 'private'; children?: ReactNode }) {
  const Glyph = kind === 'private' ? HouseIcon : Building2Icon;

  return (
    <span
      data-slot="location-chip"
      data-kind={kind}
      className="inline-flex items-center gap-[5px] rounded-[6px] bg-location-chip px-2 py-0.5 text-[11px] font-semibold text-location-chip-foreground"
    >
      <Glyph aria-hidden="true" className="size-[13px] text-location-chip-icon" />
      {children}
    </span>
  );
}

const PAYMENT = {
  session: {
    base: 'rounded-[20px] px-3 py-1 text-xs',
    paid: 'bg-payment-paid text-payment-paid-foreground',
    unpaid: 'bg-payment-unpaid text-payment-unpaid-foreground',
  },
  day: {
    base: 'flex-none rounded-full px-2 py-0.5 text-[10px] font-semibold whitespace-nowrap',
    paid: 'bg-appt-day-paid text-appt-day-paid-foreground',
    unpaid: 'bg-appt-day-unpaid text-appt-day-unpaid-foreground',
  },
} as const;

/** Paid / not paid: the `session` pill on the session detail, the small `day` pill on an appointment's session rows. */
export function PaymentPill({
  paid,
  size = 'session',
  title,
  children,
}: {
  paid: boolean;
  size?: 'session' | 'day';
  title?: string;
  children?: ReactNode;
}) {
  const style = PAYMENT[size];

  return (
    <span
      data-slot="payment-pill"
      data-paid={paid ? 'true' : 'false'}
      title={title}
      className={cn('inline-flex items-center', style.base, paid ? style.paid : style.unpaid)}
    >
      {children}
    </span>
  );
}
