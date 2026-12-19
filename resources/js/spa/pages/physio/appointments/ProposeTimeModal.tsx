import { useEffect } from 'react';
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
    empty: () => ({ date: '', time: '' }),
    variables: (fields, target: BookingRequestRow | null) => ({ id: target?.id ?? '', date: fields.date || (times.data?.date ?? ''), time: fields.time }),
    onSaved: () => {
      onClose();
      onProposed();
    },
  });
  const times = useProposalTimes(form.open ? (form.target?.id ?? '') : '', form.fields.date);
  const openWith = form.openWith;

  useEffect(() => {
    if (row !== null) openWith({ date: '', time: '' }, row);
    // Only a newly picked row opens the dialog; openWith is a new function on every render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [row]);

  const error = axiosFieldErrors(propose.error).request ?? (times.isError ? axiosFieldErrors(times.error).request : undefined);
  const slots = times.data?.slots ?? [];

  return (
    <FormModal
      title={t('physio.appointments_page.proposal_title')}
      subtitle={t('physio.appointments_page.proposal_lead')}
      dialogId="brs-propose"
      submitLabel={t('physio.appointments_page.proposal_send')}
      busyLabel={t('physio.appointments_page.proposal_sending')}
      submitDisabled={form.fields.time === ''}
      {...form.modal}
      onClose={() => {
        form.close();
        onClose();
      }}
    >
      <Field id="propose-day" label={t('physio.appointments_page.proposal_day')}>
        <Select id="propose-day" value={form.fields.date || (times.data?.date ?? '')} onChange={(event) => form.set({ date: event.target.value, time: '' })}>
          {(times.data?.days ?? []).map((day) => <option key={day.value} value={day.value}>{day.label}</option>)}
        </Select>
      </Field>
      <Field id="propose-time" label={t('physio.appointments_page.proposal_slot')}>
        <Select id="propose-time" value={form.fields.time} onChange={(event) => form.set({ time: event.target.value })}>
          <option value="">{t('physio.appointments_page.proposal_pick_slot')}</option>
          {slots.map((slot) => <option key={slot.value} value={slot.value}>{slot.label}</option>)}
        </Select>
      </Field>
      {times.data && slots.length === 0 ? <Text role="status">{t('physio.appointments_page.proposal_none')}</Text> : null}
      {error ? <Text role="alert" tone="danger" weight="semibold">{error}</Text> : null}
    </FormModal>
  );
}
