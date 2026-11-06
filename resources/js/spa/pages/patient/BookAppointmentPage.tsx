import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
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
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

/**
 * Patient book appointment. Kit components own the look. Labels come from the API (booking_portal lang).
 */

type Copy = {
  title: string;
  home: string;
  back: string;
  noneTitle: string;
  noneLead: string;
  heading: string;
  therapist: string;
  with: string;
  who: string;
  fileNumber: string;
  location: string;
  at: string;
  day: string;
  noDays: string;
  pickDay: string;
  lengthZone: string;
  consent: string;
  confirm: string;
  bookingsTitle: string;
  forName: string;
  startsSoon: string;
  cancelRequest: string;
  cancelRequestConfirm: string;
  cancelAppointment: string;
  cancelAppointmentConfirm: string;
};

type Choice = { id: string; name: string };
type PatientChoice = Choice & { fileNo: string; label: string };
type TherapistOption = { id: string; name: string; patients: PatientChoice[]; locations: Choice[] };
type OptionsPayload = { therapists: TherapistOption[]; copy: Copy };
type Day = { date: string; label: string };
type Slot = { start: string; label: string };
type SlotsPayload = { zone: string; duration: number; slots: Slot[] };
type Outcome = { status: 'ok' | 'warn' | 'error'; message: string };
type BookResult = Outcome & { clearTime: boolean; clearConsent: boolean };
type BookingRow = {
  requestId: string;
  when: string | null;
  forName: string | null;
  meta: string;
  state: string;
  statusText: string;
  insideCutoff: boolean;
  canCancelRequest: boolean;
  canCancelAppointment: boolean;
};

function fill(template: string, values: Record<string, string | number>): string {
  return Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`:${key}`, String(value)), template);
}

export function BookAppointmentPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const optionsQuery = useQuery({
    queryKey: queryKeys.patient.bookingOptions,
    queryFn: async () => (await api.get<{ data: OptionsPayload }>('/patient/booking/options')).data.data,
  });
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
  const [outcome, setOutcome] = useState<Outcome | null>(null);
  const [booking, setBooking] = useState(false);
  const [cancelTarget, setCancelTarget] = useState<{ row: BookingRow; appointment: boolean } | null>(null);
  const [cancelling, setCancelling] = useState(false);

  if (options && options.therapists.length > 0 && therapistId === null) {
    const first = options.therapists[0];
    setTherapistId(first.id);
    setPatientId(first.patients[0]?.id ?? null);
    setLocationId(first.locations[0]?.id ?? null);
  }

  const selected = options?.therapists.find((item) => item.id === therapistId) ?? null;
  const chosenPatient = selected?.patients.find((item) => item.id === patientId) ?? null;

  const daysQuery = useQuery({
    queryKey: queryKeys.patient.bookingDays(therapistId ?? '', locationId ?? ''),
    enabled: therapistId !== null && locationId !== null,
    queryFn: async () =>
      (
        await api.get<{ data: { days: Day[] } }>('/patient/booking/days', {
          params: { therapistId, locationId },
        })
      ).data.data.days,
  });
  const days = daysQuery.data ?? [];

  const slotsQuery = useQuery({
    queryKey: queryKeys.patient.bookingSlots(therapistId ?? '', locationId ?? '', date),
    enabled: therapistId !== null && locationId !== null && date !== '',
    queryFn: async () =>
      (
        await api.get<{ data: SlotsPayload }>('/patient/booking/slots', {
          params: { therapistId, locationId, date },
        })
      ).data.data,
  });
  const slots = slotsQuery.data;

  const mineQuery = useQuery({
    queryKey: queryKeys.patient.bookingMine,
    queryFn: async () => (await api.get<{ data: { rows: BookingRow[] } }>('/patient/booking/mine')).data.data.rows,
  });

  const chooseTherapist = (id: string) => {
    const option = options?.therapists.find((item) => item.id === id);
    setTherapistId(id);
    setPatientId(option?.patients[0]?.id ?? null);
    setLocationId(option?.locations[0]?.id ?? null);
    setDate('');
    setTime(null);
    setOutcome(null);
  };

  const confirm = async () => {
    if (!therapistId || !locationId || !date || !time || booking) {
      return;
    }
    setBooking(true);
    try {
      const { data } = await api.post<{ data: BookResult }>('/patient/booking', {
        therapistId,
        locationId,
        patientId,
        date,
        time,
        consent,
        idempotencyKey: idempotencyKey || crypto.randomUUID(),
      });
      setOutcome({ status: data.data.status, message: data.data.message });
      if (data.data.clearConsent) {
        setTime(null);
        setConsent(false);
        setIdempotencyKey('');
      } else if (data.data.clearTime) {
        setTime(null);
      }
      await queryClient.invalidateQueries({ queryKey: queryKeys.patient.bookingMine });
      await queryClient.invalidateQueries({ queryKey: ['patient', 'booking', 'days'] });
      await queryClient.invalidateQueries({ queryKey: ['patient', 'booking', 'slots'] });
    } finally {
      setBooking(false);
    }
  };

  const runCancel = async () => {
    if (!cancelTarget) {
      return;
    }
    setCancelling(true);
    try {
      const path = cancelTarget.appointment ? 'cancel-appointment' : 'cancel';
      const { data } = await api.post<{ data: { title: string; status: 'success' | 'warning' } }>(
        `/patient/booking/requests/${encodeURIComponent(cancelTarget.row.requestId)}/${path}`,
      );
      toast({ title: data.data.title, status: data.data.status === 'success' ? 'success' : 'warning' });
      setCancelTarget(null);
      await queryClient.invalidateQueries({ queryKey: queryKeys.patient.bookingMine });
    } finally {
      setCancelling(false);
    }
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
                <Button variant="primary" type="button" busy={booking} onClick={() => void confirm()}>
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
        onConfirm={() => void runCancel()}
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
