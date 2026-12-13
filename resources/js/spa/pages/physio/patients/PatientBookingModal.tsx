import { useEffect, useRef, useState } from 'react';
import { format } from 'date-fns';
import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Input } from '@/components/common/Input';
import { Label } from '@/components/common/Label';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, ModalFieldGrid, ModalHint, ModalPatientCard, ModalTimeRow, ModalTimeSeparator, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection, SectionDivider } from '@/components/common/SectionLabel';
import { SegmentedChoice } from '@/components/common/SegmentedChoice';
import { Select } from '@/components/common/Select';
import { SoftButton } from '@/components/common/SoftButton';
import { Textarea } from '@/components/common/Textarea';
import { useBookPatientAppointment, usePatientAppointments, type PatientBookingFields } from '@/lib/api/physio/appointments';
import { useModalDraft } from '@/lib/hooks/useModalDraft';
import { useT } from '@/lib/i18n/I18nProvider';

/*
 * "New appointment" for one patient (Filament booking-appointment-form-modal.blade.php), shared by the patient profile,
 * the appointment chain and Subjective Info. It owns its fields, its pickers and its save.
 *
 * Unsaved changes: no "Discard?" prompt. Esc, × and the overlay keep what was typed in a silent in-memory draft
 * (`modal-booking:{patientId}`, shared by the three pages); Cancel throws it away; a save clears it; reopening
 * restores it with a note. The draft is taken from React state when the modal closes, so a field that never lost
 * focus is kept too.
 */

const FORM_ID = 'patient-booking-form';
const TYPE_KEYS: Record<string, string> = { initial: 'type_initial', followup: 'type_followup', reassessment: 'type_reassessment', discharge: 'type_discharge' };

/** What a new booking starts with: today 9:00 AM, 45 minutes, a follow-up at the clinic (the default one, once known). */
function blankBooking(date: string, locationId: string): PatientBookingFields {
  return { bookingDate: date, bookingTimeHour: '9', bookingTimeMinute: '00', bookingTimePeriod: 'AM', bookingDuration: '45', bookingType: 'followup', bookingLocationType: 'clinic', bookingTherapistLocationId: locationId, bookingNotes: '' };
}

export interface PatientBookingModalProps {
  patientId: string;
  open: boolean;
  onClose: () => void;
}

