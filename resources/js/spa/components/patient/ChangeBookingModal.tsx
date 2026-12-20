import { useLayoutEffect, useRef, useState } from 'react';
import { CalendarCheckIcon } from '@/components/common/icons';
import { VisitSummary } from './VisitList';
import { Alert } from '@/components/common/Alert';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { FormModal } from '@/components/common/modal/FormModal';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { useBookingDays, useBookingSlots, useChangeBooking, type BookingRow } from '@/lib/api/patient/booking';
import { t } from '@/lib/i18n/t';

/**
 * "Change time" for a confirmed booking in the patient account. Same place, a new day and time; the server
 * applies the manage link's rules and moves the one appointment, so the patient never holds none or two.
 * A time that was just taken keeps the old one and the dialog stays open to pick again.
 */
export function ChangeBookingModal({ row, onClose }: { row: BookingRow & { change: NonNullable<BookingRow['change']> }; onClose: () => void }) {
  const [date, setDate] = useState('');
  const [time, setTime] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const change = useChangeBooking();
  const days = useBookingDays(row.change.therapistId, row.change.locationId);
  const slots = useBookingSlots(row.change.therapistId, row.change.locationId, date);

  const selected = slots.data?.slots.find((slot) => slot.start === time);
  const valid = Boolean(selected && days.data?.some((item) => item.date === date) && !(date === row.change.date && time === row.change.time));
  // Reveal the new time above the footer without scrolling the selected slot out of view.
  const selectionRef = useRef<HTMLOutputElement>(null);
  useLayoutEffect(() => {
    const summary = selectionRef.current;
    const body = summary?.closest<HTMLElement>('[data-modal-body]');
    const slot = body?.querySelector('[role="radio"][aria-checked="true"]');
    if (!summary || !body || !slot) return;
    const bounds = body.getBoundingClientRect();
    const overlap = summary.getBoundingClientRect().bottom + 12 - bounds.bottom;
    const room = slot.getBoundingClientRect().top - bounds.top - 6;
    if (overlap > 0 && room > 0) body.scrollTop += Math.min(overlap, room);
  }, [time]);

  const save = () => {
    if (!valid || date === '' || time === null || change.isPending) {
      return;
    }
    change.mutate(
      { requestId: row.requestId, locationId: row.change.locationId, date, time },
      {
        onSuccess: (result) => {
          if (result.retry) {
            setTime(null);
            setNotice(result.title);
            return;
          }
          onClose();
        },
      },
    );
  };

  return (
    <FormModal
      title={t('patient.book_appointment_page.change_title')}
      restoreFocus
      contentClassName="rounded-(--care-radius) bg-(--care-panel) border-(--care-line) max-h-[92dvh] wrap-anywhere [&_[data-slot=dialog-title]]:text-[1.08rem] [&>div:first-child]:items-center [&>div:first-child]:px-4 [&>div:first-child]:py-3"
      bodyClassName="px-4 text-(--care-ink)"
      footerClassName="p-4 gap-2 bg-(--care-panel) [&_button]:min-h-12 [&_button]:h-auto [&_button]:rounded-xl [&_button]:whitespace-normal [&_button]:text-[0.95rem] max-sm:[&_button]:flex-auto"
      dialogId="patient-booking-change"
      open
      onClose={onClose}
      locked={change.isPending}
      busy={change.isPending}
      busyLabel={t('patient.book_appointment_page.saving')}
      submitLabel={t('patient.book_appointment_page.save_change')}
      submitDisabled={!valid}
      onSubmit={save}
    >
      <fieldset disabled={change.isPending} className="flex min-w-0 flex-col gap-3 [&_label]:text-[0.95rem] [&_label]:font-bold" data-change-booking>
        <VisitSummary row={row} changing />
        <p className="text-[0.94rem] text-(--care-secondary) leading-relaxed border-t border-(--care-line) pt-3">
          {t('patient.book_appointment_page.change_lead')}
        </p>
        <Field id="booking-change-date" label={t('patient.book_appointment_page.new_day')}>
          {days.isPending ? (
            <output>{t('patient.mobile.loading')}</output>
          ) : days.isError && days.data === undefined ? (
            <ErrorState size="compact" onRetry={() => void days.refetch()} retrying={days.isFetching} />
          ) : days.data !== undefined && days.data.length === 0 ? (
            <Text>{t('patient.book_appointment_page.no_days')}</Text>
          ) : (
            <Select
              id="booking-change-date"
              value={date}
              onChange={(event) => {
                setDate(event.target.value);
                setTime(null);
                setNotice(null);
              }}
            >
              <option value="">{t('patient.book_appointment_page.pick_day')}</option>
              {(days.data ?? []).map((day) => (
                <option key={day.date} value={day.date}>
                  {day.label}
                </option>
              ))}
            </Select>
          )}
        </Field>
        {date && slots.isPending ? <output>{t('patient.mobile.loading')}</output> : null}
        {date !== '' && slots.isError && slots.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void slots.refetch()} retrying={slots.isFetching} />
        ) : null}
        {date !== '' && slots.data !== undefined ? (
          slots.data.slots.length === 0 ? (
            <Text>{t('patient.book_appointment_page.no_times')}</Text>
          ) : (
            <div className="grid grid-cols-1 gap-2">
              <strong className="text-[0.95rem]">{t('patient.book_appointment_page.available_times')}</strong>
              <SegmentedControl
                label={t('patient.book_appointment_page.available_times')}
                value={time ?? ''}
                options={slots.data.slots.map((slot) => ({ value: slot.start, label: slot.label }))}
                onChange={(value) => {
                  setTime(value);
                  setNotice(null);
                }}
              />
            </div>
          )
        ) : null}
        {selected && valid ? (
          <output ref={selectionRef} className="flex items-center gap-2.5 rounded-xl bg-(--care-mint) text-(--care-good) p-3">
            <CalendarCheckIcon aria-hidden="true" className="size-5 shrink-0" />
            <strong className="text-[0.95rem]">
              {days.data?.find((item) => item.date === date)?.label} · <bdi>{selected.label}</bdi>
              {slots.data?.zone && (
                <>
                  {' '}
                  · <bdi>{slots.data.zone === row.zone ? row.zoneLabel || row.zone : slots.data.zone}</bdi>
                </>
              )}
            </strong>
          </output>
        ) : null}
        {notice ? <Alert tone="warning">{notice}</Alert> : null}
      </fieldset>
    </FormModal>
  );
}
