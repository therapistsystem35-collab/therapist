import { useT } from '@/lib/i18n/I18nProvider';
import type { ChosenSlot } from '@/lib/booking/types';
import { cn } from '@/lib/cn';
import { bookingSlotBarClass, bookingTapLinkClass } from '@/lib/booking/classes';
import { BookingLink } from './BookingLink';

/**
 * The chosen slot as one compact card, for the steps after the time step: "Wed 4 Nov, 10:00 AM" over
 * "60 min, Hamra Clinic", with a Change link back to the time step. Review keeps its full summary list.
 */
export function BookingSummaryBar({ slot }: { slot: ChosenSlot | null | undefined }) {
  const { t } = useT();

  if (!slot) {
    return null;
  }

  const minutes = t('booking.minutes', { count: slot.duration });
  const second = slot.location ? t('booking.summary.duration_place', { duration: minutes, place: slot.location }) : minutes;

  return (
    <section className={bookingSlotBarClass} aria-label={t('booking.summary.label')} data-slot-summary>
      <div className="min-w-0 py-1">
        <p className="m-0 text-tl-text text-[0.9375rem] font-bold leading-[1.4]">{t('booking.summary.when', { day: slot.day, time: slot.time })}</p>
        <p className="m-0 text-tl-muted text-[0.8125rem] leading-[1.4]">{second}</p>
      </div>
      <BookingLink href={slot.changeUrl} label={t('booking.summary.change_label')} className={cn(bookingTapLinkClass, 'flex-none px-3 font-semibold')} data-summary-change>
        {t('booking.summary.change')}
      </BookingLink>
    </section>
  );
}
