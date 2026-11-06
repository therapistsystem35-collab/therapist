import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ErrorState } from '@/components/common/ErrorState';
import { List, ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import {
  useBookAppointment,
  useBookingDays,
  useBookingOptions,
  useBookingSlots,
  useCancelBooking,
  useMyBookings,
  type BookingOutcome,
  type BookingRow,
} from '../../lib/api/patient/booking';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/**
 * Patient book appointment. Kit components own the look. Labels come from the API (booking_portal lang).
 */

function fill(template: string, values: Record<string, string | number>): string {
  return Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`:${key}`, String(value)), template);
}

export function BookAppointmentPage() {
  const navigate = useNavigate();
  const optionsQuery = useBookingOptions();
  const options = optionsQuery.data;
  const copy = options?.copy;

  usePageMeta({
    title: copy?.title ?? t('patient.book_appointment_page.book_appointment'),
    breadcrumbs: [
      { url: '/patient-dashboard', label: copy?.home ?? t('patient.book_appointment_page.home') },
      { url: null, label: copy?.title ?? t('patient.book_appointment_page.book_appointment') },
    ],
  });

  const [therapistId, setTherapistId] = useState<string | null>(null);
  const [patientId, setPatientId] = useState<string | null>(null);
  const [locationId, setLocationId] = useState<string | null>(null);
  const [date, setDate] = useState('');
  const [time, setTime] = useState<string | null>(null);
  const [consent, setConsent] = useState(false);
  const [idempotencyKey, setIdempotencyKey] = useState('');
  const [outcome, setOutcome] = useState<BookingOutcome | null>(null);
  const [cancelTarget, setCancelTarget] = useState<{ row: BookingRow; appointment: boolean } | null>(null);
  const book = useBookAppointment();
  const cancel = useCancelBooking();
  const booking = book.isPending;
  const cancelling = cancel.isPending;

  if (options && options.therapists.length > 0 && therapistId === null) {
    const first = options.therapists[0];
    setTherapistId(first.id);
    setPatientId(first.patients[0]?.id ?? null);
    setLocationId(first.locations[0]?.id ?? null);
  }

  const selected = options?.therapists.find((item) => item.id === therapistId) ?? null;
  const chosenPatient = selected?.patients.find((item) => item.id === patientId) ?? null;

  const daysQuery = useBookingDays(therapistId, locationId);
  const days = daysQuery.data ?? [];

  const slotsQuery = useBookingSlots(therapistId, locationId, date);
  const slots = slotsQuery.data;

  const mineQuery = useMyBookings();

  const chooseTherapist = (id: string) => {
    const option = options?.therapists.find((item) => item.id === id);
    setTherapistId(id);
    setPatientId(option?.patients[0]?.id ?? null);
    setLocationId(option?.locations[0]?.id ?? null);
    setDate('');
    setTime(null);
    setOutcome(null);
  };

  const confirm = () => {
    if (!therapistId || !locationId || !date || !time || booking) {
      return;
    }
    book.mutate(
      { therapistId, locationId, patientId, date, time, consent, idempotencyKey: idempotencyKey || crypto.randomUUID() },
      {
        onSuccess: (result) => {
          setOutcome({ status: result.status, message: result.message });
          if (result.clearConsent) {
            setTime(null);
            setConsent(false);
            setIdempotencyKey('');
          } else if (result.clearTime) {
            setTime(null);
          }
        },
      },
    );
  };

  const runCancel = () => {
    if (!cancelTarget) {
      return;
    }
    cancel.mutate(
      { requestId: cancelTarget.row.requestId, appointment: cancelTarget.appointment },
      { onSuccess: () => setCancelTarget(null) },
    );
  };

  const rows = mineQuery.data ?? [];
  const outcomeTone = outcome?.status === 'ok' ? 'success' : outcome?.status === 'warn' ? 'warning' : 'danger';

  const header = (
    <>
      <Button variant="ghost" type="button" onClick={() => navigate('/patient-dashboard')}>
        ← {copy?.back ?? t('patient.book_appointment_page.back_to_your_treatment')}
      </Button>
      <PageHeader title={t('patient.book_appointment_page.book_an_appointment')} subtitle={copy?.back ?? t('patient.book_appointment_page.choose_a_time_with_your_therapist')} />
    </>
  );

  if (optionsQuery.isError && options === undefined) {
    return (
      <Page>
        {header}
        <ErrorState onRetry={() => void optionsQuery.refetch()} retrying={optionsQuery.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      {header}

      {options && options.therapists.length === 0 ? (
        <Card title={copy?.noneTitle}>
          <p>{copy?.noneLead}</p>
        </Card>
      ) : null}

      {options && selected && copy ? (
        <Card title={copy.heading}>
          <div className="flex flex-col gap-4">
            {options.therapists.length > 1 ? (
              <Field id="booking-therapist" label={copy.therapist}>
                <Select id="booking-therapist" value={therapistId ?? ''} onChange={(event) => chooseTherapist(event.target.value)}>
                  {options.therapists.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.name}
                    </option>
                  ))}
                </Select>
              </Field>
            ) : (
              <p>{fill(copy.with, { name: options.therapists[0].name })}</p>
            )}

            {selected.patients.length > 1 ? (
              <Field id="booking-patient" label={copy.who}>
                <Select id="booking-patient" value={patientId ?? ''} onChange={(event) => setPatientId(event.target.value)}>
                  {selected.patients.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.label}
                    </option>
                  ))}
                </Select>
              </Field>
            ) : null}

            {chosenPatient && chosenPatient.fileNo !== '' ? (
              <p data-file-no>
                {copy.fileNumber} <span dir="ltr">{chosenPatient.fileNo}</span>
              </p>
            ) : null}

            {selected.locations.length > 1 ? (
              <Field id="booking-location" label={copy.location}>
                <Select
                  id="booking-location"
                  value={locationId ?? ''}
                  onChange={(event) => {
                    setLocationId(event.target.value);
                    setDate('');
                    setTime(null);
                    setOutcome(null);
                  }}
                >
                  {selected.locations.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.name}
                    </option>
                  ))}
                </Select>
              </Field>
            ) : selected.locations[0] ? (
              <p>{fill(copy.at, { name: selected.locations[0].name })}</p>
            ) : null}

            <Field id="booking-date" label={copy.day}>
              {daysQuery.isError && daysQuery.data === undefined ? (
                <ErrorState size="compact" onRetry={() => void daysQuery.refetch()} retrying={daysQuery.isFetching} />
              ) : days.length === 0 ? (
                <p>{copy.noDays}</p>
              ) : (
                <Select
                  id="booking-date"
                  value={date}
                  onChange={(event) => {
                    setDate(event.target.value);
                    setTime(null);
                    setOutcome(null);
                  }}
                >
                  <option value="">{copy.pickDay}</option>
                  {days.map((day) => (
                    <option key={day.date} value={day.date}>
                      {day.label}
                    </option>
                  ))}
                </Select>
              )}
            </Field>

            {date !== '' && slotsQuery.isError && slots === undefined ? (
              <ErrorState size="compact" onRetry={() => void slotsQuery.refetch()} retrying={slotsQuery.isFetching} />
            ) : null}

            {date !== '' && slots && slots.slots.length > 0 ? (
              <div className="flex flex-col gap-2">
                <p>{fill(copy.lengthZone, { minutes: slots.duration, zone: slots.zone })}</p>
                <SegmentedControl
                  label={t('patient.book_appointment_page.available_times')}
                  value={time ?? ''}
                  options={slots.slots.map((slot) => ({ value: slot.start, label: slot.label }))}
                  onChange={(value) => {
                    setTime(value);
                    setIdempotencyKey(crypto.randomUUID());
                    setOutcome(null);
                  }}
                />
              </div>
            ) : null}

            {time ? (
              <div className="flex flex-col gap-3">
                <label className="flex items-center gap-2">
                  <Checkbox checked={consent} onCheckedChange={(checked) => setConsent(checked)} />
                  <span>{copy.consent}</span>
                </label>
                <Button variant="primary" type="button" busy={booking} onClick={confirm}>
                  {copy.confirm}
                </Button>
              </div>
            ) : null}

            {outcome ? (
              <Alert tone={outcomeTone}>{outcome.message}</Alert>
            ) : null}
          </div>
        </Card>
      ) : null}

      {copy && mineQuery.isError && mineQuery.data === undefined ? (
        <Card title={copy.bookingsTitle}>
          <ErrorState size="compact" onRetry={() => void mineQuery.refetch()} retrying={mineQuery.isFetching} />
        </Card>
      ) : null}

      {copy && rows.length > 0 ? (
        <Card title={copy.bookingsTitle}>
          <List label={copy.bookingsTitle}>
            {rows.map((row) => (
              <ListRow
                key={row.requestId}
                title={row.when ?? row.statusText}
                meta={
                  <>
                    {row.forName ? `${fill(copy.forName, { name: row.forName })} · ` : null}
                    {row.meta}
                    {row.insideCutoff ? ` · ${copy.startsSoon}` : null}
                  </>
                }
                trailing={
                  <div className="flex flex-col items-end gap-2">
                    <Badge tone={row.state === 'confirmed' ? 'success' : row.state === 'pending' ? 'warning' : 'neutral'}>{row.statusText}</Badge>
                    {row.canCancelRequest ? (
                      <Button variant="secondary" size="sm" type="button" onClick={() => setCancelTarget({ row, appointment: false })}>
                        {copy.cancelRequest}
                      </Button>
                    ) : null}
                    {row.canCancelAppointment ? (
                      <Button variant="secondary" size="sm" type="button" onClick={() => setCancelTarget({ row, appointment: true })}>
                        {copy.cancelAppointment}
                      </Button>
                    ) : null}
                  </div>
                }
              />
            ))}
          </List>
        </Card>
      ) : null}

      <ConfirmModal
        title={cancelTarget?.appointment ? copy?.cancelAppointment ?? t('patient.book_appointment_page.cancel_appointment') : copy?.cancelRequest ?? t('patient.book_appointment_page.cancel_request')}
        dialogId="patient-booking-cancel"
        open={cancelTarget !== null}
        locked={cancelling}
        onClose={() => {
          if (!cancelling) {
            setCancelTarget(null);
          }
        }}
        onConfirm={runCancel}
        confirmLabel={cancelTarget?.appointment ? copy?.cancelAppointment ?? t('patient.book_appointment_page.cancel_appointment') : copy?.cancelRequest ?? t('patient.book_appointment_page.cancel_request')}
        busy={cancelling}
        busyLabel={t('patient.book_appointment_page.cancelling')}
        variant="danger"
      >
        <p>{cancelTarget?.appointment ? copy?.cancelAppointmentConfirm : copy?.cancelRequestConfirm}</p>
      </ConfirmModal>
    </Page>
  );
}
