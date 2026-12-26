import { useEffect, useState, type FormEvent } from 'react';
import { Alert } from '@/components/common/Alert';
import { BookingTimeOptions } from '@/components/common/appointments/BookingTimeOptions';
import { Button } from '@/components/common/Button';
import { Drawer } from '@/components/common/Drawer';
import { Field } from '@/components/common/Field';
import { Icon, InfoIcon, TriangleAlertIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { axiosFieldErrors } from '@/lib/api/errors';
import { useEditBookingRequestDetails, useProposalTimes, type BookingRequestRow } from '@/lib/api/physio/appointments';
import { useT } from '@/lib/i18n/I18nProvider';

const FORM = 'brs-details';
const EMPTY = { full_name: '', booking_for: '', guardian_name: '', date: '', time: '' };

type Props = {
  row: BookingRequestRow | null;
  onClose: () => void;
  onSaved: () => void;
  onPropose: (row: BookingRequestRow) => void;
};

/**
 * Corrects an open request, over the requests drawer: who it is for (new patients) and its day and time
 * (while pending; a waiting one changes its time through "Edit time"). Open while `row` is set.
 */
export function EditRequestDetailsDrawer({ row, onClose, onSaved, onPropose }: Props) {
  const { t } = useT();
  const edit = useEditBookingRequestDetails();
  const [fields, setFields] = useState(EMPTY);
  const details = row?.editDetails ?? null;
  const reset = edit.reset;

  useEffect(() => {
    reset();
    if (details) {
      setFields({
        full_name: details.fullName ?? '',
        booking_for: details.bookingFor ?? '',
        guardian_name: details.guardianName ?? '',
        date: details.date ?? '',
        time: details.time ?? '',
      });
    }
    // Only a newly picked row fills the form; a refetch must not overwrite what is being typed.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [row]);

  const errors = axiosFieldErrors(edit.error);
  const names = details?.fullName != null;
  const currentDay = details?.date ?? '';
  const movable = currentDay !== '';
  const waiting = Boolean(row?.proposal);
  const times = useProposalTimes(movable ? (row?.id ?? '') : '', fields.date === currentDay ? '' : fields.date);
  const loading = times.isPending || times.isPlaceholderData;
  // The server answers another day when the picked one filled up meanwhile: those are not its times.
  const offered = !times.isError && !loading && times.data?.date === fields.date ? times.data.slots : [];
  // The current day and time are always there to go back to, whatever the server still offers.
  const slots = fields.date === currentDay && details?.time
    ? [...offered, { value: details.time, label: row?.timeLabel ?? '' }].sort((a, b) => a.value.localeCompare(b.value))
    : offered;
  const offeredDays = times.data?.days ?? [];
  const days = offeredDays.some((day) => day.value === currentDay)
    ? offeredDays
    : [...offeredDays, { value: currentDay, label: row?.dateLabel ?? '' }].sort((a, b) => a.value.localeCompare(b.value));
  const moved = movable && (fields.date !== currentDay || fields.time !== details?.time);
  const unpicked = moved && !slots.some((slot) => slot.value === fields.time);
  // A request for the person booking has no guardian.
  const forSomeoneElse = fields.booking_for !== 'me';
  const set = (patch: Partial<typeof EMPTY>): void => setFields((current) => ({ ...current, ...patch }));
  const pick = (patch: Partial<typeof EMPTY>): void => {
    edit.reset();
    set(patch);
  };
  const save = (event: FormEvent): void => {
    event.preventDefault();
    if (row === null || unpicked) return;
    edit.mutate({
      id: row.id,
      ...(names ? { full_name: fields.full_name, booking_for: fields.booking_for, guardian_name: fields.guardian_name } : {}),
      ...(moved ? { date: fields.date, time: fields.time } : {}),
    }, {
      onSuccess: () => {
        onClose();
        onSaved();
      },
    });
  };
  const timeError = errors.time ?? errors.date;

  return (
    <Drawer
      title={t('physio.appointments_page.edit_details')}
      open={details !== null}
      onClose={onClose}
      locked={edit.isPending}
      footer={(
        <>
          <Button variant="secondary" type="button" disabled={edit.isPending} onClick={onClose}>{t('physio.appointments_page.cancel')}</Button>
          {names || movable ? (
            <Button writes type="submit" form={FORM} disabled={unpicked} busy={edit.isPending} busyLabel={t('physio.appointments_page.saving')}>{t('physio.appointments_page.save')}</Button>
          ) : null}
        </>
      )}
    >
      <form id={FORM} className="flex flex-col gap-4" onSubmit={save} noValidate>
        {errors.request ? <Alert tone="danger" icon={TriangleAlertIcon}>{errors.request}</Alert> : null}
        {names ? (
          <>
            <Field id="details-name" label={t('physio.appointments_page.patient_name')} required error={errors.full_name}>
              <Input id="details-name" dir="auto" value={fields.full_name} maxLength={150} onChange={(event) => set({ full_name: event.target.value })} />
            </Field>
            <Field id="details-relationship" label={t('physio.appointments_page.request_relationship')} required error={errors.booking_for}>
              <Select id="details-relationship" value={fields.booking_for} disabled={waiting} onChange={(event) => set({ booking_for: event.target.value })}>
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
          </>
        ) : (
          <Text size="label" tone="muted">{t('physio.appointments_page.edit_name_from_record')}</Text>
        )}
        {movable ? (
          <>
            <Text size="label">{t('physio.appointments_page.edit_current_time', { time: `${row?.dateLabel} · ${row?.timeLabel}` })}</Text>
            <Field id="details-day" label={t('physio.appointments_page.edit_day')}>
              <Select id="details-day" value={fields.date} disabled={edit.isPending} onChange={(event) => {
                const date = event.target.value;
                pick({ date, time: date === currentDay ? (details?.time ?? '') : '' });
              }}>
                {days.map((day) => <option key={day.value} value={day.value}>{day.label}</option>)}
              </Select>
            </Field>
            {slots.length > 0 ? (
              <BookingTimeOptions
                key={fields.date}
                label={t('physio.appointments_page.proposal_slot')}
                slots={slots}
                value={fields.time}
                disabled={edit.isPending}
                onChange={(time) => pick({ time })}
              />
            ) : null}
            {times.isError ? (
              <div className="flex flex-col gap-2">
                <Alert tone="danger" icon={TriangleAlertIcon}>
                  {axiosFieldErrors(times.error).request ?? t('physio.appointments_page.proposal_load_failed')}
                </Alert>
                <Button variant="secondary" type="button" busy={times.isFetching} onClick={() => void times.refetch()}>{t('kit.error_state.retry')}</Button>
              </div>
            ) : offered.length === 0 ? (
              <output>
                <Text as="span" tone="muted">
                  {loading
                    ? t('physio.appointments_page.proposal_loading')
                    : t(days.length > 1 ? 'physio.appointments_page.proposal_none' : 'physio.appointments_page.proposal_no_days')}
                </Text>
              </output>
            ) : null}
            {unpicked && fields.time !== '' && !loading ? (
              <Text role="alert" tone="danger">{t('physio.appointments_page.proposal_expired_slot')}</Text>
            ) : null}
            {timeError ? <Alert tone="danger" icon={TriangleAlertIcon}>{timeError}</Alert> : null}
            <div className="flex items-start gap-2">
              <Icon icon={InfoIcon} />
              <Text size="label" tone="muted">{t('physio.appointments_page.edit_time_not_messaged')}</Text>
            </div>
          </>
        ) : row?.canPropose ? (
          <div className="flex flex-col items-start gap-2">
            <Text size="label" tone="muted">{t('physio.appointments_page.edit_waiting_time')}</Text>
            <Button writes touch variant="tinted" type="button" disabled={edit.isPending} onClick={() => onPropose(row)}>{t('physio.appointments_page.propose_time')}</Button>
          </div>
        ) : (
          <Text size="label" tone="muted">{t('physio.appointments_page.edit_waiting_locked')}</Text>
        )}
      </form>
    </Drawer>
  );
}
