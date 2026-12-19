import { Fragment, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { DirectionProvider } from '@/components/common/DirectionProvider';
import { useLocale } from '@/lib/i18n/I18nProvider';
import {
  ArrowRightIcon,
  CalendarCheckIcon,
  CalendarDaysIcon,
  CalendarOffIcon,
  CalendarPlusIcon,
  ChevronLeftIcon,
  CircleCheckIcon,
  ClockIcon,
  InfoIcon,
} from '@/components/common/icons';
import { BookingDetails, VisitList, VisitSummary } from '@/components/patient/VisitList';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SavedBookingDialog } from '@/components/common/SavedBookingDialog';
import { Alert } from '@/components/common/Alert';
import { BookingSetup } from '@/components/patient/BookingSetup';
import { careEmptyClass, careEmptyDescriptionClass, careEmptyIconClass, careEmptyTitleClass } from '@/components/patient/classes';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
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

import { Link } from 'react-router-dom';
import { usePatientHome } from '@/lib/api/patient/home';
import { PersonPicker, usePerson, usePeople } from '@/components/patient/PersonPicker';

const bookPageClass = 'pt-book pt-stack';

function selection<T extends { key?: string; id: string }>(items: T[] = [], choice: string | null): T | undefined {
  return choice === null && items.length === 1 ? items[0] : items.find((item) => (item.key ?? item.id) === choice);
}

export function OnlineBookingPage() {
  const { dir } = useLocale();
  return (
    <DirectionProvider dir={dir}>
      <BookAppointmentPage mode="create" />
    </DirectionProvider>
  );
}

export function VisitsPage() {
  const home = usePatientHome();
  const people = usePeople(home.data?.people);
  return <BookAppointmentPage mode="visits" people={people} loadingPeople={home.isPending} />;
}

/** Keep numbers and zone names left-to-right inside Arabic text. */
function fillLtr(template: string, values: Record<string, string | number>): ReactNode {
  const keys = Object.keys(values).sort((a, b) => b.length - a.length);
  const parts = template.split(new RegExp(`(:(?:${keys.join('|')}))`));
  return parts.map((part, index) => {
    const key = part.startsWith(':') ? part.slice(1) : null;
    return key !== null && key in values ? (
      <bdi key={index} dir="ltr">
        {values[key]}
      </bdi>
    ) : (
      <Fragment key={index}>{part}</Fragment>
    );
  });
}

