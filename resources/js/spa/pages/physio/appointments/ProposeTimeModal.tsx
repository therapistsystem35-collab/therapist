import { useEffect } from 'react';
import { Alert } from '@/components/common/Alert';
import { BookingTimeOptions } from '@/components/common/appointments/BookingTimeOptions';
import { BookingTimeSummary } from '@/components/common/appointments/BookingTimeSummary';
import { Button } from '@/components/common/Button';
import { Icon, InfoIcon, SendIcon, TriangleAlertIcon } from '@/components/common/icons';
import { Field } from '@/components/common/Field';
import { FormModal } from '@/components/common/modal/FormModal';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { axiosFieldErrors } from '@/lib/api/errors';
import { useProposalTimes, useProposeBookingTime, type BookingRequestRow } from '@/lib/api/physio/appointments';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * "Propose another time" on a booking request: a day, then one of the times the public booking page would
 * offer on it. Open while `row` is set.
 */
export function ProposeTimeModal({ row, onClose, onProposed }: { row: BookingRequestRow | null; onClose: () => void; onProposed: () => void }) {
  const { t } = useT();
  const propose = useProposeBookingTime();
  const form = useFormModal(propose, {
    empty: () => ({ date: '', time: '', slotDate: '' }),
    variables: (fields, target: BookingRequestRow | null) => ({ id: target?.id ?? '', date: fields.slotDate, time: fields.time }),
    onSaved: () => {
      onClose();
      onProposed();
    },
  });
  const times = useProposalTimes(form.open ? (form.target?.id ?? '') : '', form.fields.date);
  const openWith = form.openWith;

  useEffect(() => {
    if (row !== null) openWith({ date: '', time: '', slotDate: '' }, row);
    // Only a newly picked row opens the dialog; openWith is a new function on every render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [row]);

  const days = times.data?.days ?? [];
  const date = times.data?.date ?? '';
  const slots = times.data?.slots ?? [];
  // A refresh can change the available days as well as the times on the selected day.
  const selected = !times.isError && date !== '' && form.fields.slotDate === date
    && slots.some((slot) => slot.value === form.fields.time);
  const error = form.errors.request ?? form.errors.time ?? form.errors.date;
  const status = times.isPending || times.isPlaceholderData
    ? t('physio.appointments_page.proposal_loading')
    : t(days.length > 1 ? 'physio.appointments_page.proposal_none' : 'physio.appointments_page.proposal_no_days');

  return (
    <FormModal
      title={t('physio.appointments_page.proposal_title')}
      headerTone="subtle"
      dialogId="brs-propose"
      submitLabel={<><Icon icon={SendIcon} />{t('physio.appointments_page.proposal_send')}</>}
      busyLabel={t('physio.appointments_page.proposal_sending')}
      submitDisabled={!selected}
      dirty={form.fields.date !== '' || form.fields.time !== ''}
      {...form.modal}
      onClose={() => {
        form.close();
        onClose();
      }}
    >
      {form.target && <BookingTimeSummary row={form.target} />}
      {times.isError ? (
        <div className="flex flex-col gap-2">
          <Alert tone="danger" icon={TriangleAlertIcon}>
            {axiosFieldErrors(times.error).request ?? t('physio.appointments_page.proposal_load_failed')}
          </Alert>
          <Button variant="secondary" busy={times.isFetching} onClick={() => void times.refetch()}>{t('kit.error_state.retry')}</Button>
        </div>
      ) : (
        <>
          {days.length > 0 && (
            <Field id="propose-day" label={t('physio.appointments_page.proposal_day')}>
              <Select id="propose-day" value={date} disabled={form.pending} onChange={(event) => {
                propose.reset();
                form.set({ date: event.target.value, time: '', slotDate: '' });
              }}>
                {days.map((day) => <option key={day.value} value={day.value}>{day.label}</option>)}
              </Select>
            </Field>
          )}
          {slots.length > 0 ? (
            <BookingTimeOptions
              key={date}
              label={t('physio.appointments_page.proposal_slot')}
              slots={slots}
              value={selected ? form.fields.time : ''}
              disabled={form.pending}
              onChange={(time) => {
                propose.reset();
                form.set({ time, slotDate: date });
              }}
            />
          ) : (
            <output><Text as="span" tone="muted">{status}</Text></output>
          )}
          {slots.length > 0 && (
            <div className="flex items-start gap-2">
              <Icon icon={InfoIcon} />
              <Text size="label" tone="muted">
                {t(form.target?.proposal ? 'physio.appointments_page.proposal_replacing' : 'physio.appointments_page.proposal_lead')}
              </Text>
            </div>
          )}
        </>
      )}
      {error ? <Alert tone="danger" icon={TriangleAlertIcon}>{error}</Alert> : null}
      {!error && times.isSuccess && form.fields.time && !selected && slots.length > 0 && (
        <Text role="alert" tone="danger">{t('physio.appointments_page.proposal_expired_slot')}</Text>
      )}
    </FormModal>
  );
}
