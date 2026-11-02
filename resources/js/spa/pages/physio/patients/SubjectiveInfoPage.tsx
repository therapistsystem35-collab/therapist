import { Textarea } from '../../../components/form/Textarea';
import { Select } from '../../../components/form/Select';
import { Input } from '../../../components/form/Input';
import { Field } from '../../../components/form/Field';
import { Button } from '../../../components/ui/Button';
import { useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { DocumentTextIcon, LockClosedIcon } from '@heroicons/react/24/outline';
import { useSearchParams } from 'react-router-dom';
import { PhoneCountryInput } from '../../../components/form/PhoneCountryInput';
import { NationalitySelect } from '../../../components/form/NationalitySelect';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { Alert } from '../../../components/ui/Alert';
import { Card } from '../../../components/ui/Card';
import { EmptyState } from '../../../components/ui/EmptyState';
import { Cluster, Grid, Stack } from '../../../components/ui/layout';
import { Page } from '../../../components/ui/Page';
import { PageHeader } from '../../../components/ui/PageHeader';
import { Tabs } from '../../../components/ui/Tabs';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { formatTelInputDisplay, type PhoneCountryOption } from '../../../lib/phone';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { PatientRecordNav } from './PatientRecordNav';

type ProfileForm = Record<string, string | number | null>;
type NationalityOption = { iso: string; name: string; label: string; flag: string; pinned?: boolean };
type SubjectivePayload = {
  patient_id: string;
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
  const [tab, setTab] = useState<Tab>('overview');
  const [draft, setDraft] = useState<ProfileForm | null>(null);
  const [blood, setBlood] = useState<string | null>(null);
  const [dirty, setDirty] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [handoff, setHandoff] = useState<Handoff | null>(null);

  const data = query.data;
  usePageMeta({
    title: 'Subjective Info',
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: 'Patients' },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: data?.name || 'Patient' },
      { url: null, label: 'Subjective Info' },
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
        <EmptyState title="Choose a patient" description="Open subjective info from a patient profile." size="compact" icon={DocumentTextIcon} />
      </Page>
    );
  }

  if (query.isPending) {
    return <Page><p className="text-control text-muted">Loading subjective info…</p></Page>;
  }

  if (!data) {
    return (
      <Page>
        <EmptyState title="No record" description="This patient is not on your list." size="compact" icon={DocumentTextIcon} />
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
          title="Subjective Info"
          subtitle={[data.age, data.gender, data.nationality].filter(Boolean).join(' · ') || data.name}
          meta={(
            <span className="text-control text-muted">
              {data.active_cases} active of {data.total_cases} cases
              {data.next_appointment?.date ? ` · Next ${data.next_appointment.date} ${data.next_appointment.time ?? ''}` : ''}
            </span>
          )}
        />

        <Tabs
          label="Subjective info sections"
          value={tab}
          onChange={(id) => setTab(id as Tab)}
          tabs={[
            { id: 'overview', label: 'Overview' },
            { id: 'clinical', label: 'Demographic' },
          ]}
        />

        <form onSubmit={submit}>
          <Stack gap="4">
            <fieldset disabled={save.isPending} className="contents">
              {tab === 'overview' ? (
                <Stack gap="4">
                  <Card title="Identity & contact" subtitle="Edit fields directly — save when something changes">
                    <Grid>
                      <IdentityField id="pi-first-name" label="First name" field="first_name" value={text('first_name')} placeholder="First name" autoComplete="given-name" capitalize editable={editable.has('first_name')} error={fieldErrors['profileForm.first_name']} onChange={change} />
                      <IdentityField id="pi-last-name" label="Last name" field="last_name" value={text('last_name')} placeholder="Last name" autoComplete="family-name" capitalize editable={editable.has('last_name')} error={fieldErrors['profileForm.last_name']} onChange={change} />
                      <IdentityField id="pi-middle-name" label="Middle name" field="middle_name" value={text('middle_name')} placeholder="Middle name" autoComplete="additional-name" capitalize editable={editable.has('middle_name')} error={fieldErrors['profileForm.middle_name']} onChange={change} />
                      <Field id="pi-nationality" label="Nationality" error={fieldErrors['profileForm.nationality']}>
                        {editable.has('nationality') ? (
                          <NationalitySelect id="pi-nationality" options={nationalities} value={text('nationality')} onChange={(value) => change('nationality', value)} />
                        ) : (
                          <LockedValue id="pi-nationality" value={data.nationality ?? text('nationality')} />
                        )}
                      </Field>
                      <Field id="pi-gender" label="Gender" error={fieldErrors['profileForm.gender']}>
                        {editable.has('gender') ? (
                          <Select id="pi-gender" value={text('gender')} onChange={(event) => change('gender', event.target.value)}>
                            <option value="">Select…</option>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                          </Select>
                        ) : (
                          <LockedValue id="pi-gender" value={data.gender ?? ''} />
                        )}
                      </Field>
                      <Field id="pi-blood-type" label="Blood type" error={fieldErrors.form_blood_type}>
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
                            <option value="">Select…</option>
                            {BLOOD_TYPES.map((type) => <option key={type} value={type}>{type}</option>)}
                          </Select>
                        ) : (
                          <LockedValue id="pi-blood-type" value={bloodType} />
                        )}
                      </Field>
                      <Field id="pi-dob" label="Date of birth" error={fieldErrors['profileForm.date_of_birth']}>
                        {editable.has('date_of_birth') ? (
                          <Input id="pi-dob" type="date" max={todayIso()} value={text('date_of_birth')} onChange={(event) => change('date_of_birth', event.target.value)} />
                        ) : (
                          <LockedValue id="pi-dob" value={lockedDob(text('date_of_birth'), data.age)} />
                        )}
                      </Field>
                      <IdentityField id="pi-email" label="Email" field="email" type="email" value={text('email')} placeholder="email@example.com" autoComplete="email" editable={editable.has('email')} error={fieldErrors['profileForm.email']} onChange={change} />
                      <Field id="pi-phone" label="Tel." error={fieldErrors['profileForm.phone']}>
                        {editable.has('phone') ? (
                          <PhoneCountryInput id="pi-phone" options={countries} value={text('phone')} errorKey="profileForm.phone" error={fieldErrors['profileForm.phone']} onChange={(value) => change('phone', value)} />
                        ) : (
                          <LockedValue id="pi-phone" value={formatTelInputDisplay(text('phone'))} />
                        )}
                      </Field>
                      <Field id="pi-address" label="Address" hint="Town · District / Caza · Street · Building · Floor" error={fieldErrors['profileForm.address']} full>
                        {editable.has('address') ? (
                          <Textarea id="pi-address" rows={3} placeholder="Town · District · Street · Building · Floor" value={text('address')} onChange={(event) => change('address', event.target.value)} />
                        ) : (
                          <LockedValue id="pi-address" value={text('address')} multiline />
                        )}
                      </Field>
                    </Grid>
                  </Card>

                  <Card title="Emergency contact" subtitle="Name, relationship, and family telephone for emergencies">
                    <Grid>
                      <PlainField id="pi-emer-name" label="Contact name" value={text('emergency_contact_name')} placeholder="Full name" autoComplete="name" capitalize error={fieldErrors['profileForm.emergency_contact_name']} onChange={(value) => change('emergency_contact_name', value)} />
                      <PlainField id="pi-emer-relation" label="Relationship" value={text('emergency_contact_relation')} placeholder="e.g. Father, Sibling" error={fieldErrors['profileForm.emergency_contact_relation']} onChange={(value) => change('emergency_contact_relation', value)} />
                      <Field id="pi-fam-tel" label="Family tel." error={fieldErrors['profileForm.family_tel']}>
                        <PhoneCountryInput id="pi-fam-tel" options={countries} value={text('family_tel')} errorKey="profileForm.family_tel" error={fieldErrors['profileForm.family_tel']} onChange={(value) => change('family_tel', value)} />
                      </Field>
                    </Grid>
                  </Card>

                  <Card title="Insurance" subtitle="Provider and policy details shared across the patient record">
                    <Grid>
                      <PlainField id="pi-insurance-provider" label="Insurance provider" value={text('insurance_provider')} placeholder="e.g. NSSF, Allianz, AXA" error={fieldErrors['profileForm.insurance_provider']} onChange={(value) => change('insurance_provider', value)} />
                      <PlainField id="pi-insurance-holder" label="Holder name" value={text('insurance_holder_name')} placeholder="Full name on policy" capitalize error={fieldErrors['profileForm.insurance_holder_name']} onChange={(value) => change('insurance_holder_name', value)} />
                      <Field id="ins-phone" label="Insurance tel." error={fieldErrors['profileForm.insurance_phone']}>
                        <PhoneCountryInput id="ins-phone" options={countries} value={text('insurance_phone')} errorKey="profileForm.insurance_phone" error={fieldErrors['profileForm.insurance_phone']} onChange={(value) => change('insurance_phone', value)} />
                      </Field>
                    </Grid>
                  </Card>
                </Stack>
              ) : (
                <Stack gap="4">
                  <Card title="Social & background" subtitle="Fill when clinically relevant">
                    <Grid>
                      <PlainField id="so-prof" label="Profession" value={text('profession')} placeholder="e.g. Engineer" error={fieldErrors['profileForm.profession']} onChange={(value) => change('profession', value)} />
                      <SelectField id="so-edu" label="Education level" value={text('educational_level')} options={EDUCATION} error={fieldErrors['profileForm.educational_level']} onChange={(value) => change('educational_level', value)} />
                      <SelectField id="so-marital" label="Social status" value={text('marital_status')} options={MARITAL} error={fieldErrors['profileForm.marital_status']} onChange={(value) => change('marital_status', value)} />
                      <PlainField id="so-children" label="No. of children" type="number" value={text('nb_children')} placeholder="0" error={fieldErrors['profileForm.nb_children']} onChange={(value) => change('nb_children', value)} />
                      <PlainField id="so-mother" label="Mother name" value={text('mother_name')} placeholder="Mother's full name" capitalize error={fieldErrors['profileForm.mother_name']} onChange={(value) => change('mother_name', value)} />
                      <PlainField id="so-father" label="Father name" value={text('father_name')} placeholder="Father's full name" capitalize error={fieldErrors['profileForm.father_name']} onChange={(value) => change('father_name', value)} />
                      <Field id="so-first-visit" label="Date of 1st visit" error={fieldErrors['profileForm.first_visit_date']}>
                        <Input id="so-first-visit" type="date" max={todayIso()} value={text('first_visit_date')} onChange={(event) => change('first_visit_date', event.target.value)} />
                      </Field>
                      <PlainField id="so-workplace" label="Workplace / Employer" value={text('workplace')} placeholder="Company or employer name" error={fieldErrors['profileForm.workplace']} onChange={(value) => change('workplace', value)} />
                      <Field id="so-work-phone" label="Work phone" error={fieldErrors['profileForm.work_phone']}>
                        <PhoneCountryInput id="so-work-phone" options={countries} value={text('work_phone')} errorKey="profileForm.work_phone" error={fieldErrors['profileForm.work_phone']} onChange={(value) => change('work_phone', value)} />
                      </Field>
                    </Grid>
                  </Card>

                  <Card title="Note">
                    <Field id="clinical-note" label="Clinical note" error={fieldErrors['profileForm.clinical_note']}>
                      <Textarea id="clinical-note" rows={6} placeholder="General clinical observations, reminders, or context for this patient…" value={text('clinical_note')} onChange={(event) => change('clinical_note', event.target.value)} />
                    </Field>
                  </Card>
                </Stack>
              )}
            </fieldset>

            {error ? <Alert tone="danger">{error}</Alert> : null}
            {data.warning ? <Alert tone="warning">{data.warning}</Alert> : null}

            <Card>
              <Cluster>
                <p className="me-auto text-control text-muted">{dirty ? 'Unsaved changes' : 'No unsaved changes'}</p>
                {dirty ? <Button variant="secondary" type="button" disabled={save.isPending} onClick={discard}>Discard</Button> : null}
                <Button variant="primary" type="submit" disabled={!dirty || save.isPending} busy={save.isPending} busyLabel="Saving…">Save changes</Button>
              </Cluster>
            </Card>
          </Stack>
        </form>

        <ConfirmModal
          open={handoff !== null}
          title="Transfer portal access to patient?"
          onClose={() => setHandoff(null)}
          locked={save.isPending}
          onConfirm={() => save.mutate(true)}
          confirmLabel="Confirm transfer"
          busy={save.isPending}
          busyLabel="Saving…"
          confirmDisabled={save.isPending}
        >
          {handoff ? (
            <Stack gap="2">
              <p className="text-control text-foreground">Guardian <strong>{handoff.guardian_name}</strong> ({handoff.relationship}) will lose portal access to this patient.</p>
              <p className="text-control text-foreground"><strong>{handoff.patient_name}</strong> will sign in with their own phone number instead.</p>
              <p className="text-control text-muted">The guardian relationship stays on file. Only portal login changes until the patient claims their account.</p>
            </Stack>
          ) : null}
        </ConfirmModal>
      </Stack>
    </Page>
  );
}

function LockedValue({ id, value, multiline = false }: { id: string; value: string; multiline?: boolean }): ReactNode {
  return (
    <div className="relative">
      {multiline ? (
        <Textarea id={id} rows={3} readOnly tabIndex={-1} aria-readonly="true" placeholder="—" value={value} />
      ) : (
        <Input id={id} type="text" value={value} placeholder="—" readOnly tabIndex={-1} aria-readonly="true" />
      )}
      <span className="pointer-events-none absolute end-3 top-2.5 text-muted" title="Locked" aria-hidden="true">
        <LockClosedIcon className="size-4" />
      </span>
    </div>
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
