import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Field } from '@/components/common/Field';
import { Fieldset } from '@/components/common/Fieldset';
import { LockedValue } from '@/components/common/LockedValue';
import { Button } from '@/components/common/Button';
import { Alert } from '@/components/common/Alert';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { FileTextIcon, Icon, SendIcon } from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { NationalitySelect } from '@/components/common/NationalitySelect';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { InfoChip } from '@/components/common/InfoChip';
import { InfoActions, InfoGroup, InfoGroups } from '@/components/common/InfoGroup';
import { InlineLink } from '@/components/common/InlineLink';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { LockNotice, RecordFieldLabel, RecordFormCard, RecordFormFull, RecordFormGrid, RecordFormSection, RecordHeadBadges, RecordSaveBar } from '@/components/common/RecordForm';
import { SectionCard } from '@/components/common/SectionCard';
import { StatePill, type StatePillTone } from '@/components/common/StatePill';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { RecordTitle } from '@/components/common/layout/RecordTitle';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import { httpStatus } from '../../../lib/api/errorPolicy';
import {
  useResendReportsAccess,
  useSaveSubjectiveInfo,
  useSubjectiveInfo,
  type ProfileForm,
  type SubjectiveHandoff,
  type SubjectiveInfo,
  type SubjectiveTab,
} from '../../../lib/api/physio/patientRecord';
import { usePatientProfile, type PatientProfile } from '../../../lib/api/physio/patientProfile';
import { useBookPatientAppointment, usePatientAppointments, type PatientBookingFields } from '../../../lib/api/physio/appointments';
import { formatTelInputDisplay, type PhoneCountryOption } from '../../../lib/phone';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { useFormModal, type FormModalState } from '../../../lib/hooks/useFormModal';
import { formatDay, formatMonthDay } from '../../../lib/dates/format';
import { useLocale } from '../../../lib/i18n/I18nProvider';
import { AppointmentBookingFields, fromBookingPatch, toBookingErrors, toBookingFields } from '../../shared/appointments/AppointmentBookingFields';
import { PatientRecordNav } from './PatientRecordNav';
import { DatePicker } from '@/components/common/DatePicker';
import { t, tChoice } from '@/lib/i18n/t';

type Tab = SubjectiveTab;

const PATIENTS_URL = '/physio-dashboard/patients';
const FORM_ID = 'subjective-info-form';
const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown'];
/** [stored value, physio.patients_subjective_info_page key]: the value stays English, the label follows the locale. */
const EDUCATION = [
  ['', 'select_dash'],
  ['Primary', 'education_primary'],
  ['Secondary', 'education_secondary'],
  ['University', 'education_university'],
  ['Postgraduate', 'education_postgraduate'],
] as const;
const MARITAL = [
  ['', 'select_dash'],
  ['single', 'marital_single'],
  ['married', 'marital_married'],
  ['divorced', 'marital_divorced'],
  ['widowed', 'marital_widowed'],
] as const;
const subjectiveOptions = (options: readonly (readonly [string, string])[]): [string, string][] =>
  options.map(([value, key]) => [value, t(`physio.patients_subjective_info_page.${key}`)]);
/** "Unknown" is stored as is; the other blood types read the same in both languages. */
const bloodLabel = (type: string): string => (type === 'Unknown' ? t('physio.patients_subjective_info_page.blood_unknown') : type);

/** PatientIdentityService::SHARED_IDENTITY_FIELDS: when one of them is not in `editable`, the identity is locked. */
const IDENTITY_FIELDS = ['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender', 'nationality', 'phone', 'email', 'blood_type', 'address'];

/** SubjectiveInfoResource `reports_access.label` (PatientReportsAccessStatus) → the pill (Filament overview-body badge classes). */
const REPORTS_ACCESS: Record<string, { key: string; tone: StatePillTone }> = {
  Accepted: { key: 'files_access_accepted', tone: 'success' },
  Pending: { key: 'files_access_pending', tone: 'warning' },
  Declined: { key: 'files_access_declined', tone: 'danger' },
  'Not requested': { key: 'files_access_not_requested', tone: 'neutral' },
};