export function PatientBookingModal({ patientId, open, onClose }: PatientBookingModalProps) {
  const { t, tChoice } = useT();
  const options = usePatientAppointments(patientId, open);
  const data = options.data;
  const mutation = useBookPatientAppointment(patientId);
  const draft = useModalDraft<PatientBookingFields>(`modal-booking:${patientId}`);
  const inFlight = useRef(false);

  const defaultLocation = data?.default_location_id ?? '';
  const initial = (): PatientBookingFields => blankBooking(data?.today ?? format(new Date(), 'yyyy-MM-dd'), defaultLocation);
  const [fields, setFields] = useState<PatientBookingFields>(initial);
  const [restored, setRestored] = useState(false);
  const [wasOpen, setWasOpen] = useState(false);
  const set = (patch: Partial<PatientBookingFields>) => setFields((current) => ({ ...current, ...patch }));
  const errors = mutation.fieldErrors;
  const { reset } = mutation;
  const pending = mutation.isPending;

  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      const stored = draft.read();
      setFields(stored ?? initial());
      setRestored(stored !== null);
    }
  }

  useEffect(() => {
    if (open) {
      inFlight.current = false;
      reset();
    }
  }, [open, reset]);

  useEffect(() => {
    if (open && fields.bookingLocationType === 'clinic' && fields.bookingTherapistLocationId === '' && defaultLocation !== '') {
      setFields((current) => ({ ...current, bookingTherapistLocationId: defaultLocation }));
    }
  }, [open, defaultLocation, fields.bookingLocationType, fields.bookingTherapistLocationId]);

  const close = () => {
    reset();
    onClose();
  };

  /** Esc, × and the overlay: keep the draft (an untouched form keeps none). */
  const keepDraft = () => {
    if (JSON.stringify(fields) === JSON.stringify(initial())) {
      draft.clear();
    } else {
      draft.save(fields);
    }
    close();
  };

  /** Cancel: throw the draft away. */
  const discard = () => {
    draft.clear();
    close();
  };

  const submit = () => {
    if (pending || inFlight.current) {
      return;
    }
    inFlight.current = true;
    mutation.mutate(
      { ...fields, bookingTherapistLocationId: fields.bookingLocationType === 'private' ? '' : fields.bookingTherapistLocationId },
      {
        onSuccess: () => {
          inFlight.current = false;
          draft.clear();
          close();
        },
        onError: () => {
          inFlight.current = false;
        },
      },
    );
  };

  const durations = data?.durations ?? { '45': '45 min' };
  const types = data?.types ?? { followup: 'Follow-up' };
  const locations = data?.locations ?? [];
  const clinicChoice = locations.length > 1;
  const timeError = errors.bookingTimeHour ?? errors.bookingTimeMinute ?? errors.bookingTimePeriod ?? errors.bookingTime;
  const section = (key: string): string => t(`physio.booking_fields.${key}`);

  return (
    <FormModal
      title={t('physio.patients_appointments_chain_page.new_appointment')}
      subtitle={t('physio.patients_appointments_chain_page.schedule_a_session_for_this_patient')}
      dialogId="patient-booking-appointment"
      size="form"
      frame="physio"
      mobileFullScreen
      open={open}
      onClose={keepDraft}
      confirmDiscard={false}
      busy={pending}
      footer={(
        <>
          <SoftButton tone="neutral" size="modal" disabled={pending} onClick={discard}>
            {t('physio.patients_appointments_chain_page.cancel')}
          </SoftButton>
          <SoftButton writes tone="primary" size="modal" type="submit" form={FORM_ID} busy={pending} busyLabel={t('physio.patients_appointments_chain_page.saving')}>
            {t('physio.patients_appointments_chain_page.save_appointment')}
          </SoftButton>
        </>
      )}
    >
      <PhysioModalForm id={FORM_ID} pending={pending} restoredNote={restored ? section('draft_restored') : undefined} onSubmit={submit}>
        <ModalSection label={section('section_patient')} labelId="booking-section-patient">
          <ModalPatientCard initials={data?.initials} name={data?.name} fileNo={data?.file_no} />
          <ModalHint>{t('physio.patients_appointments_chain_page.patient_is_pre_filled_for_this_visit')}</ModalHint>
          {data && !data.reminders_enabled ? <ModalHint>{t('physio.patients_appointments_chain_page.reminders_are_off_for_this_patient')}</ModalHint> : null}
        </ModalSection>

        <SectionDivider />

        <ModalSection label={section('section_schedule')} labelId="booking-section-schedule">
          <ModalFieldGrid layout="two-md">
            <div className="min-w-0">
              <Field id="booking-date" label={section('date')} required error={errors.bookingDate}>
                <DatePicker required iconPosition="end" value={fields.bookingDate} onChange={(bookingDate) => set({ bookingDate })} />
              </Field>
            </div>

            <ModalFieldCell>
              <Label htmlFor="booking-time-hour" required>{section('time')}</Label>
              <ModalTimeRow>
                <Input
                  id="booking-time-hour"
                  type="text"
                  inputMode="numeric"
                  maxLength={2}
                  placeholder="9"
                  required
                  aria-label={t('kit.time_field.hour')}
                  invalid={Boolean(errors.bookingTimeHour ?? errors.bookingTime)}
                  value={fields.bookingTimeHour}
                  onChange={(event) => set({ bookingTimeHour: event.target.value })}
                />
                <ModalTimeSeparator />
                <Input
                  id="booking-time-minute"
                  type="text"
                  inputMode="numeric"
                  maxLength={2}
                  placeholder="00"
                  required
                  aria-label={t('kit.time_field.minute')}
                  invalid={Boolean(errors.bookingTimeMinute ?? errors.bookingTime)}
                  value={fields.bookingTimeMinute}
                  onChange={(event) => set({ bookingTimeMinute: event.target.value })}
                />
                <SegmentedChoice
                  label={t('kit.time_field.am_or_pm')}
                  layout="time-period"
                  value={fields.bookingTimePeriod}
                  onChange={(value) => set({ bookingTimePeriod: value === 'PM' ? 'PM' : 'AM' })}
                  options={[{ value: 'AM', label: t('kit.time_field.am') }, { value: 'PM', label: t('kit.time_field.pm') }]}
 />
              </ModalTimeRow>
              <FormFieldError field="booking-time" error={timeError} />
            </ModalFieldCell>

            <div className="min-w-0">
              <Field id="booking-duration" label={section('duration')} required error={errors.bookingDuration}>
                <Select required value={fields.bookingDuration} onChange={(event) => set({ bookingDuration: event.target.value })}>
                  {Object.entries(durations).map(([value, label]) => (
                    <option key={value} value={value}>
                      {/^\d+$/.test(value) ? tChoice('physio.booking_fields.duration_option', Number(value), { count: Number(value) }) : label}
                    </option>
                  ))}
                </Select>
              </Field>
            </div>

            <ModalFieldCell>
              <Label required>{section('location')}</Label>
              <SegmentedChoice
                label={section('location')}
                layout="pair"
                invalid={Boolean(errors.bookingLocationType)}
                value={fields.bookingLocationType}
                onChange={(value) => set({ bookingLocationType: value === 'private' ? 'private' : 'clinic' })}
                options={[
                  clinicChoice
                    ? {
                        value: 'clinic',
                        label: section('clinic'),
                        select: {
                          id: 'booking-location-id',
                          label: section('select_clinic_location'),
                          value: fields.bookingTherapistLocationId,
                          onChange: (bookingTherapistLocationId) => set({ bookingLocationType: 'clinic', bookingTherapistLocationId }),
                          options: locations.map((location) => ({ value: location.id, label: location.name })),
                        },
                      }
                    : { value: 'clinic', label: section('clinic') },
                  { value: 'private', label: section('private') },
                ]}
              />
              <FormFieldError field="booking-location" error={errors.bookingLocationType} />
              {fields.bookingLocationType === 'clinic' && locations.length === 0 && data?.requires_clinic_location ? (
                <ModalHint>{section('no_clinic_locations_hint')}</ModalHint>
              ) : null}
              <FormFieldError field="booking-location-id" error={errors.bookingTherapistLocationId} />
            </ModalFieldCell>
          </ModalFieldGrid>
        </ModalSection>

        <SectionDivider />

        <ModalSection label={section('appointment_type')} labelId="booking-section-type">
          <SegmentedChoice
            label={section('appointment_type')}
            layout="quad"
            invalid={Boolean(errors.bookingType)}
            value={fields.bookingType}
            onChange={(value) => set({ bookingType: value ?? fields.bookingType })}
            options={Object.entries(types).map(([value, label]) => ({ value, label: TYPE_KEYS[value] ? section(TYPE_KEYS[value]) : label }))}
          />
          <FormFieldError field="booking-type" error={errors.bookingType} />
        </ModalSection>

        <SectionDivider />

        <ModalSection label={section('notes')} labelId="booking-section-notes">
          <Field id="booking-notes" label={t('physio.patients_appointments_chain_page.pre_session_notes')} error={errors.bookingNotes}>
            <Textarea
              rows={2}
              maxLength={5000}
              placeholder={t('physio.patients_appointments_chain_page.pre_session_notes_or_reminders')}
              value={fields.bookingNotes}
              onChange={(event) => set({ bookingNotes: event.target.value })}
            />
          </Field>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
