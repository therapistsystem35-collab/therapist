import type { ReactNode } from 'react';
import { Field } from '@/components/common/Field';
import { ArrowRightIcon, CheckIcon, MapPinIcon, StethoscopeIcon, UserIcon } from '@/components/common/icons';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Select } from '@/components/common/Select';
import type { BookingOptions, BookingPatientChoice, BookingTherapistOption } from '@/lib/api/patient/booking';
import { t } from '@/lib/i18n/t';

type Choice = { id: string; key?: string; name: string };

function ChoiceField({
  id,
  label,
  items,
  current,
  onChange,
}: {
  id: string;
  label: string;
  items: (Choice & { label?: string })[];
  current?: Choice;
  onChange: (key: string) => void;
}) {
  return (
    <Field id={id} label={label}>
      <Select id={id} value={current?.key ?? current?.id ?? ''} onChange={(event) => onChange(event.target.value)}>
        <option value="">{t('patient.mobile.select')}</option>
        {items.map((item) => (
          <option key={item.key ?? item.id} value={item.key ?? item.id}>
            {item.label ?? item.name}
          </option>
        ))}
      </Select>
    </Field>
  );
}

function Detail({ icon, label, name, children }: { icon: ReactNode; label: string; name: string; children?: ReactNode }) {
  return (
    <div className="pt-book-detail">
      <span aria-hidden="true">{icon}</span>
      <div>
        <p>{label}</p>
        <strong>
          <bdi>{name}</bdi>
        </strong>
        {children}
      </div>
    </div>
  );
}

export function BookingSetup({
  options,
  therapist,
  patient,
  location,
  onTherapist,
  onPatient,
  onLocation,
  onContinue,
}: {
  options: BookingOptions;
  therapist?: BookingTherapistOption;
  patient?: BookingPatientChoice;
  location?: Choice;
  onTherapist: (key: string) => void;
  onPatient: (key: string) => void;
  onLocation: (key: string) => void;
  onContinue?: () => void;
}) {
  const { copy, therapists } = options;
  const guided = Boolean(onContinue);
  const fileNumber = patient?.fileNo && (
    <p>
      {copy.fileNumber} <bdi dir="ltr">{patient.fileNo}</bdi>
    </p>
  );

  return (
    <div className="pt-book-setup">
      {guided && <h2>{t('patient.mobile.visit_details')}</h2>}
      {therapists.length > 1 || !therapist ? (
        <ChoiceField id="booking-therapist" label={copy.therapist} items={therapists} current={therapist} onChange={onTherapist} />
      ) : (
        <Detail icon={<StethoscopeIcon />} label={copy.therapist} name={guided ? therapist.name : copy.with.replace(':name', () => therapist.name)} />
      )}
      {therapist && (
        <>
          {therapist.patients.length > 1 || !patient ? (
            <div className="grid min-w-0 gap-1">
              <ChoiceField id="booking-patient" label={copy.who} items={therapist.patients} current={patient} onChange={onPatient} />
              {fileNumber}
            </div>
          ) : (
            <Detail icon={<UserIcon />} label={t('patient.mobile.patient')} name={patient.name}>
              {fileNumber}
            </Detail>
          )}
          {guided && therapist.locations.length > 1 && therapist.locations.length <= 4 ? (
            <div className="pt-book-locations">
              <strong>{copy.location}</strong>
              <SegmentedControl
                label={copy.location}
                value={location?.key ?? location?.id ?? ''}
                options={therapist.locations.map((item) => ({
                  value: item.key ?? item.id,
                  label: (
                    <>
                      <MapPinIcon aria-hidden="true" />
                      <bdi>{item.name}</bdi>
                      {item === location && <CheckIcon aria-hidden="true" />}
                    </>
                  ),
                }))}
                onChange={onLocation}
              />
            </div>
          ) : therapist.locations.length > 1 || !location ? (
            <ChoiceField id="booking-location" label={copy.location} items={therapist.locations} current={location} onChange={onLocation} />
          ) : (
            <Detail icon={<MapPinIcon />} label={copy.location} name={guided ? location.name : copy.at.replace(':name', () => location.name)} />
          )}
        </>
      )}
      {onContinue && (
        <button type="button" className="pt-action" disabled={!therapist || !location || !patient} onClick={onContinue}>
          {t('patient.mobile.continue')}
          <ArrowRightIcon aria-hidden="true" className="rtl:rotate-180" />
        </button>
      )}
    </div>
  );
}
