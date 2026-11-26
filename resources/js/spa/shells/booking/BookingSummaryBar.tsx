import { useT } from '@/lib/i18n/I18nProvider';
import type { ChosenSlot } from '@/lib/booking/types';
import { BookingLink } from '../BookingLayout';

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
    <section className="tlb-slotbar" aria-label={t('booking.summary.label')} data-slot-summary>
      <div className="min-w-0 py-1">
        <p className="tlb-slotbar__when">{t('booking.summary.when', { day: slot.day, time: slot.time })}</p>
        <p className="tlb-slotbar__where">{second}</p>
      </div>
      <BookingLink href={slot.changeUrl} label={t('booking.summary.change_label')} className="tlb-link tlb-tap flex-none px-3 font-semibold" data-summary-change>
        {t('booking.summary.change')}
      </BookingLink>
    </section>
  );
}
