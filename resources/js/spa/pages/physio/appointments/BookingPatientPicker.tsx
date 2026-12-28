import { useState, type ReactNode } from 'react';
import { Text } from '@/components/common/Text';
import { Combobox, ComboboxOption } from '@/components/common/Combobox';
import { Ltr } from '@/components/common/Ltr';
import { useCalendarPatientSearch, type CalendarSearchHit } from '@/lib/api/physio/appointments';
import { t } from '@/lib/i18n/t';

type WalkIn = { key: 'walk-in'; kind: 'walk-in'; name: string };
type PatientChoice = CalendarSearchHit | WalkIn;

/**
 * The booking modal's Patient field: search the therapist's patient files (and walk-in names booked before)
 * by name or phone, or keep what was typed as a new walk-in. A patient file sets `selectedPatientId`;
 * a past walk-in name or the typed text books a walk-in under `newPatient`.
 */
export function BookingPatientPicker({ id, patientId, name, invalid = false, disabled = false, 'aria-describedby': describedBy, onChange }: {
  id: string;
  disabled?: boolean;
  patientId: string;
  name: string;
  /** Set by the surrounding Field from its error. */
  invalid?: boolean;
  'aria-describedby'?: string;
  onChange: (fields: { selectedPatientId: string; newPatient: string }) => void;
}): ReactNode {
  const [term, setTerm] = useState('');
  const search = useCalendarPatientSearch(term);
  const typed = term.trim();
  const hits = typed.length >= 2 ? (search.data ?? []) : [];
  // The typed text is always on offer as a walk-in, last, once the search has answered (Enter on it books a walk-in).
  const offerWalkIn = typed.length >= 2 && !(search.isFetching && hits.length === 0);
  const options: PatientChoice[] = offerWalkIn ? [...hits, { key: 'walk-in', kind: 'walk-in', name: typed }] : hits;

  return (
    <Combobox<PatientChoice>
      id={id}
      options={options}
      getKey={(option) => option.key}
      value={name !== '' ? 'chosen' : ''}
      valueLabel={(
        <>
          <Text as="span" size="inherit" tone="inherit" dir="auto" truncate>{name}</Text>
          {patientId === '' ? <Text as="span" size="inherit" tone="muted" nowrap>{t('physio.appointments_page.walk_in')}</Text> : null}
        </>
      )}
      onChange={(option) => onChange({ selectedPatientId: option.kind === 'patient' ? option.id : '', newPatient: option.name })}
      onQueryChange={setTerm}
      loading={search.isFetching}
      invalid={invalid}
      disabled={disabled}
      aria-describedby={describedBy}
      renderValue={(option) => option.name}
      renderOption={(option) => (option.kind === 'walk-in'
        ? <ComboboxOption title={t('physio.appointments_page.use_as_walk_in', { name: option.name })} meta={hits.length === 0 ? t('physio.appointments_page.no_patients_found') : undefined} />
        : <ComboboxOption title={option.name} meta={option.kind === 'guest' ? t('physio.appointments_page.walk_in') : option.phone ? <Ltr>{option.phone}</Ltr> : option.phone} />)}
      placeholder={t('physio.appointments_page.search_patient_or_walk_in')}
      searchPlaceholder={t('physio.appointments_page.name_or_phone')}
      emptyText={typed.length < 2 ? t('physio.appointments_page.type_at_least_2_characters') : t('physio.appointments_page.no_patients_found')}
    />
  );
}