function capitalizeName(value: string): string {
  if (!/[A-Za-z]/.test(value)) return value;
  return value.replace(/(^|[\s-'])([a-z])/g, (_match, boundary: string, letter: string) => boundary + letter.toUpperCase());
}

function todayIso(): string {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function lockedDob(value: string, age: string | null, locale: 'en' | 'ar'): string {
  if (value === '') return '';
  const [year, month, day] = value.split('-').map(Number);
  if (!year || !month || !day) return value;
  if (locale === 'ar') {
    // The header's age comes as English "34 yrs"; Arabic prints the day and the years itself.
    const years = /^(\d+)/.exec(age ?? '');
    const label = formatDay(value, locale) ?? value;
    return years ? `${label} · ${tChoice('physio.patients_patient_profile_page.age_years', Number(years[1]), { count: Number(years[1]) })}` : label;
  }
  const label = new Date(year, month - 1, day).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  return age ? `${label} · ${age}` : label;
}

function blankBooking(): PatientBookingFields {
  return { bookingDate: todayIso(), bookingTimeHour: '9', bookingTimeMinute: '00', bookingTimePeriod: 'AM', bookingDuration: '45', bookingType: 'followup', bookingLocationType: 'clinic', bookingTherapistLocationId: '', bookingNotes: '' };
}

const caps = (text: string, hint?: string): ReactNode => <RecordFieldLabel hint={hint}>{text}</RecordFieldLabel>;

export function SubjectiveInfoPage(): ReactNode {
  const [params] = useSearchParams();
  const patientId = params.get('patient_id') ?? '';
  const query = useSubjectiveInfo(patientId);
  const profile = usePatientProfile(patientId);
  const resendAccess = useResendReportsAccess(patientId);
  const save = useSaveSubjectiveInfo(patientId);
  const booking = useFormModal(useBookPatientAppointment(patientId), { empty: blankBooking, variables: (fields) => fields });
  const [tab, setTab] = useState<Tab>('overview');
  const [draft, setDraft] = useState<ProfileForm | null>(null);
  const [blood, setBlood] = useState<string | null>(null);
  const [dirty, setDirty] = useState(false);
  /** 422 fields the user changed since the failed save: their message goes away. */
  const [fixed, setFixed] = useState<ReadonlySet<string>>(new Set());
  const [handoff, setHandoff] = useState<SubjectiveHandoff | null>(null);

  const data = query.data;
  const { locale } = useLocale();
  // The trail is drawn in the page body, so the top bar keeps the panel label ("Physio"), as on the Filament page.
  usePageMeta({ title: t('physio.patients_subjective_info_page.subjective_info'), header: 'panel' });

  const form = draft ?? data?.profileForm ?? {};
  const bloodType = blood ?? data?.form_blood_type ?? '';
  const countries = data?.phone_countries ?? [];
  const nationalities: PhoneCountryOption[] = (data?.nationalities ?? []).map((option) => ({ ...option, dial: '' }));

  const fieldErrors = Object.fromEntries(Object.entries(save.fieldErrors).filter(([key]) => !fixed.has(key)));

  const send = (confirmHandoff: boolean): void => {
    setFixed(new Set());
    save.mutate({ tab, profileForm: form, form_blood_type: bloodType, confirm_handoff: confirmHandoff }, {
      onSuccess: (result) => {
        if (!result.saved) {
          setHandoff(result.handoff);
          return;
        }
        setHandoff(null);
        setDirty(false);
        setDraft(null);
        setBlood(null);
        save.reset();
      },
    });
  };

  const change = (key: string, value: string): void => {
    setDraft({ ...form, [key]: value });
    setDirty(true);
    setFixed((current) => new Set(current).add(`profileForm.${key}`));
  };

  const submit = (event: FormEvent): void => {
    event.preventDefault();
    send(false);
  };

  const discard = (): void => {
    setDraft(null);
    setBlood(null);
    setDirty(false);
    save.reset();
  };

  if (patientId === '') {
    return (
      <Page>
        <EmptyState title={t('physio.patients_subjective_info_page.choose_a_patient')} description={t('physio.patients_subjective_info_page.open_subjective_info_from_a_patient_profile')} size="compact" icon={FileTextIcon} />
      </Page>
    );
  }

  const profileUrl = `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;
  const failedStatus = httpStatus(query.error);
  const trail = (
    <Breadcrumb
      appearance="page"
      truncate
      items={[
        { url: PATIENTS_URL, label: t('physio.patients_subjective_info_page.patients') },
        { url: profileUrl, label: data?.name || profile.data?.name || t('physio.patients_subjective_info_page.patient') },
        { url: null, label: t('physio.patients_subjective_info_page.subjective_info') },
      ]}
    />
  );
  const title = <RecordTitle>{t('physio.patients_subjective_info_page.subjective_info')}</RecordTitle>;

  // The summary card needs the profile too; wait for it unless it failed (then the card offers a retry).
  if (!data || (profile.data === undefined && !profile.isError)) {
    return (
      <Page>
        <Stack gap="4">
          {trail}
          <PatientRecordNav patientId={patientId} current="intake" profileUrl={profileUrl} compactOnly />
          {title}
          {query.isPending || (data && profile.isPending) ? (
            <PageSkeleton variant="form" />
          ) : query.isError && failedStatus !== 403 && failedStatus !== 404 ? (
            <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
          ) : (
            <EmptyState title={t('physio.patients_subjective_info_page.no_record')} description={t('physio.patients_subjective_info_page.this_patient_is_not_on_your_list')} size="compact" icon={FileTextIcon} />
          )}
        </Stack>
      </Page>
    );
  }

  const editable = new Set(data.editable);
  const identityLocked = IDENTITY_FIELDS.some((field) => !editable.has(field));
  const text = (key: string): string => String(form[key] ?? '');
  const access = REPORTS_ACCESS[data.reports_access.label];

  const saveBar = (
    <RecordSaveBar
      formId={FORM_ID}
      dirty={dirty}
      busy={save.isPending}
      note={dirty ? t('physio.patients_subjective_info_page.unsaved_changes') : t('physio.patients_subjective_info_page.no_unsaved_changes')}
      saveLabel={t('physio.patients_subjective_info_page.save_changes')}
      busyLabel={t('physio.patients_subjective_info_page.saving')}
      discardLabel={t('physio.patients_subjective_info_page.discard')}
      onDiscard={dirty ? discard : undefined}
    />
  );

  return (
    <Page>
      <Stack gap="4">
        {trail}
        <PatientRecordNav patientId={patientId} current="intake" profileUrl={profileUrl} appointmentsUrl={data.links.appointments} compactOnly />
        {title}

        {profile.data ? (
          <SummaryCard info={data} profile={profile.data} onBook={() => booking.openWith()} />
        ) : (
          <ErrorState size="compact" onRetry={() => void profile.refetch()} retrying={profile.isFetching} />
        )}

        <Tabs
          appearance="record"
          label={t('physio.patients_subjective_info_page.subjective_info_sections')}
          value={tab}
          onChange={(id) => setTab(id as Tab)}
          tabs={[
            { id: 'overview', label: t('physio.patients_subjective_info_page.overview') },
            { id: 'clinical', label: t('physio.patients_subjective_info_page.demographic') },
          ]}
        >
          <form id={FORM_ID} onSubmit={submit}>
            {tab === 'overview' ? (
              <RecordFormCard
                eyebrow={t('physio.patients_subjective_info_page.identity_contact')}
                subtitle={identityLocked
                  ? <LockNotice>{t('physio.patients_subjective_info_page.identity_locked')}</LockNotice>
                  : t('physio.patients_subjective_info_page.edit_fields_directly_save_when_something_changes')}
                aside={(
                  <RecordHeadBadges>
                    <StatePill tone={access?.tone ?? 'neutral'} title={t('physio.patients_subjective_info_page.files_access_hint')}>
                      {t('physio.reports_access.label', { status: access ? t(`physio.patients_subjective_info_page.${access.key}`) : data.reports_access.label })}
                    </StatePill>
                    {data.reports_access.can_resend ? (
                      <Button variant="secondary" size="sm" type="button" disabled={resendAccess.isPending} busy={resendAccess.isPending} icon={<Icon icon={SendIcon} />} onClick={() => resendAccess.mutate()}>{t('physio.reports_access.resend')}</Button>
                    ) : null}
                  </RecordHeadBadges>
                )}
              >
                <Fieldset disabled={save.isPending}>
                  <RecordFormGrid>
                    <IdentityField id="pi-first-name" label={t('physio.patients_subjective_info_page.first_name')} field="first_name" value={text('first_name')} placeholder={t('physio.patients_subjective_info_page.first_name')} autoComplete="given-name" capitalize editable={editable.has('first_name')} error={fieldErrors['profileForm.first_name']} onChange={change} />
                    <IdentityField id="pi-last-name" label={t('physio.patients_subjective_info_page.last_name')} field="last_name" value={text('last_name')} placeholder={t('physio.patients_subjective_info_page.last_name')} autoComplete="family-name" capitalize editable={editable.has('last_name')} error={fieldErrors['profileForm.last_name']} onChange={change} />
                    <IdentityField id="pi-middle-name" label={t('physio.patients_subjective_info_page.middle_name')} field="middle_name" value={text('middle_name')} placeholder={t('physio.patients_subjective_info_page.middle_name')} autoComplete="additional-name" capitalize editable={editable.has('middle_name')} error={fieldErrors['profileForm.middle_name']} onChange={change} />
                    <Field id="pi-nationality" label={caps(t('physio.patients_subjective_info_page.nationality'))} error={fieldErrors['profileForm.nationality']}>
                      {editable.has('nationality') ? (
                        <NationalitySelect id="pi-nationality" options={nationalities} value={text('nationality')} onChange={(value) => change('nationality', value)} />
                      ) : (
                        <LockedValue appearance="record" id="pi-nationality" value={data.nationality ?? text('nationality')} />
                      )}
                    </Field>
                    <Field id="pi-gender" label={caps(t('physio.patients_subjective_info_page.gender'))} error={fieldErrors['profileForm.gender']}>
                      {editable.has('gender') ? (
                        <Select id="pi-gender" value={text('gender')} onChange={(event) => change('gender', event.target.value)}>
                          <option value="">{t('physio.patients_subjective_info_page.select')}</option>
                          <option value="male">{t('physio.patients_subjective_info_page.male')}</option>
                          <option value="female">{t('physio.patients_subjective_info_page.female')}</option>
                        </Select>
                      ) : (
                        <LockedValue appearance="record" id="pi-gender" value={text('gender') === 'male' || text('gender') === 'female' ? t(`physio.patients_subjective_info_page.${text('gender')}`) : (data.gender ?? '')} />
                      )}
                    </Field>
                    <Field id="pi-blood-type" label={caps(t('physio.patients_subjective_info_page.blood_type'))} error={fieldErrors.form_blood_type}>
                      {editable.has('blood_type') ? (
                        <Select
                          id="pi-blood-type"
                          value={bloodType}
                          onChange={(event) => {
                            setBlood(event.target.value);
                            setDirty(true);
                            setFixed((current) => new Set(current).add('form_blood_type'));
                          }}
                        >
                          <option value="">{t('physio.patients_subjective_info_page.select')}</option>
                          {BLOOD_TYPES.map((type) => <option key={type} value={type}>{bloodLabel(type)}</option>)}
                        </Select>
                      ) : (
                        <LockedValue appearance="record" id="pi-blood-type" value={bloodLabel(bloodType)} />
                      )}
                    </Field>
                    <Field id="pi-dob" label={caps(t('physio.patients_subjective_info_page.date_of_birth'))} error={fieldErrors['profileForm.date_of_birth']}>
                      {editable.has('date_of_birth') ? (
                        <DatePicker id="pi-dob" max={todayIso()} value={text('date_of_birth')} onChange={(value) => change('date_of_birth', value)} />
                      ) : (
                        <LockedValue appearance="record" id="pi-dob" value={lockedDob(text('date_of_birth'), data.age, locale)} />
                      )}
                    </Field>
                    <IdentityField id="pi-email" label={t('physio.patients_subjective_info_page.email')} field="email" type="email" value={text('email')} placeholder={t('physio.patients_subjective_info_page.email_example_com')} autoComplete="email" editable={editable.has('email')} error={fieldErrors['profileForm.email']} onChange={change} />
                    <Field id="pi-phone" label={caps(t('physio.patients_subjective_info_page.tel'))} error={fieldErrors['profileForm.phone']}>
                      {editable.has('phone') ? (
                        <PhoneCountryInput ltr id="pi-phone" options={countries} value={text('phone')} errorKey="profileForm.phone" error={fieldErrors['profileForm.phone']} onChange={(value) => change('phone', value)} />
                      ) : (
                        <LockedValue appearance="record" ltr id="pi-phone" value={formatTelInputDisplay(text('phone'))} />
                      )}
                    </Field>
                    <RecordFormFull>
                      <Field id="pi-address" label={caps(t('physio.patients_subjective_info_page.address'), t('physio.patients_subjective_info_page.address_hint'))} error={fieldErrors['profileForm.address']}>
                        {editable.has('address') ? (
                          <Textarea id="pi-address" rows={3} placeholder={t('physio.patients_subjective_info_page.town_district_street_building_floor')} value={text('address')} onChange={(event) => change('address', event.target.value)} />
                        ) : (
                          <LockedValue appearance="record" id="pi-address" value={text('address')} multiline />
                        )}
                      </Field>
                    </RecordFormFull>
                  </RecordFormGrid>

                  <RecordFormSection title={t('physio.patients_subjective_info_page.emergency_contact')} description={t('physio.patients_subjective_info_page.name_relationship_and_family_telephone_for_emergencies')}>
                    <RecordFormGrid>
                      <PlainField id="pi-emer-name" label={t('physio.patients_subjective_info_page.contact_name')} value={text('emergency_contact_name')} placeholder={t('physio.patients_subjective_info_page.full_name')} autoComplete="name" capitalize error={fieldErrors['profileForm.emergency_contact_name']} onChange={(value) => change('emergency_contact_name', value)} />
                      <PlainField id="pi-emer-relation" label={t('physio.patients_subjective_info_page.relationship')} value={text('emergency_contact_relation')} placeholder={t('physio.patients_subjective_info_page.e_g_father_sibling')} error={fieldErrors['profileForm.emergency_contact_relation']} onChange={(value) => change('emergency_contact_relation', value)} />
                      <Field id="pi-fam-tel" label={caps(t('physio.patients_subjective_info_page.family_tel'))} error={fieldErrors['profileForm.family_tel']}>
                        <PhoneCountryInput ltr id="pi-fam-tel" options={countries} value={text('family_tel')} errorKey="profileForm.family_tel" error={fieldErrors['profileForm.family_tel']} onChange={(value) => change('family_tel', value)} />
                      </Field>
                    </RecordFormGrid>
                  </RecordFormSection>

                  <RecordFormSection title={t('physio.patients_subjective_info_page.insurance')} description={t('physio.patients_subjective_info_page.provider_and_policy_details_shared_across_the_patient')}>
                    <RecordFormGrid>
                      <PlainField id="pi-insurance-provider" label={t('physio.patients_subjective_info_page.insurance_provider')} value={text('insurance_provider')} placeholder={t('physio.patients_subjective_info_page.e_g_nssf_allianz_axa')} error={fieldErrors['profileForm.insurance_provider']} onChange={(value) => change('insurance_provider', value)} />
                      <PlainField id="pi-insurance-holder" label={t('physio.patients_subjective_info_page.holder_name')} value={text('insurance_holder_name')} placeholder={t('physio.patients_subjective_info_page.full_name_on_policy')} capitalize error={fieldErrors['profileForm.insurance_holder_name']} onChange={(value) => change('insurance_holder_name', value)} />
                      <Field id="ins-phone" label={caps(t('physio.patients_subjective_info_page.insurance_tel'))} error={fieldErrors['profileForm.insurance_phone']}>
                        <PhoneCountryInput ltr id="ins-phone" options={countries} value={text('insurance_phone')} errorKey="profileForm.insurance_phone" error={fieldErrors['profileForm.insurance_phone']} onChange={(value) => change('insurance_phone', value)} />
                      </Field>
                    </RecordFormGrid>
                  </RecordFormSection>
                </Fieldset>
                {saveBar}
              </RecordFormCard>
            ) : (
              <RecordFormCard eyebrow={t('physio.patients_subjective_info_page.demographic')} subtitle={t('physio.patients_subjective_info_page.edit_fields_directly_save_when_something_changes')}>
                <Fieldset disabled={save.isPending}>
                  <RecordFormSection divider={false} title={t('physio.patients_subjective_info_page.social_background')} description={t('physio.patients_subjective_info_page.fill_when_clinically_relevant')}>
                    <RecordFormGrid>
                      <PlainField id="so-prof" label={t('physio.patients_subjective_info_page.profession')} value={text('profession')} placeholder={t('physio.patients_subjective_info_page.e_g_engineer')} error={fieldErrors['profileForm.profession']} onChange={(value) => change('profession', value)} />
                      <SelectField id="so-edu" label={t('physio.patients_subjective_info_page.education_level')} value={text('educational_level')} options={subjectiveOptions(EDUCATION)} error={fieldErrors['profileForm.educational_level']} onChange={(value) => change('educational_level', value)} />
                      <SelectField id="so-marital" label={t('physio.patients_subjective_info_page.social_status')} value={text('marital_status')} options={subjectiveOptions(MARITAL)} error={fieldErrors['profileForm.marital_status']} onChange={(value) => change('marital_status', value)} />
                      <PlainField id="so-children" label={t('physio.patients_subjective_info_page.no_of_children')} type="number" value={text('nb_children')} placeholder="0" error={fieldErrors['profileForm.nb_children']} onChange={(value) => change('nb_children', value)} />
                      <PlainField id="so-mother" label={t('physio.patients_subjective_info_page.mother_name')} value={text('mother_name')} placeholder={t('physio.patients_subjective_info_page.mother_s_full_name')} capitalize error={fieldErrors['profileForm.mother_name']} onChange={(value) => change('mother_name', value)} />
                      <PlainField id="so-father" label={t('physio.patients_subjective_info_page.father_name')} value={text('father_name')} placeholder={t('physio.patients_subjective_info_page.father_s_full_name')} capitalize error={fieldErrors['profileForm.father_name']} onChange={(value) => change('father_name', value)} />
                      <Field id="so-first-visit" label={caps(t('physio.patients_subjective_info_page.date_of_1st_visit'))} error={fieldErrors['profileForm.first_visit_date']}>
                        <DatePicker id="so-first-visit" max={todayIso()} value={text('first_visit_date')} onChange={(value) => change('first_visit_date', value)} />
                      </Field>
                      <PlainField id="so-workplace" label={t('physio.patients_subjective_info_page.workplace_employer')} value={text('workplace')} placeholder={t('physio.patients_subjective_info_page.company_or_employer_name')} error={fieldErrors['profileForm.workplace']} onChange={(value) => change('workplace', value)} />
                      <Field id="so-work-phone" label={caps(t('physio.patients_subjective_info_page.work_phone'))} error={fieldErrors['profileForm.work_phone']}>
                        <PhoneCountryInput ltr id="so-work-phone" options={countries} value={text('work_phone')} errorKey="profileForm.work_phone" error={fieldErrors['profileForm.work_phone']} onChange={(value) => change('work_phone', value)} />
                      </Field>
                    </RecordFormGrid>
                  </RecordFormSection>

                  <RecordFormSection title={t('physio.patients_subjective_info_page.note')}>
                    <Field id="clinical-note" label={caps(t('physio.patients_subjective_info_page.clinical_note'))} error={fieldErrors['profileForm.clinical_note']}>
                      <Textarea id="clinical-note" rows={5} placeholder={t('physio.patients_subjective_info_page.general_clinical_observations_reminders_or')} value={text('clinical_note')} onChange={(event) => change('clinical_note', event.target.value)} />
                    </Field>
                  </RecordFormSection>
                </Fieldset>
                {saveBar}
              </RecordFormCard>
            )}
          </form>
        </Tabs>
      </Stack>

      <ConfirmModal
        dialogId="subjective-handoff"
        open={handoff !== null}
        title={t('physio.patients_subjective_info_page.transfer_portal_access_to_patient')}
        onClose={() => setHandoff(null)}
        locked={save.isPending}
        onConfirm={() => send(true)}
        confirmLabel={t('physio.patients_subjective_info_page.confirm_transfer')}
        busy={save.isPending}
        busyLabel={t('physio.patients_subjective_info_page.saving')}
        confirmDisabled={save.isPending}
      >
        {handoff ? (
          <Stack gap="2">
            <Text>{t('physio.patients_subjective_info_page.guardian')}<Text as="strong" weight="semibold">{handoff.guardian_name}</Text> ({handoff.relationship}{t('physio.patients_subjective_info_page.will_lose_portal_access_to_this_patient')}</Text>
            <Text><Text as="strong" weight="semibold">{handoff.patient_name}</Text>{t('physio.patients_subjective_info_page.will_sign_in_with_their_own_phone_number')}</Text>
            <Text tone="muted">{t('physio.patients_subjective_info_page.the_guardian_relationship_stays_on_file_only')}</Text>
          </Stack>
        ) : null}
      </ConfirmModal>

      <FormModal
        title={t('physio.patients_patient_profile_page.new_appointment')}
        subtitle={t('physio.patients_patient_profile_page.schedule_a_session')}
        dialogId="booking"
        size="md"
        submitLabel={t('physio.patients_patient_profile_page.save_appointment')}
        cancelLabel={t('physio.patients_patient_profile_page.cancel')}
        busyLabel={t('physio.patients_patient_profile_page.saving')}
        {...booking.modal}
      >
        <BookingFields patientId={patientId} form={booking} />
      </FormModal>
    </Page>
  );
}

/**
 * "Patient information" as on the Filament Subjective Info page (patient-info-summary with showExtendedDetails and
 * infoActionsMode 'profile-links'): Identity, Contact and Additional details boxes, then the Cases and Next visit
 * tiles stacked. Open on load at every width and not remembered (the page's Alpine `infoOpen: true`).
 */
function SummaryCard({ info, profile, onBook }: { info: SubjectiveInfo; profile: PatientProfile; onBook: () => void }) {
  const { locale } = useLocale();
  const active = profile.active_cases > 0;
  const tel = profile.phone ? profile.phone.trim().replace(/\s+/g, '') : '';
  const next = profile.next_appointment;
  const nextLabel = next ? `${formatMonthDay(next.date, locale) ?? next.date}${next.time ? ` · ${next.time}` : ''}` : null;
  const field = (key: string): string => String(info.profileForm[key] ?? '').trim();
  const familyTel = field('family_tel');
  const familyUri = familyTel.replace(/\s+/g, '');
  const contact = [field('emergency_contact_name'), field('emergency_contact_relation')].filter((part) => part !== '').join(' · ');
  const emergency = contact !== '' || familyTel !== '' ? (
    <>
      {contact}
      {familyTel !== '' ? (
        <>
          {contact !== '' ? ' · ' : null}
          <InlineLink variant="info" dir="ltr" href={`tel:${familyUri}`}>{formatTelInputDisplay(familyTel)}</InlineLink>
        </>
      ) : null}
    </>
  ) : null;

  return (
    <SectionCard
      eyebrow={t('physio.patients_patient_profile_page.patient_information')}
      subtitle={t('physio.patients_subjective_info_page.demographics_contact_clinical')}
      collapsedSubtitle={t('physio.patients_patient_profile_page.show_details')}
      badge={<Badge tone={active ? 'success' : 'neutral'} appearance="record">{active ? t('physio.patients_patient_profile_page.active') : t('physio.patients_patient_profile_page.inactive')}</Badge>}
      toggleLabel={active ? t('physio.patients_patient_profile_page.patient_information_active') : t('physio.patients_patient_profile_page.patient_information_inactive')}
      collapsible
    >
      <InfoGroups details>
        <InfoGroup
          title={t('physio.patients_patient_profile_page.identity')}
          rows={[
            { label: t('physio.patients_patient_profile_page.file_number'), value: profile.file_no },
            { label: t('physio.patients_patient_profile_page.age'), value: profile.age_years === null ? null : tChoice('physio.patients_patient_profile_page.age_years', profile.age_years, { count: profile.age_years }) },
            { label: t('physio.patients_patient_profile_page.gender'), value: profile.gender_key === null ? null : t(`physio.patients_patient_profile_page.${profile.gender_key}`) },
            { label: t('physio.patients_patient_profile_page.date_of_birth'), value: formatDay(profile.date_of_birth, locale) },
          ]}
        />
        <InfoGroup
          title={t('physio.patients_patient_profile_page.contact')}
          rows={[
            {
              label: t('physio.patients_patient_profile_page.phone'),
              value: tel !== '' ? <InlineLink variant="info" dir="ltr" href={`tel:${tel}`}>{profile.phone_display ?? profile.phone}</InlineLink> : null,
            },
            {
              label: t('physio.patients_patient_profile_page.email'),
              value: profile.email ? <InlineLink variant="info" truncate href={`mailto:${profile.email}`}>{profile.email}</InlineLink> : null,
            },
          ]}
        />
        <InfoGroup
          details
          title={t('physio.patients_subjective_info_page.additional_details')}
          rows={[
            { label: t('physio.patients_subjective_info_page.nationality'), value: info.nationality },
            { label: t('physio.patients_subjective_info_page.blood_type'), value: info.form_blood_type },
            { label: t('physio.patients_subjective_info_page.address'), value: field('address') },
            { label: t('physio.patients_subjective_info_page.emergency'), value: emergency },
          ]}
        />
        <InfoActions stacked label={t('physio.patients_patient_profile_page.patient_shortcuts')}>
          <InfoChip
            label={t('physio.patients_patient_profile_page.cases')}
            value={profile.total_cases > 0 ? t('physio.patients_patient_profile_page.cases_active', { count: profile.active_cases }) : t('physio.patients_patient_profile_page.none_yet')}
            suffix={profile.total_cases > 0 && profile.total_cases !== profile.active_cases ? t('physio.patients_patient_profile_page.cases_of_total', { total: profile.total_cases }) : undefined}
            to={info.links.profile}
          />
          {nextLabel !== null ? (
            <InfoChip label={t('physio.patients_patient_profile_page.next_visit')} value={nextLabel} to={info.links.appointments} />
          ) : (
            <InfoChip label={t('physio.patients_patient_profile_page.next_visit')} value={t('physio.patients_patient_profile_page.book_now')} onClick={onBook} />
          )}
        </InfoActions>
      </InfoGroups>
    </SectionCard>
  );
}

type BookingForm = Pick<FormModalState<PatientBookingFields, unknown>, 'fields' | 'set' | 'errors' | 'modal'>;

/** The profile's booking modal body ("Book now"); mounts only while the modal is open, so the pickers load on demand. */
function BookingFields({ patientId, form }: { patientId: string; form: BookingForm }) {
  const options = usePatientAppointments(patientId);
  const data = options.data;
  const { fields, set } = form;
  const defaultLocation = data?.default_location_id ?? '';

  useEffect(() => {
    if (fields.bookingLocationType === 'clinic' && fields.bookingTherapistLocationId === '' && defaultLocation !== '') set({ bookingTherapistLocationId: defaultLocation });
  }, [defaultLocation, fields.bookingLocationType, fields.bookingTherapistLocationId, set]);

  return (
    <Fieldset disabled={form.modal.busy}>
      <AppointmentBookingFields
        idPrefix="booking"
        fields={toBookingFields('booking', fields)}
        onChange={(patch) => set(fromBookingPatch('booking', patch) as Partial<PatientBookingFields>)}
        errors={toBookingErrors('booking', form.errors)}
        options={{
          durations: data?.durations ?? { '45': '45 min' },
          types: data?.types ?? { followup: 'Follow-up' },
          locations: data?.locations ?? [],
          requiresClinicLocation: data?.requires_clinic_location ?? false,
        }}
        notesPlaceholder={t('physio.patients_patient_profile_page.notes_placeholder')}
      />
      {!data?.reminders_enabled && data ? <Alert tone="warning">{t('physio.patients_patient_profile_page.reminders_are_off_for_this_patient')}</Alert> : null}
    </Fieldset>
  );
}

function IdentityField({
  id, label, field, value, placeholder, editable, error, onChange, type = 'text', autoComplete, capitalize = false,
}: {
  id: string;
  label: string;
  field: string;
  value: string;
  placeholder: string;
  editable: boolean;
  error?: string;
  onChange: (key: string, value: string) => void;
  type?: string;
  autoComplete?: string;
  capitalize?: boolean;
}): ReactNode {
  return (
    <Field id={id} label={caps(label)} error={error}>
      {editable ? (
        <Input
          id={id}
          type={type}
          value={value}
          placeholder={placeholder}
          autoComplete={autoComplete}
          onChange={(event) => onChange(field, event.target.value)}
          onBlur={capitalize ? (event) => {
            const next = capitalizeName(event.target.value);
            if (next !== event.target.value) onChange(field, next);
          } : undefined}
        />
      ) : (
        <LockedValue appearance="record" id={id} value={value} />
      )}
    </Field>
  );
}

function PlainField({
  id, label, value, placeholder, error, onChange, type = 'text', autoComplete, capitalize = false,
}: {
  id: string;
  label: string;
  value: string;
  placeholder: string;
  error?: string;
  onChange: (value: string) => void;
  type?: string;
  autoComplete?: string;
  capitalize?: boolean;
}): ReactNode {
  return (
    <Field id={id} label={caps(label)} error={error}>
      <Input
        id={id}
        type={type}
        value={value}
        placeholder={placeholder}
        autoComplete={autoComplete}
        min={type === 'number' ? 0 : undefined}
        onChange={(event) => onChange(event.target.value)}
        onBlur={capitalize ? (event) => {
          const next = capitalizeName(event.target.value);
          if (next !== event.target.value) onChange(next);
        } : undefined}
      />
    </Field>
  );
}

function SelectField({
  id, label, value, options, error, onChange,
}: {
  id: string;
  label: string;
  value: string;
  options: readonly (readonly [string, string])[];
  error?: string;
  onChange: (value: string) => void;
}): ReactNode {
  return (
    <Field id={id} label={caps(label)} error={error}>
      <Select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        {options.map(([optionValue, optionLabel]) => <option key={optionValue || 'empty'} value={optionValue}>{optionLabel}</option>)}
      </Select>
    </Field>
  );
}
