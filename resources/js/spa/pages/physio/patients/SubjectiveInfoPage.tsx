import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Field } from '@/components/common/Field';
import { Fieldset } from '@/components/common/Fieldset';
import { LockedValue } from '@/components/common/LockedValue';
import { Button } from '@/components/common/Button';
import { useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FileTextIcon } from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { NationalitySelect } from '@/components/common/NationalitySelect';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { httpStatus } from '../../../lib/api/errorPolicy';
import { queryKeys } from '../../../lib/api/queryKeys';
import { formatTelInputDisplay, type PhoneCountryOption } from '../../../lib/phone';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { toast } from '../../../lib/toast/toast';
import { PatientRecordNav } from './PatientRecordNav';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type ProfileForm = Record<string, string | number | null>;
type NationalityOption = { iso: string; name: string; label: string; flag: string; pinned?: boolean };
type SubjectivePayload = {
  patient_id: string;
  reports_access: { label: string; can_resend: boolean };
  name: string;
  age: string | null;
  gender: string | null;
  nationality: string | null;
  active_cases: number;
  total_cases: number;
  next_appointment: { date: string | null; time: string | null } | null;
  links: { profile: string; appointments: string };
  profileForm: ProfileForm;
  form_blood_type: string;
  editable: string[];
  phone_countries: PhoneCountryOption[];
  nationalities: NationalityOption[];
  saved?: boolean;
  warning?: string | null;
};
type Handoff = { guardian_name: string; relationship: string; patient_name: string };
type Tab = 'overview' | 'clinical';

const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown'];
const EDUCATION = [
  ['', '— Select —'],
  ['Primary', 'Primary'],
  ['Secondary', 'Secondary'],
  ['University', 'University'],
  ['Postgraduate', 'Postgraduate'],
] as const;
const MARITAL = [
  ['', '— Select —'],
  ['single', 'Single'],
  ['married', 'Married'],
  ['divorced', 'Divorced'],
  ['widowed', 'Widowed'],
] as const;

