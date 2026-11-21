import type { ReactNode } from 'react';
import { ChevronLeftIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Progress } from '@/lib/booking/types';
import { BookingLink } from '../BookingLayout';

/** The step heading class of every booking screen (partials/progress, landing, taken...). */
export const BOOKING_H1 = 'text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold';

/** A step's title, with its one-line lead under it. */
export function BookingTitle({ title, lead, center = false }: { title: ReactNode; lead?: ReactNode; center?: boolean }) {
  return (
    <div className={`flex flex-col gap-1 ${center ? 'items-center text-center' : ''}`}>
      <h1 className="m-0 text-[clamp(1.375rem,6vw,1.75rem)] leading-tight font-bold text-balance">{title}</h1>
      {lead ? <p className="m-0 max-w-md text-muted-foreground">{lead}</p> : null}
    </div>
  );
}

/** Top of every step after the first: Back, "Step 2 of 6", a thin bar, then the title (partials/progress). */
export function BookingProgress({ progress, title, lead }: { progress: Progress; title: ReactNode; lead?: ReactNode }) {
  const { t } = useT();
  const stepOf = t('booking.step_of', { current: progress.step, total: progress.total });

  return (
    <div className="mb-5 sm:mb-6" data-booking-progress>
      <div className="mb-1 flex items-center justify-between gap-3">
        <BookingLink href={progress.back} className="tlb-link tlb-tap -ms-2 gap-1 ps-2 pe-3 font-semibold no-underline">
          <ChevronLeftIcon className="size-4 rtl:rotate-180" aria-hidden="true" />
          {t('booking.back')}
        </BookingLink>
        <p className="m-0 text-sm font-semibold whitespace-nowrap text-tl-muted">{stepOf}</p>
      </div>
      <progress className="tlb-progress" max={progress.total} value={progress.step} aria-label={stepOf} />
      <h1 className={`mt-4 mb-0 ${BOOKING_H1} sm:mt-5`}>{title}</h1>
      {lead ? <p className="mt-2 mb-0 text-tl-muted">{lead}</p> : null}
    </div>
  );
}
