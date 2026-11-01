import { useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { cn } from '../../lib/cn';

/**
 * Patient book appointment — resources/views/filament/patient/pages/book-appointment.blade.php.
 * CSS: Patient/Pages/book-appointment.css. Labels come from the API (booking_portal lang).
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
  usePageStyles({ page: ['css/filament/Patient/Pages/book-appointment.css'] });

  const queryClient = useQueryClient();
  const optionsQuery = useQuery({
    queryKey: queryKeys.patient.bookingOptions,
    queryFn: async () => (await api.get<{ data: OptionsPayload }>('/patient/booking/options')).data.data,
  });
  const options = optionsQuery.data;
  const copy = options?.copy;

  usePageMeta({
    title: copy?.title ?? 'Book appointment',
    breadcrumbs: [
      { url: '/patient-dashboard', label: copy?.home ?? 'Home' },
      { url: null, label: copy?.title ?? 'Book appointment' },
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

  useEffect(() => {
    if (!options || options.therapists.length === 0 || therapistId !== null) {
      return;
    }
    const first = options.therapists[0];
    setTherapistId(first.id);
    setPatientId(first.patients[0]?.id ?? null);
    setLocationId(first.locations[0]?.id ?? null);
  }, [options, therapistId]);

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

  const cancel = async (row: BookingRow, appointment: boolean) => {
    if (!copy) {
      return;
    }
    const question = appointment ? copy.cancelAppointmentConfirm : copy.cancelRequestConfirm;
    if (!window.confirm(question)) {
      return;
    }
    const path = appointment ? 'cancel-appointment' : 'cancel';
    const { data } = await api.post<{ data: { title: string; status: 'success' | 'warning' } }>(
      `/patient/booking/requests/${encodeURIComponent(row.requestId)}/${path}`,
    );
    toast({ title: data.data.title, status: data.data.status === 'success' ? 'success' : 'warning' });
    await queryClient.invalidateQueries({ queryKey: queryKeys.patient.bookingMine });
  };

  const rows = mineQuery.data ?? [];

  return (
    <PageFrame>
      <div className="ba-page">
        <PanelLink className="pt-back-link" to="/patient-dashboard">
          ← {copy?.back ?? 'Back to your treatment'}
        </PanelLink>

        {options && options.therapists.length === 0 && (
          <div className="ba-card">
            <p className="ba-title">{copy?.noneTitle}</p>
            <p className="ba-muted">{copy?.noneLead}</p>
          </div>
        )}

        {options && selected && copy && (
          <div className="ba-card">
            <h2 className="ba-title">{copy.heading}</h2>

            {options.therapists.length > 1 ? (
              <>
                <label className="ba-label" htmlFor="ba-therapist">
                  {copy.therapist}
                </label>
                <select id="ba-therapist" className="ba-input" value={therapistId ?? ''} onChange={(event) => chooseTherapist(event.target.value)}>
                  {options.therapists.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.name}
                    </option>
                  ))}
                </select>
              </>
            ) : (
              <p className="ba-muted">{fill(copy.with, { name: options.therapists[0].name })}</p>
            )}

            {selected.patients.length > 1 && (
              <>
                <label className="ba-label" htmlFor="ba-patient">
                  {copy.who}
                </label>
                <select id="ba-patient" className="ba-input" value={patientId ?? ''} onChange={(event) => setPatientId(event.target.value)}>
                  {selected.patients.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.label}
                    </option>
                  ))}
                </select>
              </>
            )}

            {chosenPatient && chosenPatient.fileNo !== '' && (
              <p className="ba-muted" data-file-no>
                {copy.fileNumber} <span dir="ltr">{chosenPatient.fileNo}</span>
              </p>
            )}

            {selected.locations.length > 1 ? (
              <>
                <label className="ba-label" htmlFor="ba-location">
                  {copy.location}
                </label>
                <select
                  id="ba-location"
                  className="ba-input"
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
                </select>
              </>
            ) : (
              selected.locations[0] && <p className="ba-muted">{fill(copy.at, { name: selected.locations[0].name })}</p>
            )}

            <label className="ba-label" htmlFor="ba-date">
              {copy.day}
            </label>
            {days.length === 0 ? (
              <p className="ba-muted">{copy.noDays}</p>
            ) : (
              <select
                id="ba-date"
                className="ba-input"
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
              </select>
            )}

            {date !== '' && slots && slots.slots.length > 0 && (
              <>
                <p className="ba-muted">{fill(copy.lengthZone, { minutes: slots.duration, zone: slots.zone })}</p>
                <div className="ba-slots">
                  {slots.slots.map((slot) => (
                    <button
                      key={slot.start}
                      type="button"
                      className={cn('ba-slot', time === slot.start && 'ba-slot--on')}
                      onClick={() => {
                        setTime(slot.start);
                        setIdempotencyKey(crypto.randomUUID());
                        setOutcome(null);
                      }}
                    >
                      {slot.label}
                    </button>
                  ))}
                </div>
              </>
            )}

            {time && (
              <>
                <label className="ba-check">
                  <input type="checkbox" checked={consent} onChange={(event) => setConsent(event.target.checked)} />
                  <span>{copy.consent}</span>
                </label>
                <button type="button" className="ba-button" disabled={booking} onClick={() => void confirm()}>
                  {copy.confirm}
                </button>
              </>
            )}

            {outcome && (
              <div className={`ba-alert ba-alert--${outcome.status}`} role="status">
                {outcome.message}
              </div>
            )}
          </div>
        )}

        {copy && rows.length > 0 && (
          <div className="ba-card">
            <h2 className="ba-title">{copy.bookingsTitle}</h2>
            <ul className="ba-list">
              {rows.map((row) => (
                <li key={row.requestId} className="ba-row">
                  <div>
                    {row.when && <strong>{row.when}</strong>}
                    {row.forName && <span className="ba-muted">{fill(copy.forName, { name: row.forName })}</span>}
                    <span className="ba-muted">{row.meta}</span>
                    <div className={`ba-status ba-status--${row.state}`}>{row.statusText}</div>
                    {row.insideCutoff && <div className="ba-muted">{copy.startsSoon}</div>}
                  </div>
                  <div>
                    {row.canCancelRequest && (
                      <button type="button" className="ba-link" onClick={() => void cancel(row, false)}>
                        {copy.cancelRequest}
                      </button>
                    )}
                    {row.canCancelAppointment && (
                      <button type="button" className="ba-link" onClick={() => void cancel(row, true)}>
                        {copy.cancelAppointment}
                      </button>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          </div>
        )}
      </div>
    </PageFrame>
  );
}
