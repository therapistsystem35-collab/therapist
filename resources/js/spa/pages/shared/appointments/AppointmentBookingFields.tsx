import type { ReactNode } from 'react';
import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { Select } from '@/components/common/Select';
import { TimeField, type TimePeriod } from '@/components/common/TimeField';
import { Textarea } from '@/components/common/Textarea';
import { Grid } from '@/components/common/layout/layout';
import { t, tChoice } from '@/lib/i18n/t';

/**
 * The fields of "book an appointment", shared by the Appointments calendar, the patient's Visits page and the
 * patient profile. The three forms each kept the same values under different names (`newDate` on the calendar,
 * `bookingDate` elsewhere); this component works on one set of names, and `toBookingFields` /
 * `fromBookingPatch` / `toBookingErrors` map a page's own names to it, so a page can adopt it without renaming
 * its state or its server field names.
 *
 * Differences between the three forms that this component settles (Phase 7 must confirm each is intended):
 * - The clinic picker shows when the clinic is chosen AND there is more than one location or the server requires
 *   one (the Visits rule). The calendar never showed it; the profile always did.
 * - Choosing Private clears the clinic location, as all three forms did.
 */
export type BookingFields = {
  date: string;
  hour: string;
  minute: string;
  period: TimePeriod;
  duration: string;
  type: string;
  locationType: 'clinic' | 'private';
  locationId: string;
  notes: string;
};

export type BookingFieldOptions = {
  durations: Record<string, string>;
  types: Record<string, string>;
  locations: { id: string; name: string }[];
  requiresClinicLocation: boolean;
};

export type BookingFieldErrors = Partial<Record<keyof BookingFields, string>>;

/** What a new booking starts with, on every form: 9:00 AM, 45 minutes, a follow-up at the clinic. */
export function blankBookingFields(date: string, defaultLocationId: string): BookingFields {
  return { date, hour: '9', minute: '00', period: 'AM', duration: '45', type: 'followup', locationType: 'clinic', locationId: defaultLocationId, notes: '' };
}

const SUFFIX: Record<keyof BookingFields, string> = {
  date: 'Date',
  hour: 'TimeHour',
  minute: 'TimeMinute',
  period: 'TimePeriod',
  duration: 'Duration',
  type: 'Type',
  locationType: 'LocationType',
  locationId: 'TherapistLocationId',
  notes: 'Notes',
};

const KEYS = Object.keys(SUFFIX) as Array<keyof BookingFields>;

/** AppointmentType values → their labels; an unknown value keeps the label the server sent. */
const TYPE_KEYS: Record<string, string> = {
  initial: 'type_initial',
  followup: 'type_followup',
  reassessment: 'type_reassessment',
  discharge: 'type_discharge',
};

/** The server's options print English ("45 min", "Follow-up"); show them in the app locale. */
function durationLabel(value: string, label: string): string {
  return /^\d+$/.test(value) ? tChoice('physio.booking_fields.duration_option', Number(value), { count: Number(value) }) : label;
}

function typeLabel(value: string, label: string): string {
  return TYPE_KEYS[value] ? t(`physio.booking_fields.${TYPE_KEYS[value]}`) : label;
}

/** A page's form (`newDate`, `newTimeHour`, … or `bookingDate`, …) as `BookingFields`. */
export function toBookingFields(prefix: 'new' | 'booking', form: object): BookingFields {
  const source = form as Record<string, string>;
  return Object.fromEntries(KEYS.map((key) => [key, source[`${prefix}${SUFFIX[key]}`]])) as BookingFields;
}

/** A change made through the component, under the page's own field names. */
export function fromBookingPatch(prefix: 'new' | 'booking', patch: Partial<BookingFields>): Record<string, string> {
  return Object.fromEntries(Object.entries(patch).map(([key, value]) => [`${prefix}${SUFFIX[key as keyof BookingFields]}`, value]));
}

/** The server's field errors (keyed `newDate`, …) as `BookingFieldErrors`. The three time boxes share one message. */
export function toBookingErrors(prefix: 'new' | 'booking', errors: Record<string, string | undefined>): BookingFieldErrors & { time?: string } {
  const result: BookingFieldErrors & { time?: string } = {};
  for (const key of KEYS) {
    if (key === 'hour' || key === 'minute' || key === 'period') {
      continue;
    }
    const message = errors[`${prefix}${SUFFIX[key]}`];
    if (message !== undefined) {
      result[key] = message;
    }
  }
  result.time = errors[`${prefix}TimeHour`] ?? errors[`${prefix}TimeMinute`] ?? errors[`${prefix}TimePeriod`] ?? errors[`${prefix}Time`];

  return result;
}

