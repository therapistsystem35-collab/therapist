import { Fragment, useState, type ReactNode } from 'react';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SavedBookingDialog } from '@/components/common/SavedBookingDialog';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Text } from '@/components/common/Text';
import { Card } from '@/components/common/Card';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { List, ListRow } from '@/components/common/List';
import { BackLink } from '@/components/common/layout/EntityHeader';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { PatientPageHeader } from '@/components/patient/PatientPageHeader';
import { ChangeBookingModal } from '@/components/patient/ChangeBookingModal';
import {
  useBookAppointment,
  useBookingDays,
  useBookingOptions,
  useBookingSlots,
  useCancelBooking,
  useMyBookings,
  type BookingOutcome,
  type BookingResult,
  type BookingRow,
} from '../../lib/api/patient/booking';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/** The page column (1200px from 768px); `pt-book` stays as a plain hook (the C1 harness states select `.pt-book .tm-btn--*`). */
/*
 * The .tm-btn buttons (was book-appointment.css, unlayered). `tm-btn tm-btn--primary|ghost` stay on the elements as plain hooks
 * (the C1 harness states select them); they carry no CSS. Hover is an arbitrary variant, not `hover:`, so it keeps applying on
 * touch screens as the old :hover rule did. `[padding:0_1.2rem]` etc. are the exact old declarations.
 */
const bookBtnBase =
  'box-border inline-flex h-10 min-h-[48px] w-auto min-w-max shrink-0 cursor-pointer items-center justify-center gap-[0.45rem] whitespace-nowrap rounded-[0.65rem] border border-solid text-[length:0.875rem] font-semibold no-underline touch-manipulation transition-[background-color,color,border-color] duration-150 ease-[ease] disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-[0.55]';
const bookBtnPrimaryClass = `${bookBtnBase} border-pt-primary bg-pt-primary px-5 text-[color:var(--pt-book-on-primary)] [&:hover]:border-pt-primary-dark [&:hover]:bg-pt-primary-dark upto-767:w-full upto-767:min-w-0`;
const bookBtnGhostClass = `${bookBtnBase} border-pt-border-strong bg-transparent px-[1.2rem] text-pt-text-secondary [&:hover:not(:disabled)]:border-[color:var(--pt-book-ghost-hover-border)] [&:hover:not(:disabled)]:bg-[var(--pt-book-ghost-hover-bg)]`;

const bookPageClass = 'pt-book flex flex-col gap-5 w-full min-w-0 [padding-block:0.25rem_1rem] md:max-w-[1200px] md:mx-auto upto-767:gap-4';

/**
 * Patient book appointment. Kit components own the look. Labels come from the API (booking_portal lang).
 */

function fill(template: string, values: Record<string, string | number>): string {
  return Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`:${key}`, String(value)), template);
}

/** `fill` for a template whose numbers and zone names must stay left-to-right inside Arabic text. */
function fillLtr(template: string, values: Record<string, string | number>): ReactNode {
  const keys = Object.keys(values).sort((a, b) => b.length - a.length);
  const parts = template.split(new RegExp(`(:(?:${keys.join('|')}))`));
  return parts.map((part, index) => {
    const key = part.startsWith(':') ? part.slice(1) : null;
    return key !== null && key in values ? <bdi key={index} dir="ltr">{values[key]}</bdi> : <Fragment key={index}>{part}</Fragment>;
  });
}

export function BookAppointmentPage() {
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
  const [saved, setSaved] = useState<BookingResult['saved']>(null);
  const [cancelTarget, setCancelTarget] = useState<{ row: BookingRow; appointment: boolean } | null>(null);
  const [changeTarget, setChangeTarget] = useState<BookingRow | null>(null);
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
          setSaved(result.saved ?? null);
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
      <div className="md:hidden">
        <BackLink to="/patient-dashboard" label={copy?.back ?? t('patient.book_appointment_page.back_to_your_treatment')} />
      </div>
      <PatientPageHeader title={t('patient.book_appointment_page.book_an_appointment')} subtitle={t('patient.book_appointment_page.choose_a_time_with_your_therapist')} />
    </>
  );

  if (optionsQuery.isError && options === undefined) {
    return (
      <div className={bookPageClass}>
        {header}
        <ErrorState onRetry={() => void optionsQuery.refetch()} retrying={optionsQuery.isFetching} />
      </div>
    );
  }

  return (
    <div className={bookPageClass}>
      {header}

      {optionsQuery.isPending ? <PageSkeleton variant="form" /> : null}

      {options && options.therapists.length === 0 ? (
        <Card title={copy?.noneTitle}>
          <p>{copy?.noneLead}</p>
        </Card>
      ) : null}

      {options && selected && copy ? (
        <div data-pt="booking-card">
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
                <p>{fillLtr(copy.lengthZone, { minutes: slots.duration, zone: slots.zone })}</p>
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
                <Checkbox checked={consent} onCheckedChange={(checked) => setConsent(checked)} label={copy.consent} />
                <button type="button" className={`tm-btn tm-btn--primary ${bookBtnPrimaryClass}`} data-pt="btn-primary" disabled={booking} aria-busy={booking} onClick={confirm}>
                  {copy.confirm}
                </button>
              </div>
            ) : null}

            {outcome ? (
              <Alert tone={outcomeTone}>{outcome.message}</Alert>
            ) : null}
          </div>
        </Card>
        </div>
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
                    {[row.forName ? fill(copy.forName, { name: row.forName }) : null, row.meta.replace(/^· /, ''), row.insideCutoff ? copy.startsSoon : null]
                      .filter(Boolean)
                      .join(' · ')}
                  </>
                }
                trailing={
                  <div className="pt-book-row-actions flex flex-col items-end gap-2">
                    <Badge tone={row.state === 'confirmed' ? 'success' : row.state === 'pending' ? 'warning' : 'neutral'}>{row.statusText}</Badge>
                    {row.canCancelRequest ? (
                      <button type="button" className={`tm-btn tm-btn--ghost ${bookBtnGhostClass}`} onClick={() => setCancelTarget({ row, appointment: false })}>
                        {copy.cancelRequest}
                      </button>
                    ) : null}
                    {row.canChange && row.change ? (
                      <button type="button" className={`tm-btn tm-btn--ghost ${bookBtnGhostClass}`} data-change-time onClick={() => setChangeTarget(row)}>
                        {t('patient.book_appointment_page.change_time')}
                      </button>
                    ) : null}
                    {row.canCancelAppointment ? (
                      <button type="button" className={`tm-btn tm-btn--ghost ${bookBtnGhostClass}`} onClick={() => setCancelTarget({ row, appointment: true })}>
                        {copy.cancelAppointment}
                      </button>
                    ) : null}
                    {row.changeLimitReached ? (
                      <Text size="caption" tone="muted">{t('patient.book_appointment_page.change_limit_reached')}</Text>
                    ) : null}
                  </div>
                }
              />
            ))}
          </List>
        </Card>
      ) : null}

      {copy && saved ? (
        <SavedBookingDialog
          open
          onClose={() => setSaved(null)}
          when={saved.when}
          location={saved.location}
          url={saved.url}
          whatsAppUrl={saved.whatsAppUrl}
          labels={{ title: copy.savedTitle, hint: copy.savedLink, copy: copy.savedCopy, copied: copy.savedCopied, whatsApp: copy.savedWhatsApp, done: copy.savedDone }}
        />
      ) : null}

      {changeTarget?.change ? <ChangeBookingModal row={{ ...changeTarget, change: changeTarget.change }} onClose={() => setChangeTarget(null)} /> : null}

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
    </div>
  );
}
