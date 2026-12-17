import { useState } from 'react';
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

  const save = () => {
    if (date === '' || time === null || change.isPending) {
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
      subtitle={t('patient.book_appointment_page.change_lead')}
      dialogId="patient-booking-change"
      open
      onClose={onClose}
      locked={change.isPending}
      busy={change.isPending}
      busyLabel={t('patient.book_appointment_page.saving')}
      submitLabel={t('patient.book_appointment_page.save_change')}
      onSubmit={save}
    >
      <div className="flex flex-col gap-4" data-change-booking>
        {row.when ? <Text tone="muted">{t('patient.book_appointment_page.change_now', { when: row.when })}</Text> : null}
        <Field id="booking-change-date" label={t('patient.book_appointment_page.new_day')}>
          {days.isError && days.data === undefined ? (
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
        {date !== '' && slots.isError && slots.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void slots.refetch()} retrying={slots.isFetching} />
        ) : null}
        {date !== '' && slots.data !== undefined ? (
          slots.data.slots.length === 0 ? (
            <Text>{t('patient.book_appointment_page.no_times')}</Text>
          ) : (
            <SegmentedControl
              label={t('patient.book_appointment_page.available_times')}
              value={time ?? ''}
              options={slots.data.slots.map((slot) => ({ value: slot.start, label: slot.label }))}
              onChange={(value) => {
                setTime(value);
                setNotice(null);
              }}
            />
          )
        ) : null}
        {notice ? <Alert tone="warning">{notice}</Alert> : null}
      </div>
    </FormModal>
  );
}