function capitalizeName(value: string): string {
  if (!/[A-Za-z]/.test(value)) return value;
  return value.replace(/(^|[\s-'])([a-z])/g, (_match, boundary: string, letter: string) => boundary + letter.toUpperCase());
}

function todayIso(): string {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function lockedDob(value: string, age: string | null): string {
  if (value === '') return '';
  const [year, month, day] = value.split('-').map(Number);
  if (!year || !month || !day) return value;
  const label = new Date(year, month - 1, day).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  return age ? `${label} · ${age}` : label;
}

export function SubjectiveInfoPage(): ReactNode {
  const [params] = useSearchParams();
  const patientId = params.get('patient_id') ?? '';
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: queryKeys.physio.subjective(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<SubjectivePayload>(`/physio/patients/${encodeURIComponent(patientId)}/subjective`)).data,
  });
  const resendAccess = useMutation({
    mutationFn: async () => api.post(`/physio/patients/${encodeURIComponent(patientId)}/reports-access/resend`),
    onSuccess: async () => {
      toast({ title: t('physio.reports_access.sent'), body: t('physio.reports_access.sent_body'), status: 'success' });
      await queryClient.invalidateQueries({ queryKey: queryKeys.physio.subjective(patientId) });
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });
  const [tab, setTab] = useState<Tab>('overview');
  const [draft, setDraft] = useState<ProfileForm | null>(null);
  const [blood, setBlood] = useState<string | null>(null);
  const [dirty, setDirty] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [handoff, setHandoff] = useState<Handoff | null>(null);

  const data = query.data;
  usePageMeta({
    title: t('physio.patients_subjective_info_page.subjective_info'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_subjective_info_page.patients') },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: data?.name || t('physio.patients_subjective_info_page.patient') },
      { url: null, label: t('physio.patients_subjective_info_page.subjective_info') },
    ],
  });

  const form = draft ?? data?.profileForm ?? {};
  const bloodType = blood ?? data?.form_blood_type ?? '';
  const countries = data?.phone_countries ?? [];
  const nationalities: PhoneCountryOption[] = (data?.nationalities ?? []).map((option) => ({ ...option, dial: '' }));

  const save = useMutation({
    mutationFn: async (confirmHandoff: boolean) => {
      const path = tab === 'clinical' ? 'clinical' : 'overview';
      const response = await api.put<SubjectivePayload & { requires_handoff_confirmation?: boolean; handoff?: Handoff }>(
        `/physio/patients/${encodeURIComponent(patientId)}/subjective/${path}`,
        { profileForm: form, form_blood_type: bloodType, confirm_handoff: confirmHandoff },
      );
      return response.data;
    },
    onSuccess: async (result) => {
      if (result.requires_handoff_confirmation && result.handoff) {
        setHandoff(result.handoff);
        return;
      }
      setHandoff(null);
      setDirty(false);
      setDraft(null);
      setBlood(null);
      setError('');
      setFieldErrors({});
      await queryClient.invalidateQueries({ queryKey: queryKeys.physio.subjective(patientId) });
    },
    onError: (reason: unknown) => {
      const bag = axiosFieldErrors(reason);
      setFieldErrors(bag);
      setError(Object.keys(bag).length > 0 ? '' : (axiosMessage(reason) || 'Could not save.'));
    },
  });

  const change = (key: string, value: string): void => {
    setDraft({ ...form, [key]: value });
    setDirty(true);
    setFieldErrors((current) => {
      if (!current[`profileForm.${key}`]) return current;
      const next = { ...current };
      delete next[`profileForm.${key}`];
      return next;
    });
  };

  const submit = (event: FormEvent): void => {
    event.preventDefault();
    save.mutate(false);
  };

  const discard = (): void => {
    setDraft(null);
    setBlood(null);
    setDirty(false);
    setError('');
    setFieldErrors({});
  };

  if (patientId === '') {
    return (
      <Page>
        <EmptyState title={t('physio.patients_subjective_info_page.choose_a_patient')} description={t('physio.patients_subjective_info_page.open_subjective_info_from_a_patient_profile')} size="compact" icon={FileTextIcon} />
      </Page>
    );
  }

  if (query.isPending) {
    return <Page><Text tone="muted">{t('physio.patients_subjective_info_page.loading_subjective_info')}</Text></Page>;
  }

  const failedStatus = httpStatus(query.error);
  if (!data && query.isError && failedStatus !== 403 && failedStatus !== 404) {
    return <Page><ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} /></Page>;
  }

  if (!data) {
    return (
      <Page>
        <EmptyState title={t('physio.patients_subjective_info_page.no_record')} description={t('physio.patients_subjective_info_page.this_patient_is_not_on_your_list')} size="compact" icon={FileTextIcon} />
      </Page>
    );
  }

  const editable = new Set(data.editable);
  const text = (key: string): string => String(form[key] ?? '');
  const profileUrl = `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;

  return (
    <Page>
      <Stack gap="6">
        <PatientRecordNav patientId={patientId} current="intake" profileUrl={profileUrl} appointmentsUrl={data.links.appointments} />
        <PageHeader
          title={t('physio.patients_subjective_info_page.subjective_info')}
          subtitle={[data.age, data.gender, data.nationality].filter(Boolean).join(' · ') || data.name}
          meta={(
            <Text as="span" tone="muted">
              {data.active_cases}{t('physio.patients_subjective_info_page.active_of')}{data.total_cases}{t('physio.patients_subjective_info_page.cases')}{data.next_appointment?.date ? t('physio.patients_subjective_info_page.next_date_value', { date: data.next_appointment.date, value: data.next_appointment.time ?? '' }) : ''}
            </Text>
          )}
          actions={(
            <Cluster>
              <Badge>{t('physio.reports_access.label', { status: data.reports_access.label })}</Badge>
              {data.reports_access.can_resend ? (
                <Button variant="secondary" size="sm" type="button" disabled={resendAccess.isPending} busy={resendAccess.isPending} onClick={() => resendAccess.mutate()}>{t('physio.reports_access.resend')}</Button>
              ) : null}
            </Cluster>
          )}
        />

        <Tabs
          label={t('physio.patients_subjective_info_page.subjective_info_sections')}
          value={tab}
          onChange={(id) => setTab(id as Tab)}
          tabs={[
            { id: 'overview', label: t('physio.patients_subjective_info_page.overview') },
            { id: 'clinical', label: t('physio.patients_subjective_info_page.demographic') },
          ]}
        >
        <form onSubmit={submit}>
          <Stack gap="4">
            <Fieldset disabled={save.isPending}>
              {tab === 'overview' ? (
                <Stack gap="4">
                  <Card title={t('physio.patients_subjective_info_page.identity_contact')} subtitle={t('physio.patients_subjective_info_page.edit_fields_directly_save_when_something_changes')}>
                    <Grid>
                      <IdentityField id="pi-first-name" label={t('physio.patients_subjective_info_page.first_name')} field="first_name" value={text('first_name')} placeholder={t('physio.patients_subjective_info_page.first_name')} autoComplete="given-name" capitalize editable={editable.has('first_name')} error={fieldErrors['profileForm.first_name']} onChange={change} />
                      <IdentityField id="pi-last-name" label={t('physio.patients_subjective_info_page.last_name')} field="last_name" value={text('last_name')} placeholder={t('physio.patients_subjective_info_page.last_name')} autoComplete="family-name" capitalize editable={editable.has('last_name')} error={fieldErrors['profileForm.last_name']} onChange={change} />
                      <IdentityField id="pi-middle-name" label={t('physio.patients_subjective_info_page.middle_name')} field="middle_name" value={text('middle_name')} placeholder={t('physio.patients_subjective_info_page.middle_name')} autoComplete="additional-name" capitalize editable={editable.has('middle_name')} error={fieldErrors['profileForm.middle_name']} onChange={change} />
                      <Field id="pi-nationality" label={t('physio.patients_subjective_info_page.nationality')} error={fieldErrors['profileForm.nationality']}>
                        {editable.has('nationality') ? (
                          <NationalitySelect id="pi-nationality" options={nationalities} value={text('nationality')} onChange={(value) => change('nationality', value)} />
                        ) : (
                          <LockedValue id="pi-nationality" value={data.nationality ?? text('nationality')} />
                        )}
                      </Field>
                      <Field id="pi-gender" label={t('physio.patients_subjective_info_page.gender')} error={fieldErrors['profileForm.gender']}>
                        {editable.has('gender') ? (
                          <Select id="pi-gender" value={text('gender')} onChange={(event) => change('gender', event.target.value)}>
                            <option value="">{t('physio.patients_subjective_info_page.select')}</option>
                            <option value="male">{t('physio.patients_subjective_info_page.male')}</option>
                            <option value="female">{t('physio.patients_subjective_info_page.female')}</option>
                          </Select>
                        ) : (
                          <LockedValue id="pi-gender" value={data.gender ?? ''} />
                        )}
                      </Field>
                      <Field id="pi-blood-type" label={t('physio.patients_subjective_info_page.blood_type')} error={fieldErrors.form_blood_type}>
                        {editable.has('blood_type') ? (
                          <Select
                            id="pi-blood-type"
                            value={bloodType}
                            onChange={(event) => {
                              setBlood(event.target.value);
                              setDirty(true);
                              setFieldErrors((current) => {
                                const next = { ...current };
                                delete next.form_blood_type;
                                return next;
                              });
                            }}
                          >
                            <option value="">{t('physio.patients_subjective_info_page.select')}</option>
                            {BLOOD_TYPES.map((type) => <option key={type} value={type}>{type}</option>)}
                          </Select>
                        ) : (
                          <LockedValue id="pi-blood-type" value={bloodType} />
                        )}
                      </Field>
                      <Field id="pi-dob" label={t('physio.patients_subjective_info_page.date_of_birth')} error={fieldErrors['profileForm.date_of_birth']}>
                        {editable.has('date_of_birth') ? (
                          <DatePicker id="pi-dob" max={todayIso()} value={text('date_of_birth')} onChange={(value) => change('date_of_birth', value)} />
                        ) : (
                          <LockedValue id="pi-dob" value={lockedDob(text('date_of_birth'), data.age)} />
                        )}
                      </Field>
                      <IdentityField id="pi-email" label={t('physio.patients_subjective_info_page.email')} field="email" type="email" value={text('email')} placeholder={t('physio.patients_subjective_info_page.email_example_com')} autoComplete="email" editable={editable.has('email')} error={fieldErrors['profileForm.email']} onChange={change} />
                      <Field id="pi-phone" label={t('physio.patients_subjective_info_page.tel')} error={fieldErrors['profileForm.phone']}>
                        {editable.has('phone') ? (
                          <PhoneCountryInput id="pi-phone" options={countries} value={text('phone')} errorKey="profileForm.phone" error={fieldErrors['profileForm.phone']} onChange={(value) => change('phone', value)} />
                        ) : (
                          <LockedValue id="pi-phone" value={formatTelInputDisplay(text('phone'))} />
                        )}
                      </Field>
                      <Field id="pi-address" label={t('physio.patients_subjective_info_page.address')} hint={t('physio.patients_subjective_info_page.town_district_caza_street_building_floor')} error={fieldErrors['profileForm.address']} full>
                        {editable.has('address') ? (
                          <Textarea id="pi-address" rows={3} placeholder={t('physio.patients_subjective_info_page.town_district_street_building_floor')} value={text('address')} onChange={(event) => change('address', event.target.value)} />
                        ) : (
                          <LockedValue id="pi-address" value={text('address')} multiline />
                        )}
                      </Field>
                    </Grid>
                  </Card>

                  <Card title={t('physio.patients_subjective_info_page.emergency_contact')} subtitle={t('physio.patients_subjective_info_page.name_relationship_and_family_telephone_for_emergencies')}>
                    <Grid>
                      <PlainField id="pi-emer-name" label={t('physio.patients_subjective_info_page.contact_name')} value={text('emergency_contact_name')} placeholder={t('physio.patients_subjective_info_page.full_name')} autoComplete="name" capitalize error={fieldErrors['profileForm.emergency_contact_name']} onChange={(value) => change('emergency_contact_name', value)} />
                      <PlainField id="pi-emer-relation" label={t('physio.patients_subjective_info_page.relationship')} value={text('emergency_contact_relation')} placeholder={t('physio.patients_subjective_info_page.e_g_father_sibling')} error={fieldErrors['profileForm.emergency_contact_relation']} onChange={(value) => change('emergency_contact_relation', value)} />
                      <Field id="pi-fam-tel" label={t('physio.patients_subjective_info_page.family_tel')} error={fieldErrors['profileForm.family_tel']}>
                        <PhoneCountryInput id="pi-fam-tel" options={countries} value={text('family_tel')} errorKey="profileForm.family_tel" error={fieldErrors['profileForm.family_tel']} onChange={(value) => change('family_tel', value)} />
                      </Field>
                    </Grid>
                  </Card>

                  <Card title={t('physio.patients_subjective_info_page.insurance')} subtitle={t('physio.patients_subjective_info_page.provider_and_policy_details_shared_across_the_patient')}>
                    <Grid>
                      <PlainField id="pi-insurance-provider" label={t('physio.patients_subjective_info_page.insurance_provider')} value={text('insurance_provider')} placeholder={t('physio.patients_subjective_info_page.e_g_nssf_allianz_axa')} error={fieldErrors['profileForm.insurance_provider']} onChange={(value) => change('insurance_provider', value)} />
                      <PlainField id="pi-insurance-holder" label={t('physio.patients_subjective_info_page.holder_name')} value={text('insurance_holder_name')} placeholder={t('physio.patients_subjective_info_page.full_name_on_policy')} capitalize error={fieldErrors['profileForm.insurance_holder_name']} onChange={(value) => change('insurance_holder_name', value)} />
                      <Field id="ins-phone" label={t('physio.patients_subjective_info_page.insurance_tel')} error={fieldErrors['profileForm.insurance_phone']}>
                        <PhoneCountryInput id="ins-phone" options={countries} value={text('insurance_phone')} errorKey="profileForm.insurance_phone" error={fieldErrors['profileForm.insurance_phone']} onChange={(value) => change('insurance_phone', value)} />
                      </Field>
                    </Grid>
                  </Card>
                </Stack>
              ) : (
                <Stack gap="4">
                  <Card title={t('physio.patients_subjective_info_page.social_background')} subtitle={t('physio.patients_subjective_info_page.fill_when_clinically_relevant')}>
                    <Grid>
                      <PlainField id="so-prof" label={t('physio.patients_subjective_info_page.profession')} value={text('profession')} placeholder={t('physio.patients_subjective_info_page.e_g_engineer')} error={fieldErrors['profileForm.profession']} onChange={(value) => change('profession', value)} />
                      <SelectField id="so-edu" label={t('physio.patients_subjective_info_page.education_level')} value={text('educational_level')} options={EDUCATION} error={fieldErrors['profileForm.educational_level']} onChange={(value) => change('educational_level', value)} />
                      <SelectField id="so-marital" label={t('physio.patients_subjective_info_page.social_status')} value={text('marital_status')} options={MARITAL} error={fieldErrors['profileForm.marital_status']} onChange={(value) => change('marital_status', value)} />
                      <PlainField id="so-children" label={t('physio.patients_subjective_info_page.no_of_children')} type="number" value={text('nb_children')} placeholder="0" error={fieldErrors['profileForm.nb_children']} onChange={(value) => change('nb_children', value)} />
                      <PlainField id="so-mother" label={t('physio.patients_subjective_info_page.mother_name')} value={text('mother_name')} placeholder={t('physio.patients_subjective_info_page.mother_s_full_name')} capitalize error={fieldErrors['profileForm.mother_name']} onChange={(value) => change('mother_name', value)} />
                      <PlainField id="so-father" label={t('physio.patients_subjective_info_page.father_name')} value={text('father_name')} placeholder={t('physio.patients_subjective_info_page.father_s_full_name')} capitalize error={fieldErrors['profileForm.father_name']} onChange={(value) => change('father_name', value)} />
                      <Field id="so-first-visit" label={t('physio.patients_subjective_info_page.date_of_1st_visit')} error={fieldErrors['profileForm.first_visit_date']}>
                        <DatePicker id="so-first-visit" max={todayIso()} value={text('first_visit_date')} onChange={(value) => change('first_visit_date', value)} />
                      </Field>
                      <PlainField id="so-workplace" label={t('physio.patients_subjective_info_page.workplace_employer')} value={text('workplace')} placeholder={t('physio.patients_subjective_info_page.company_or_employer_name')} error={fieldErrors['profileForm.workplace']} onChange={(value) => change('workplace', value)} />
                      <Field id="so-work-phone" label={t('physio.patients_subjective_info_page.work_phone')} error={fieldErrors['profileForm.work_phone']}>
                        <PhoneCountryInput id="so-work-phone" options={countries} value={text('work_phone')} errorKey="profileForm.work_phone" error={fieldErrors['profileForm.work_phone']} onChange={(value) => change('work_phone', value)} />
                      </Field>
                    </Grid>
                  </Card>

                  <Card title={t('physio.patients_subjective_info_page.note')}>
                    <Field id="clinical-note" label={t('physio.patients_subjective_info_page.clinical_note')} error={fieldErrors['profileForm.clinical_note']}>
                      <Textarea id="clinical-note" rows={6} placeholder={t('physio.patients_subjective_info_page.general_clinical_observations_reminders_or')} value={text('clinical_note')} onChange={(event) => change('clinical_note', event.target.value)} />
                    </Field>
                  </Card>
                </Stack>
              )}
            </Fieldset>

            {error ? <Alert tone="danger">{error}</Alert> : null}
            {data.warning ? <Alert tone="warning">{data.warning}</Alert> : null}

            <Card>
              <div className="flex flex-wrap items-center justify-between gap-2">
                <Text tone="muted">{dirty ? t('physio.patients_subjective_info_page.unsaved_changes') : t('physio.patients_subjective_info_page.no_unsaved_changes')}</Text>
                <Cluster>
                  {dirty ? <Button variant="secondary" type="button" disabled={save.isPending} onClick={discard}>{t('physio.patients_subjective_info_page.discard')}</Button> : null}
                  <Button variant="primary" type="submit" disabled={!dirty || save.isPending} busy={save.isPending} busyLabel={t('physio.patients_subjective_info_page.saving')}>{t('physio.patients_subjective_info_page.save_changes')}</Button>
                </Cluster>
              </div>
            </Card>
          </Stack>
        </form>
        </Tabs>

        <ConfirmModal
          open={handoff !== null}
          title={t('physio.patients_subjective_info_page.transfer_portal_access_to_patient')}
          onClose={() => setHandoff(null)}
          locked={save.isPending}
          onConfirm={() => save.mutate(true)}
          confirmLabel={t('physio.patients_subjective_info_page.confirm_transfer')}
          busy={save.isPending}
          busyLabel={t('physio.patients_subjective_info_page.saving')}
          confirmDisabled={save.isPending}
        >
          {handoff ? (
            <Stack gap="2">
              <Text>{t('physio.patients_subjective_info_page.guardian')}<strong>{handoff.guardian_name}</strong> ({handoff.relationship}{t('physio.patients_subjective_info_page.will_lose_portal_access_to_this_patient')}</Text>
              <Text><strong>{handoff.patient_name}</strong>{t('physio.patients_subjective_info_page.will_sign_in_with_their_own_phone_number')}</Text>
              <Text tone="muted">{t('physio.patients_subjective_info_page.the_guardian_relationship_stays_on_file_only')}</Text>
            </Stack>
          ) : null}
        </ConfirmModal>
      </Stack>
    </Page>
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
    <Field id={id} label={label} error={error}>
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
        <LockedValue id={id} value={value} />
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
    <Field id={id} label={label} error={error}>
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
    <Field id={id} label={label} error={error}>
      <Select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        {options.map(([optionValue, optionLabel]) => <option key={optionValue || 'empty'} value={optionValue}>{optionLabel}</option>)}
      </Select>
    </Field>
  );
}
