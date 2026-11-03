import type { ReactNode } from 'react';
import { ChevronLeftIcon } from '@/components/common/icons';
import { Meter } from '@/components/common/Meter';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Progress } from '@/lib/booking/types';
import { BookingLink } from '../BookingLayout';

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
    <div className="mb-5 flex flex-col gap-1 sm:mb-6" data-booking-progress>
      <div className="flex items-center justify-between gap-3">
        <BookingLink href={progress.back}>
          <span className="inline-flex items-center gap-1 rtl:[&_svg]:rotate-180">
            <ChevronLeftIcon aria-hidden="true" />
            {t('booking.back')}
          </span>
        </BookingLink>
        <p className="m-0 text-sm font-semibold whitespace-nowrap text-muted-foreground">{stepOf}</p>
      </div>
      <Meter value={(progress.step / Math.max(1, progress.total)) * 100} label={stepOf} valueText={stepOf} />
      <div className="mt-4 sm:mt-5">
        <BookingTitle title={title} lead={lead} />
      </div>
    </div>
  );
}