export function BookAppointmentPage({
  mode = 'both',
  people,
  loadingPeople = false,
}: {
  mode?: 'create' | 'visits' | 'both';
  loadingPeople?: boolean;
  people?: ReturnType<typeof usePeople>;
}) {
  const guided = mode === 'create';
  const [step, setStep] = useState(1);
  const progress = useRef<HTMLElement>(null);
  const reviewButton = useRef<HTMLButtonElement>(null);
  const confirmButton = useRef<HTMLButtonElement>(null);
  const visits = mode === 'visits';
  const { choose } = usePerson();
  const optionsQuery = useBookingOptions();
  const options = optionsQuery.data;
  const copy = options?.copy;

  const title = visits
    ? t('patient.mobile.visits')
    : guided
      ? t('patient.mobile.book')
      : (copy?.title ?? t('patient.book_appointment_page.book_appointment'));
  usePageMeta({
    title,
    breadcrumbs: [
      {
        url: '/patient-dashboard',
        label: copy?.home ?? t('patient.book_appointment_page.home'),
      },
      { url: null, label: title },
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
  const [cancelTarget, setCancelTarget] = useState<{
    row: BookingRow;
    appointment: boolean;
  } | null>(null);
  const [changeTarget, setChangeTarget] = useState<BookingRow | null>(null);
  const book = useBookAppointment();
  const cancel = useCancelBooking();
  const booking = book.isPending;
  const cancelling = cancel.isPending;

  // Keep only stable choices in the draft. Always submit the newest authorized tokens.
  const selected = selection(options?.therapists, therapistId);
  const chosenPatient = selection(selected?.patients, patientId);
  const site = selection(selected?.locations, locationId);
  const providerToken = visits ? null : (selected?.id ?? null);
  const daysQuery = useBookingDays(providerToken, site?.id ?? null);
  const days = daysQuery.data ?? [];
  const slotsQuery = useBookingSlots(providerToken, site?.id ?? null, date);
  const slots = slotsQuery.data;
  const mineQuery = useMyBookings(mode !== 'create');
  const slot = slots?.slots.find((s) => s.start === time);
  const day = days.find((d) => d.date === date);
  const intent = JSON.stringify([
    selected?.key ?? selected?.id,
    chosenPatient?.key ?? chosenPatient?.id,
    site?.key ?? site?.id,
    date,
    time,
    selected?.cutoffHours,
    slots?.zone,
    slots?.duration,
  ]);
  const [accepted, setAccepted] = useState('');
  const agreed = consent && accepted === intent;

  const page = !selected || !site || !chosenPatient ? 1 : step === 3 && (!slot || !day) && !daysQuery.isPending && !slotsQuery.isPending ? 2 : step;

  // Pin single choices too so a background refresh cannot substitute another patient or clinic.
  const pinChoices = () => {
    if (!selected || !chosenPatient || !site) return;
    setTherapistId(selected.key ?? selected.id);
    setPatientId(chosenPatient.key ?? chosenPatient.id);
    setLocationId(site.key ?? site.id);
  };
  const goStep = (next: number) => {
    if (next === 2) pinChoices();
    setStep(next);
    setConsent(false);
  };

  // Move focus after the next step is rendered, when the old time grid no longer affects scroll height.
  const lastPage = useRef(page);
  useLayoutEffect(() => {
    if (!guided || (lastPage.current === page && !outcome)) return;
    lastPage.current = page;
    progress.current?.focus({ preventScroll: true });
    if (window.scrollY > 0) window.scrollTo(0, 0);
  }, [guided, page, outcome]);

  // The fixed navigation can cover the final action on short screens. Reveal only the missing space.
  useLayoutEffect(() => {
    if (!guided) return;
    const button = page === 2 && time ? reviewButton.current : agreed ? confirmButton.current : null;
    if (!button) return;
    const bar = document.querySelector<HTMLElement>('[data-pt="mobile-nav"]');
    const bottom = bar?.offsetHeight ? bar.getBoundingClientRect().top : window.innerHeight;
    const overlap = button.getBoundingClientRect().bottom + 20 - bottom;
    if (overlap <= 0) return;
    // Keep the selected time visible as well, even on days with a long list of slots.
    const selectedTime = button.parentElement?.querySelector('[role="radio"][aria-checked="true"]');
    const topBar = document.querySelector<HTMLElement>('[data-pt="topbar"]');
    const room = selectedTime ? selectedTime.getBoundingClientRect().top - (topBar?.getBoundingClientRect().bottom ?? 0) - 12 : overlap;
    if (room > 0) window.scrollBy(0, Math.ceil(Math.min(room, overlap)));
  }, [agreed, guided, page, time]);

  const clearTime = () => {
    setTime(null);
    setConsent(false);
    setIdempotencyKey('');
    setOutcome(null);
  };
  const chooseTherapist = (id: string) => {
    setTherapistId(id);
    setPatientId(null);
    setLocationId(null);
    setDate('');
    clearTime();
  };

  const confirm = () => {
    if (!agreed || !selected || !site || !chosenPatient || !day || !time || !slot || booking) {
      return;
    }
    book.mutate(
      {
        therapistId: selected.id,
        locationId: site.id,
        patientId: chosenPatient.id,
        date,
        time,
        consent: agreed,
        idempotencyKey,
      },
      {
        onError: () =>
          setOutcome({
            status: 'error',
            message: t('patient.mobile.failed'),
          }),
        onSuccess: (result) => {
          setOutcome({
            status: result.status,
            message: result.message,
          });
          setSaved(result.saved ?? null);
          if (result.status === 'ok') {
            if (chosenPatient.personKey)
              choose({
                key: chosenPatient.personKey,
                patientId: chosenPatient.id,
              });
            goStep(1);
            setDate('');
          } else if (result.clearTime || result.clearConsent) goStep(2);
          if (result.clearConsent || result.clearTime || result.status === 'ok') {
            setTime(null);
            setConsent(false);
            setIdempotencyKey('');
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
      {
        requestId: cancelTarget.row.requestId,
        appointment: cancelTarget.appointment,
      },
      { onSuccess: () => setCancelTarget(null) },
    );
  };

  const rows = loadingPeople ? [] : (mineQuery.data ?? []).filter((row) => !people?.person || !row.personKey || row.personKey === people.person.key);
  const cancelAction = cancelTarget?.appointment
    ? (copy?.cancelAppointment ?? t('patient.book_appointment_page.cancel_appointment'))
    : (copy?.cancelRequest ?? t('patient.book_appointment_page.cancel_request'));
  const stageTitle = page === 1 ? title : page === 2 ? t('patient.mobile.select_time') : t('patient.mobile.review');
  const complete = guided && outcome?.status === 'ok';
  const showSteps = !complete && Boolean(options?.therapists.length);
  const outcomeTone = outcome?.status === 'ok' ? 'success' : outcome?.status === 'warn' ? 'warning' : 'danger';

  return (
    <div className={visits ? 'pt-stack max-w-[42rem]! pb-6' : bookPageClass} data-step={guided ? page : undefined}>
      {guided ? (
        <header className="pt-book-heading pt-hero" tabIndex={-1} ref={progress}>
          <div>
            {page > 1 ? (
              <button type="button" className="pt-back" disabled={booking} onClick={() => goStep(page - 1)}>
                <ChevronLeftIcon className="rtl:rotate-180" aria-hidden="true" />
                <span>{t('patient.mobile.back')}</span>
              </button>
            ) : (
              <Link className="pt-back" to="/patient-dashboard/visits">
                <ChevronLeftIcon className="rtl:rotate-180" aria-hidden="true" />
                {t('patient.mobile.visits')}
              </Link>
            )}
            {showSteps && (
              <span className="pt-step-count" aria-live="polite">
                {t('patient.mobile.step', { number: page })}
              </span>
            )}
          </div>
          <h1 aria-live="polite">{stageTitle}</h1>
          {showSteps && (
            <div
              className="pt-steps"
              role="progressbar"
              aria-label={t('patient.mobile.book')}
              aria-valuemin={1}
              aria-valuemax={3}
              aria-valuenow={page}
            >
              {[1, 2, 3].map((n) => (
                <span key={n} data-filled={n <= page} />
              ))}
            </div>
          )}
        </header>
      ) : visits ? (
        <header className="flex flex-wrap items-center justify-between gap-3">
          <h1>{title}</h1>
          {people && <PersonPicker {...people} onPick={choose} />}
          {!!options?.therapists.length && (
            <Link
              className={`pt-action min-h-11! px-3.5! text-[0.95rem]! hover:brightness-95 ${people && people.people.length > 1 ? 'sm:w-fit!' : 'w-fit!'}`}
              to="/patient-dashboard/online-booking"
            >
              <CalendarPlusIcon aria-hidden="true" />
              {t('patient.mobile.book')}
            </Link>
          )}
        </header>
      ) : (
        <PatientPageHeader title={t('patient.mobile.book')} subtitle={t('patient.book_appointment_page.choose_a_time_with_your_therapist')} />
      )}
      {optionsQuery.isError && !options && <ErrorState onRetry={() => void optionsQuery.refetch()} retrying={optionsQuery.isFetching} />}
      {!visits && optionsQuery.isPending && <PageSkeleton variant="form" />}
      {!visits && !complete && options?.therapists.length === 0 && (
        <section className={careEmptyClass}>
          <span className={careEmptyIconClass}>
            <CalendarOffIcon aria-hidden="true" />
          </span>
          <h2 className={careEmptyTitleClass}>{copy?.noneTitle}</h2>
          <p className={careEmptyDescriptionClass}>{copy?.noneLead}</p>
        </section>
      )}
      {outcome && !complete && (
        <div role="status">
          <Alert tone={outcomeTone}>{outcome.message}</Alert>
        </div>
      )}
      {complete && (
        <section className="pt-care-card grid justify-items-center gap-3 text-center">
          <span className="rounded-full p-3 bg-(--care-mint) text-(--care-good)">
            <CircleCheckIcon aria-hidden="true" className="size-8" />
          </span>
          <p role="status" className="font-bold">
            {outcome.message}
          </p>
          <Link className="pt-action" to="/patient-dashboard/visits">
            <CalendarDaysIcon aria-hidden="true" />
            {t('patient.mobile.see_visits')}
          </Link>
          {Boolean(options?.therapists.length) && (
            <button
              type="button"
              className="pt-action pt-secondary"
              onClick={() => {
                setOutcome(null);
                progress.current?.focus();
              }}
            >
              <CalendarPlusIcon aria-hidden="true" />
              {t('patient.mobile.book_another')}
            </button>
          )}
        </section>
      )}
      {!visits && !complete && options?.therapists.length && copy ? (
        <fieldset data-pt="booking-card" disabled={booking} className="pt-care-card min-w-0">
          <div className="flex flex-col gap-4">
            {(!guided || page === 1) && (
              <>
                {step > 1 && page === 1 && <p role="status">{t('patient.mobile.changed')}</p>}
                <BookingSetup
                  options={options}
                  therapist={selected}
                  patient={chosenPatient}
                  location={site}
                  onTherapist={chooseTherapist}
                  onPatient={(id) => {
                    setPatientId(id);
                    clearTime();
                  }}
                  onLocation={(id) => {
                    setLocationId(id);
                    setDate('');
                    clearTime();
                  }}
                  onContinue={guided ? () => goStep(2) : undefined}
                />
              </>
            )}

            {selected && chosenPatient && site && (
              <>
                {(!guided || page === 2) && (
                  <div className="pt-book-times flex flex-col gap-4">
                    {guided && <BookingDetails patient={chosenPatient.name} therapist={selected.name} location={site.name} />}
                    {daysQuery.isPending ? (
                      <p role="status">{t('patient.mobile.loading')}</p>
                    ) : daysQuery.isError && daysQuery.data === undefined ? (
                      <ErrorState size="compact" onRetry={() => void daysQuery.refetch()} retrying={daysQuery.isFetching} />
                    ) : days.length === 0 ? (
                      <p role="status" className="pt-book-empty">
                        <CalendarOffIcon aria-hidden="true" />
                        {copy.noDays}
                      </p>
                    ) : (
                      <Field
                        id="booking-date"
                        label={
                          <>
                            <CalendarDaysIcon aria-hidden="true" />
                            {copy.day}
                          </>
                        }
                      >
                        <Select
                          id="booking-date"
                          value={date}
                          onChange={(event) => {
                            if (guided) setStep(2);
                            setDate(event.target.value);
                            clearTime();
                          }}
                        >
                          <option value="">{copy.pickDay}</option>
                          {days.map((day) => (
                            <option key={day.date} value={day.date}>
                              {day.label}
                            </option>
                          ))}
                        </Select>
                      </Field>
                    )}

                    {day && <p className="pt-day-label">{day.label}</p>}
                    {date && slotsQuery.isPending && <p role="status">{t('patient.mobile.loading')}</p>}
                    {date && slots && slots.slots.length === 0 && (
                      <p role="status" className="pt-book-empty">
                        <CalendarOffIcon aria-hidden="true" />
                        {t('patient.book_appointment_page.no_times')}
                      </p>
                    )}
                    {date !== '' && slotsQuery.isError && slots === undefined ? (
                      <ErrorState size="compact" onRetry={() => void slotsQuery.refetch()} retrying={slotsQuery.isFetching} />
                    ) : null}

                    {date !== '' && slots && slots.slots.length > 0 ? (
                      <div className="flex flex-col gap-2">
                        <div className="pt-times-heading">
                          <strong>{t('patient.book_appointment_page.available_times')}</strong>
                          <span>
                            <ClockIcon aria-hidden="true" />
                            {fillLtr(copy.lengthZone, {
                              minutes: slots.duration,
                              zone: slots.zone,
                            })}
                          </span>
                        </div>
                        <SegmentedControl
                          label={t('patient.book_appointment_page.available_times')}
                          value={time ?? ''}
                          options={slots.slots.map((slot) => ({
                            value: slot.start,
                            label: slot.label,
                          }))}
                          onChange={(value) => {
                            pinChoices();
                            if (guided) setStep(2);
                            setTime(value);
                            setConsent(false);
                            setIdempotencyKey(crypto.randomUUID());
                            setOutcome(null);
                          }}
                        />
                      </div>
                    ) : null}

                    {time && !slotsQuery.isPending && (!slot || !day) && <p role="status">{t('patient.mobile.changed')}</p>}
                    {guided && days.length > 0 && (
                      <button ref={reviewButton} type="button" className="pt-action" disabled={!slot || !day} onClick={() => goStep(3)}>
                        {t('patient.mobile.review')}
                        <ArrowRightIcon aria-hidden="true" className="rtl:rotate-180" />
                      </button>
                    )}
                  </div>
                )}
                {guided && page === 3 && (!day || !slot) && <p role="status">{t('patient.mobile.loading')}</p>}
                {(!guided || page === 3) && slot && day ? (
                  <div className="pt-book-review">
                    <section className="pt-visit-summary">
                      {!guided && <h2>{t('patient.mobile.review')}</h2>}
                      <div className="pt-date">
                        <CalendarDaysIcon aria-hidden="true" />
                        <div>
                          <strong>{day.label}</strong>
                          <small>
                            <bdi className="pt-chosen-time">{slot.label}</bdi>
                            {slots && (
                              <>
                                {' '}
                                ·{' '}
                                {fillLtr(copy.lengthZone, {
                                  minutes: slots.duration,
                                  zone: slots.zone,
                                })}
                              </>
                            )}
                          </small>
                        </div>
                      </div>
                      <BookingDetails patient={chosenPatient.name} therapist={selected.name} location={site.name} />
                    </section>
                    {selected.cutoffHours != null && (
                      <div className="pt-policy">
                        <InfoIcon aria-hidden="true" />
                        <div>
                          <strong>{t('patient.mobile.policy_title')}</strong>
                          <p>
                            {selected.cutoffHours === 0
                              ? t('patient.mobile.zero')
                              : selected.cutoffHours === 1
                                ? t('patient.mobile.policy_hour')
                                : t('patient.mobile.policy', {
                                    hours: selected.cutoffHours,
                                  })}
                          </p>
                        </div>
                      </div>
                    )}
                    <Checkbox
                      checked={agreed}
                      onCheckedChange={(checked) => {
                        setConsent(checked);
                        setAccepted(intent);
                      }}
                      label={copy.consent}
                    />
                    <button
                      type="button"
                      className="pt-action"
                      ref={confirmButton}
                      data-pt="btn-primary"
                      disabled={!agreed || booking}
                      aria-busy={booking}
                      onClick={confirm}
                    >
                      {!booking && <CalendarCheckIcon aria-hidden="true" />}
                      {booking ? t('patient.mobile.sending') : copy.confirm}
                    </button>
                  </div>
                ) : null}
              </>
            )}
          </div>
        </fieldset>
      ) : null}

      {mode !== 'create' && (mineQuery.isPending || loadingPeople) && <PageSkeleton variant="detail" />}
      {mode !== 'create' && mineQuery.isError && <ErrorState onRetry={() => void mineQuery.refetch()} retrying={mineQuery.isFetching} />}
      {mode !== 'create' && !loadingPeople && (mineQuery.isSuccess || rows.length > 0) && (
        <VisitList
          rows={rows}
          copy={copy}
          standalone={visits}
          onChangeTime={setChangeTarget}
          onCancel={(row) =>
            setCancelTarget({
              row,
              appointment: row.canCancelAppointment,
            })
          }
        />
      )}

      {copy && saved ? (
        <SavedBookingDialog
          open
          onClose={() => setSaved(null)}
          when={saved.when}
          location={saved.location}
          url={saved.url}
          whatsAppUrl={saved.whatsAppUrl}
          labels={{
            title: copy.savedTitle,
            hint: copy.savedLink,
            copy: copy.savedCopy,
            copied: copy.savedCopied,
            whatsApp: copy.savedWhatsApp,
            done: copy.savedDone,
          }}
        />
      ) : null}

      {changeTarget?.change ? (
        <ChangeBookingModal row={{ ...changeTarget, change: changeTarget.change }} onClose={() => setChangeTarget(null)} />
      ) : null}

      <ConfirmModal
        title={cancelTarget?.appointment ? t('patient.mobile.cancel_title') : t('patient.mobile.cancel_request_title')}
        restoreFocus
        contentClassName="pt-cancel-dialog [&_[data-slot=modal-footer]_button]:rounded-xl"
        cancelLabel={cancelTarget?.appointment ? t('patient.mobile.keep') : t('patient.mobile.keep_request')}
        dialogId="patient-booking-cancel"
        open={cancelTarget !== null}
        locked={cancelling}
        onClose={() => {
          if (!cancelling) {
            setCancelTarget(null);
          }
        }}
        onConfirm={runCancel}
        confirmLabel={cancelAction}
        busy={cancelling}
        busyLabel={t('patient.book_appointment_page.cancelling')}
        variant="danger"
      >
        {cancelTarget && <VisitSummary row={cancelTarget.row} />}
        <div className="pt-cancel-notice flex items-start gap-2">
          <InfoIcon aria-hidden="true" className="size-5 shrink-0 mt-0.5" />
          <span>{cancelTarget?.appointment ? t('patient.mobile.cancel_notice') : t('patient.mobile.cancel_request_notice')}</span>
        </div>
      </ConfirmModal>
    </div>
  );
}
