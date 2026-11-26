import type { ReactNode } from 'react';
import { ChevronLeftIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Progress } from '@/lib/booking/types';
import { BookingLink } from '../BookingLayout';

/** The step heading class of every booking screen (partials/progress, landing, taken...). Size and tracking live in .tlb-h1. */
export const BOOKING_H1 = 'tlb-h1';

/** Top of every step after the first: Back, "Step 2 of 4: Day and time", a 6px bar, then the title (partials/progress). */
export function BookingProgress({ progress, title, lead, above }: { progress: Progress; title: ReactNode; lead?: ReactNode; above?: ReactNode }) {
  const { t } = useT();
  const stepOf = progress.key
    ? t('booking.step_named', { current: progress.step, total: progress.total, name: t(`booking.steps.${progress.key}`) })
    : t('booking.step_of', { current: progress.step, total: progress.total });

  return (
    <div className="mb-6" data-booking-progress>
      <div className="mb-1 flex items-center justify-between gap-3">
        <BookingLink href={progress.back} className="tlb-link tlb-tap -ms-2 gap-1 ps-2 pe-3 font-semibold no-underline">
          <ChevronLeftIcon className="size-4 rtl:rotate-180" aria-hidden="true" />
          {t('booking.back')}
        </BookingLink>
        <p className="m-0 min-w-0 text-end text-sm font-semibold text-tl-muted">{stepOf}</p>
      </div>
      <div className="tlb-progress" role="progressbar" aria-valuemin={1} aria-valuemax={progress.total} aria-valuenow={progress.step} aria-label={stepOf}>
        {Array.from({ length: progress.total }, (_, index) => (
          <span key={index} data-filled={index < progress.step ? '' : undefined} />
        ))}
      </div>
      {above}
      <h1 className={`mt-5 mb-2 ${BOOKING_H1}`}>{title}</h1>
      {lead ? <p className="mt-0 mb-0 text-base text-tl-muted">{lead}</p> : null}
    </div>
  );
}
