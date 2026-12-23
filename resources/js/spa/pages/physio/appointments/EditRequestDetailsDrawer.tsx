import { useEffect, useState, type FormEvent } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Drawer } from '@/components/common/Drawer';
import { Field } from '@/components/common/Field';
import { TriangleAlertIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { axiosFieldErrors } from '@/lib/api/errors';
import { useEditBookingRequestDetails, type BookingRequestRow } from '@/lib/api/physio/appointments';
import { useT } from '@/lib/i18n/I18nProvider';

const FORM = 'brs-details';
const EMPTY = { full_name: '', booking_for: '', guardian_name: '' };

/** Corrects who a pending new patient request is for, over the requests drawer. Open while `row` is set. */
export function EditRequestDetailsDrawer({ row, onClose, onSaved }: { row: BookingRequestRow | null; onClose: () => void; onSaved: () => void }) {
  const { t } = useT();
  const edit = useEditBookingRequestDetails();
  const [fields, setFields] = useState(EMPTY);
  const details = row?.editDetails ?? null;
  const reset = edit.reset;

  useEffect(() => {
    reset();
    if (details) setFields({ full_name: details.fullName, booking_for: details.bookingFor, guardian_name: details.guardianName ?? '' });
    // Only a newly picked row fills the form; a refetch must not overwrite what is being typed.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [row]);

  const errors = axiosFieldErrors(edit.error);
  // A request for the person booking has no guardian.
  const forSomeoneElse = fields.booking_for !== 'me';
  const set = (patch: Partial<typeof EMPTY>): void => setFields((current) => ({ ...current, ...patch }));
  const save = (event: FormEvent): void => {
    event.preventDefault();
    if (row === null) return;
    edit.mutate({ id: row.id, ...fields }, {
      onSuccess: () => {
        onClose();
        onSaved();
      },
    });
  };

  return (
    <Drawer
      title={t('physio.appointments_page.edit_details')}
      open={details !== null}
      onClose={onClose}
      locked={edit.isPending}
      footer={(
        <>
          <Button variant="secondary" type="button" disabled={edit.isPending} onClick={onClose}>{t('physio.appointments_page.cancel')}</Button>
          <Button writes type="submit" form={FORM} busy={edit.isPending} busyLabel={t('physio.appointments_page.saving')}>{t('physio.appointments_page.save')}</Button>
        </>
      )}
    >
      <form id={FORM} className="flex flex-col gap-4" onSubmit={save} noValidate>
        {errors.request ? <Alert tone="danger" icon={TriangleAlertIcon}>{errors.request}</Alert> : null}
        <Field id="details-name" label={t('physio.appointments_page.patient_name')} required error={errors.full_name}>
          <Input id="details-name" dir="auto" value={fields.full_name} maxLength={150} onChange={(event) => set({ full_name: event.target.value })} />
        </Field>
        <Field id="details-relationship" label={t('physio.appointments_page.request_relationship')} required error={errors.booking_for}>
          <Select id="details-relationship" value={fields.booking_for} onChange={(event) => set({ booking_for: event.target.value })}>
            {(details?.options ?? []).map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
          </Select>
        </Field>
        {forSomeoneElse && details?.guardianName != null ? (
          <Field id="details-guardian" label={t('physio.appointments_page.guardian_name')} required error={errors.guardian_name}>
            <Input id="details-guardian" dir="auto" value={fields.guardian_name} maxLength={150} onChange={(event) => set({ guardian_name: event.target.value })} />
          </Field>
        ) : null}
        {forSomeoneElse && details?.guardianNote ? <Text size="label" tone="muted">{details.guardianNote}</Text> : null}
        <Field id="details-phone" label={t(forSomeoneElse ? 'physio.appointments_page.guardian_phone' : 'physio.appointments_page.phone')} hint={t('physio.appointments_page.guardian_phone_hint')}>
          <Input id="details-phone" dir="ltr" value={row?.phone ?? ''} readOnly />
        </Field>
      </form>
    </Drawer>
  );
}