export interface AppointmentBookingFieldsProps {
  /** Prefix for the control ids, so two forms on one page never share an id. */
  idPrefix: string;
  fields: BookingFields;
  onChange: (patch: Partial<BookingFields>) => void;
  options: BookingFieldOptions;
  errors?: BookingFieldErrors & { time?: string };
  disabled?: boolean;
  notesLabel?: ReactNode;
  notesPlaceholder?: string;
  notesMaxLength?: number;
  /**
   * Optional first grid cell (calendar: the patient field), paired with Date on the same row.
   * Visits / profile leave it out and keep their own patient chrome above the form.
   */
  leading?: ReactNode;
}

export function AppointmentBookingFields({ idPrefix, fields, onChange, options, errors = {}, disabled = false, notesLabel, notesPlaceholder, notesMaxLength, leading }: AppointmentBookingFieldsProps) {
  const showClinic = fields.locationType === 'clinic' && (options.locations.length > 1 || options.requiresClinicLocation);

  return (
    <Grid>
      {leading}
      <Field id={`${idPrefix}-date`} label={t('physio.booking_fields.date')} required full={leading === undefined} error={errors.date}>
        <DatePicker id={`${idPrefix}-date`} required disabled={disabled} value={fields.date} onChange={(date) => onChange({ date })} />
      </Field>
      <Field id={`${idPrefix}-duration`} label={t('physio.booking_fields.duration')} required error={errors.duration}>
        <Select id={`${idPrefix}-duration`} required disabled={disabled} value={fields.duration} onChange={(event) => onChange({ duration: event.target.value })}>
          {Object.entries(options.durations).map(([value, label]) => (
            <option key={value} value={value}>
              {durationLabel(value, label)}
            </option>
          ))}
        </Select>
      </Field>
      <Field id={`${idPrefix}-time`} label={t('physio.booking_fields.time')} required error={errors.time}>
        <TimeField id={`${idPrefix}-time`} disabled={disabled} value={{ hour: fields.hour, minute: fields.minute, period: fields.period }} onChange={(patch) => onChange(patch)} />
      </Field>
      <Field id={`${idPrefix}-location`} label={t('physio.booking_fields.location')} required error={errors.locationType}>
        <Select
          id={`${idPrefix}-location`}
          required
          disabled={disabled}
          value={fields.locationType}
          onChange={(event) => {
            const next = event.target.value === 'private' ? 'private' : 'clinic';
            onChange(next === 'private' ? { locationType: 'private', locationId: '' } : { locationType: 'clinic' });
          }}
        >
          <option value="clinic">{t('physio.booking_fields.clinic')}</option>
          <option value="private">{t('physio.booking_fields.private')}</option>
        </Select>
      </Field>
      <Field id={`${idPrefix}-type`} label={t('physio.booking_fields.appointment_type')} required error={errors.type}>
        <Select id={`${idPrefix}-type`} required disabled={disabled} value={fields.type} onChange={(event) => onChange({ type: event.target.value })}>
          {Object.entries(options.types).map(([value, label]) => (
            <option key={value} value={value}>
              {typeLabel(value, label)}
            </option>
          ))}
        </Select>
      </Field>
      {showClinic ? (
        <Field id={`${idPrefix}-clinic`} label={t('physio.booking_fields.clinic_location')} required={options.requiresClinicLocation} full error={errors.locationId}>
          <Select id={`${idPrefix}-clinic`} disabled={disabled} value={fields.locationId} onChange={(event) => onChange({ locationId: event.target.value })}>
            <option value="">{t('physio.booking_fields.select')}</option>
            {options.locations.map((location) => (
              <option key={location.id} value={location.id}>
                {location.name}
              </option>
            ))}
          </Select>
        </Field>
      ) : null}
      <Field id={`${idPrefix}-notes`} label={notesLabel ?? t('physio.booking_fields.notes')} full error={errors.notes}>
        <Textarea id={`${idPrefix}-notes`} rows={3} disabled={disabled} maxLength={notesMaxLength} placeholder={notesPlaceholder} value={fields.notes} onChange={(event) => onChange({ notes: event.target.value })} />
      </Field>
    </Grid>
  );
}
