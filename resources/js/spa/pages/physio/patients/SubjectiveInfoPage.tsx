import { useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { DocumentTextIcon, LockClosedIcon } from '@heroicons/react/24/outline';
import { useSearchParams } from 'react-router-dom';
import { PhoneCountryInput } from '../../../components/form/PhoneCountryInput';
import { NationalitySelect } from '../../../components/form/NationalitySelect';
import { BusyButton } from '../../../components/loading/BusyButton';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { Breadcrumb } from '../../../components/ui/Breadcrumb';
import { EmptyState } from '../../../components/ui/EmptyState';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { PanelLink } from '../../../lib/navigation/PanelLink';
import { formatTelInputDisplay, type PhoneCountryOption } from '../../../lib/phone';
import { usePageMeta } from '../../../lib/shell/pageMeta';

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
  if (!/[A-Za-z]/.test(value)) {
    return value;
  }

  return value.replace(/(^|[\s-'])([a-z])/g, (_match, boundary: string, letter: string) => boundary + letter.toUpperCase());
}

function todayIso(): string {
  const now = new Date();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');

  return `${now.getFullYear()}-${month}-${day}`;
}

function lockedDob(value: string, age: string | null): string {
  if (value === '') {
    return '';
  }

  const [year, month, day] = value.split('-').map(Number);
  if (!year || !month || !day) {
    return value;
  }

  const label = new Date(year, month - 1, day).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

  return age ? `${label} · ${age}` : label;
}

function cellClass(editable: boolean, hasValue: boolean, extra = ''): string {
  const base = editable
    ? 'pp-field-cell pp-field-cell--editable'
    : `pp-field-cell pp-field-cell--locked${hasValue ? '' : ' pp-field-cell--empty'}`;

  return extra === '' ? base : `${base} ${extra}`;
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
      if (!current[`profileForm.${key}`]) {
        return current;
      }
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
      <div className="si-page patients-page page-container pp-page">
        <p className="si-title">Subjective Info</p>
        <EmptyState title="Choose a patient" description="Open subjective info from a patient profile." size="compact" icon={DocumentTextIcon} />
      </div>
    );
  }

  if (query.isPending) {
    return (
      <div className="si-page patients-page page-container pp-page">
        <p className="si-title">Subjective Info</p>
      </div>
    );
  }

  if (!data) {
    return (
      <div className="si-page patients-page page-container pp-page">
        <p className="si-title">Subjective Info</p>
        <EmptyState title="No record" description="This patient is not on your list." size="compact" icon={DocumentTextIcon} />
      </div>
    );
  }

  const editable = new Set(data.editable);
  const text = (key: string): string => String(form[key] ?? '');
  const profileUrl = `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;

  return (
    <div className="si-page patients-page page-container pp-page">
      <Breadcrumb truncate items={[{ label: 'Patients', url: '/physio-dashboard/patients' }, { label: data.name || 'Patient', url: profileUrl }, { label: 'Subjective Info', url: null }]} />
      <div className="patient-mobile-context">
        <p className="patient-mobile-context__name">{data.name}</p>
        <nav className="patient-mobile-record-nav" aria-label="Patient record sections">
          <PanelLink to={profileUrl}>Overview</PanelLink>
          <PanelLink to={`/physio-dashboard/patients/medical-history?patient_id=${encodeURIComponent(patientId)}`}>History</PanelLink>
          <PanelLink to={`/physio-dashboard/patients/subjective-info?patient_id=${encodeURIComponent(patientId)}`} aria-current="page">Intake</PanelLink>
          <PanelLink to={data.links.appointments}>Visits</PanelLink>
        </nav>
      </div>
      <p className="si-title">Subjective Info</p>
      <section className="pp-card">
        <p className="pp-section-label">{data.name || 'Patient'}</p>
        <p className="pp-section-sub">
          {[data.age, data.gender, data.nationality].filter(Boolean).join(' · ') || 'No extra details'}
        </p>
        <p className="pp-section-sub">
          {data.active_cases} active of {data.total_cases} cases
          {data.next_appointment?.date ? ` · Next ${data.next_appointment.date} ${data.next_appointment.time ?? ''}` : ''}
        </p>
        <p className="pp-section-sub">
          <PanelLink to={data.links.profile}>Profile</PanelLink>
          {' · '}
          <PanelLink to={data.links.appointments}>Appointments</PanelLink>
        </p>
      </section>
      <nav className="pp-tabs" role="tablist" aria-label="Subjective info sections">
        <button type="button" role="tab" className={tab === 'overview' ? 'pp-tab pp-tab--active' : 'pp-tab'} aria-selected={tab === 'overview'} onClick={() => setTab('overview')}>Overview</button>
        <button type="button" role="tab" className={tab === 'clinical' ? 'pp-tab pp-tab--active' : 'pp-tab'} aria-selected={tab === 'clinical'} onClick={() => setTab('clinical')}>Demographic</button>
      </nav>
      <div className="pp-tab-panel">
          <form className={tab === 'overview' ? 'si-overview-form' : 'si-clinical-form'} onSubmit={submit}>
            <fieldset className="si-overview-form__body" disabled={save.isPending}>
              {tab === 'overview' ? (
                <div className="pp-card si-overview-card" id="section-patient-info">
                  <div className="pp-card-head">
                    <div>
                      <p className="pp-section-label">Identity &amp; Contact</p>
                      <p className="pp-section-sub">Edit fields directly — save when something changes</p>
                    </div>
                  </div>
                  <div id="section-user-identity" className="si-overview-section">
                    <div className="si-overview-grid">
                      <IdentityField id="pi-first-name" label="First name" field="first_name" value={text('first_name')} placeholder="First name" autoComplete="given-name" capitalize editable={editable.has('first_name')} error={fieldErrors['profileForm.first_name']} onChange={change} />
                      <IdentityField id="pi-last-name" label="Last name" field="last_name" value={text('last_name')} placeholder="Last name" autoComplete="family-name" capitalize editable={editable.has('last_name')} error={fieldErrors['profileForm.last_name']} onChange={change} />
                      <IdentityField id="pi-middle-name" label="Middle name" field="middle_name" value={text('middle_name')} placeholder="Middle name" autoComplete="additional-name" capitalize editable={editable.has('middle_name')} error={fieldErrors['profileForm.middle_name']} onChange={change} />
                      <div className={cellClass(editable.has('nationality'), text('nationality') !== '')}>
                        <label className="pp-inp-label" htmlFor="pi-nationality">Nationality</label>
                        {editable.has('nationality') ? (
                          <NationalitySelect id="pi-nationality" options={nationalities} value={text('nationality')} buttonClass="pp-inp" onChange={(value) => change('nationality', value)} />
                        ) : (
                          <LockedValue id="pi-nationality" value={data.nationality ?? text('nationality')} />
                        )}
                        <FieldError message={fieldErrors['profileForm.nationality']} />
                      </div>
                      <div className={cellClass(editable.has('gender'), text('gender') !== '')}>
                        <label className="pp-inp-label" htmlFor="pi-gender">Gender</label>
                        {editable.has('gender') ? (
                          <select id="pi-gender" className="pp-inp" value={text('gender')} onChange={(event) => change('gender', event.target.value)}>
                            <option value="">Select…</option>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                          </select>
                        ) : (
                          <LockedValue id="pi-gender" value={data.gender ?? ''} />
                        )}
                        <FieldError message={fieldErrors['profileForm.gender']} />
                      </div>
                      <div className={cellClass(editable.has('blood_type'), bloodType !== '')}>
                        <label className="pp-inp-label" htmlFor="pi-blood-type">Blood type</label>
                        {editable.has('blood_type') ? (
                          <select id="pi-blood-type" className="pp-inp" value={bloodType} onChange={(event) => { setBlood(event.target.value); setDirty(true); setFieldErrors((current) => { const next = { ...current }; delete next.form_blood_type; return next; }); }}>
                            <option value="">Select…</option>
                            {BLOOD_TYPES.map((type) => <option key={type} value={type}>{type}</option>)}
                          </select>
                        ) : (
                          <LockedValue id="pi-blood-type" value={bloodType} />
                        )}
                        <FieldError message={fieldErrors.form_blood_type} />
                      </div>
                      <div className={cellClass(editable.has('date_of_birth'), text('date_of_birth') !== '')}>
                        <label className="pp-inp-label" htmlFor="pi-dob">Date of birth</label>
                        {editable.has('date_of_birth') ? (
                          <input id="pi-dob" type="date" className="pp-inp" max={todayIso()} value={text('date_of_birth')} onChange={(event) => change('date_of_birth', event.target.value)} />
                        ) : (
                          <LockedValue id="pi-dob" value={lockedDob(text('date_of_birth'), data.age)} />
                        )}
                        <FieldError message={fieldErrors['profileForm.date_of_birth']} />
                      </div>
                      <IdentityField id="pi-email" label="Email" field="email" type="email" value={text('email')} placeholder="email@example.com" autoComplete="email" editable={editable.has('email')} error={fieldErrors['profileForm.email']} onChange={change} />
                      <div className={cellClass(editable.has('phone'), text('phone') !== '')}>
                        <label className="pp-inp-label" htmlFor="pi-phone">Tel.</label>
                        {editable.has('phone') ? (
                          <PhoneCountryInput id="pi-phone" options={countries} value={text('phone')} className="pp-inp" errorKey="profileForm.phone" error={fieldErrors['profileForm.phone']} onChange={(value) => change('phone', value)} />
                        ) : (
                          <LockedValue id="pi-phone" value={formatTelInputDisplay(text('phone'))} />
                        )}
                      </div>
                      <div className={cellClass(editable.has('address'), text('address') !== '', 'si-overview-grid__full')}>
                        <label className="pp-inp-label" htmlFor="pi-address">
                          Address
                          <span className="si-field-hint-inline">(Town · District / Caza · Street · Building · Floor)</span>
                        </label>
                        {editable.has('address') ? (
                          <textarea id="pi-address" className="pp-inp" rows={3} placeholder="Town · District · Street · Building · Floor" value={text('address')} onChange={(event) => change('address', event.target.value)} />
                        ) : (
                          <LockedValue id="pi-address" value={text('address')} multiline />
                        )}
                        <FieldError message={fieldErrors['profileForm.address']} />
                      </div>
                    </div>
                    <div id="section-patient-contact" className="si-overview-emergency">
                      <div className="si-overview-emergency__head">
                        <p className="pp-subsection-title">Emergency contact</p>
                        <p className="pp-subsection-desc">Name, relationship, and family telephone for emergencies</p>
                      </div>
                      <div className="si-overview-grid">
                        <PlainField id="pi-emer-name" label="Contact name" value={text('emergency_contact_name')} placeholder="Full name" autoComplete="name" capitalize error={fieldErrors['profileForm.emergency_contact_name']} onChange={(value) => change('emergency_contact_name', value)} />
                        <PlainField id="pi-emer-relation" label="Relationship" value={text('emergency_contact_relation')} placeholder="e.g. Father, Sibling" error={fieldErrors['profileForm.emergency_contact_relation']} onChange={(value) => change('emergency_contact_relation', value)} />
                        <div>
                          <label className="pp-inp-label" htmlFor="pi-fam-tel">Family tel.</label>
                          <PhoneCountryInput id="pi-fam-tel" options={countries} value={text('family_tel')} className="pp-inp" errorKey="profileForm.family_tel" error={fieldErrors['profileForm.family_tel']} onChange={(value) => change('family_tel', value)} />
                        </div>
                      </div>
                    </div>
                    <div className="si-overview-emergency">
                      <div className="si-overview-emergency__head">
                        <p className="pp-subsection-title">Insurance</p>
                        <p className="pp-subsection-desc">Provider and policy details shared across the patient record</p>
                      </div>
                      <div className="si-overview-grid">
                        <PlainField id="pi-insurance-provider" label="Insurance provider" value={text('insurance_provider')} placeholder="e.g. NSSF, Allianz, AXA" error={fieldErrors['profileForm.insurance_provider']} onChange={(value) => change('insurance_provider', value)} />
                        <PlainField id="pi-insurance-holder" label="Holder name" value={text('insurance_holder_name')} placeholder="Full name on policy" capitalize error={fieldErrors['profileForm.insurance_holder_name']} onChange={(value) => change('insurance_holder_name', value)} />
                        <div>
                          <label className="pp-inp-label" htmlFor="ins-phone">Insurance tel.</label>
                          <PhoneCountryInput id="ins-phone" options={countries} value={text('insurance_phone')} className="pp-inp" errorKey="profileForm.insurance_phone" error={fieldErrors['profileForm.insurance_phone']} onChange={(value) => change('insurance_phone', value)} />
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              ) : (
                <div className="pp-card si-clinical-card" id="section-social">
                  <div className="pp-card-head">
                    <div>
                      <p className="pp-section-label">Demographic</p>
                      <p className="pp-section-sub">Edit fields directly — save when something changes</p>
                    </div>
                  </div>
                  <div className="si-clinical-block" id="section-social-fields">
                    <div className="si-clinical-block__head">
                      <p className="si-clinical-block__title">Social &amp; Background</p>
                      <p className="si-clinical-block__desc">Fill when clinically relevant</p>
                    </div>
                    <div className="si-overview-grid">
                      <PlainField id="so-prof" label="Profession" value={text('profession')} placeholder="e.g. Engineer" error={fieldErrors['profileForm.profession']} onChange={(value) => change('profession', value)} />
                      <SelectField id="so-edu" label="Education level" value={text('educational_level')} options={EDUCATION} error={fieldErrors['profileForm.educational_level']} onChange={(value) => change('educational_level', value)} />
                      <SelectField id="so-marital" label="Social status" value={text('marital_status')} options={MARITAL} error={fieldErrors['profileForm.marital_status']} onChange={(value) => change('marital_status', value)} />
                      <PlainField id="so-children" label="No. of children" type="number" value={text('nb_children')} placeholder="0" error={fieldErrors['profileForm.nb_children']} onChange={(value) => change('nb_children', value)} />
                      <PlainField id="so-mother" label="Mother name" value={text('mother_name')} placeholder="Mother's full name" capitalize error={fieldErrors['profileForm.mother_name']} onChange={(value) => change('mother_name', value)} />
                      <PlainField id="so-father" label="Father name" value={text('father_name')} placeholder="Father's full name" capitalize error={fieldErrors['profileForm.father_name']} onChange={(value) => change('father_name', value)} />
                      <div>
                        <label className="pp-inp-label" htmlFor="so-first-visit">Date of 1st visit</label>
                        <input id="so-first-visit" type="date" className="pp-inp" max={todayIso()} value={text('first_visit_date')} onChange={(event) => change('first_visit_date', event.target.value)} />
                        <FieldError message={fieldErrors['profileForm.first_visit_date']} />
                      </div>
                      <PlainField id="so-workplace" label="Workplace / Employer" value={text('workplace')} placeholder="Company or employer name" error={fieldErrors['profileForm.workplace']} onChange={(value) => change('workplace', value)} />
                      <div>
                        <label className="pp-inp-label" htmlFor="so-work-phone">Work phone</label>
                        <PhoneCountryInput id="so-work-phone" options={countries} value={text('work_phone')} className="pp-inp" errorKey="profileForm.work_phone" error={fieldErrors['profileForm.work_phone']} onChange={(value) => change('work_phone', value)} />
                      </div>
                    </div>
                  </div>
                  <div className="si-clinical-block" id="section-clinical-note">
                    <div className="si-clinical-block__head">
                      <p className="si-clinical-block__title">Note</p>
                    </div>
                    <div className="si-overview-grid">
                      <div className="si-overview-grid__full">
                        <label className="pp-inp-label" htmlFor="clinical-note">Clinical note</label>
                        <textarea id="clinical-note" rows={5} className="pp-inp" placeholder="General clinical observations, reminders, or context for this patient…" value={text('clinical_note')} onChange={(event) => change('clinical_note', event.target.value)} />
                        <FieldError message={fieldErrors['profileForm.clinical_note']} />
                      </div>
                    </div>
                  </div>
                </div>
              )}
            </fieldset>
            {error ? <p className="si-field-error">{error}</p> : null}
            {data.warning ? <p className="si-overview-form__hint">{data.warning}</p> : null}
            <div className={dirty ? 'pp-form-actions si-overview-form__actions is-active' : 'pp-form-actions si-overview-form__actions'}>
              <p className={dirty ? 'si-overview-form__hint si-overview-form__hint--dirty' : 'si-overview-form__hint'}>{dirty ? 'Unsaved changes' : 'No unsaved changes'}</p>
              {dirty ? (
                <button type="button" className="pp-btn-cancel" disabled={save.isPending} onClick={discard}>Discard</button>
              ) : null}
              <button type="submit" className="pp-btn-primary" disabled={!dirty || save.isPending}>
                <BusyButton busy={save.isPending} idleLabel="Save changes" busyLabel="Saving…" />
              </button>
            </div>
          </form>
      </div>
      <ConfirmModal
        open={handoff !== null}
        title="Transfer portal access to patient?"
        onClose={() => setHandoff(null)}
        locked={save.isPending}
        footer={(
          <>
            <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setHandoff(null)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--primary" disabled={save.isPending} onClick={() => save.mutate(true)}>
              <BusyButton busy={save.isPending} idleLabel="Confirm transfer" busyLabel="Saving…" />
            </button>
          </>
        )}
      >
        {handoff ? (
          <>
            <p className="tm-confirm-text">Guardian <strong className="tm-confirm-name">{handoff.guardian_name}</strong> ({handoff.relationship}) will lose portal access to this patient.</p>
            <p className="tm-confirm-text"><strong className="tm-confirm-name">{handoff.patient_name}</strong> will sign in with their own phone number instead.</p>
            <p className="tm-confirm-hint">The guardian relationship stays on file. Only portal login changes until the patient claims their account.</p>
          </>
        ) : null}
      </ConfirmModal>
    </div>
  );
}

function FieldError({ message }: { message?: string }): ReactNode {
  return message ? <p className="si-field-error">{message}</p> : null;
}

function LockedValue({ id, value, multiline = false }: { id: string; value: string; multiline?: boolean }): ReactNode {
  return (
    <div className={multiline ? 'si-locked-input si-locked-input--textarea' : 'si-locked-input'}>
      {multiline ? (
        <textarea id={id} className="pp-inp pp-inp--readonly" rows={3} readOnly tabIndex={-1} aria-readonly="true" placeholder="—" value={value} />
      ) : (
        <input id={id} type="text" className="pp-inp pp-inp--readonly" value={value} placeholder="—" readOnly tabIndex={-1} aria-readonly="true" />
      )}
      <span className="si-locked-input__icon" title="Locked" aria-hidden="true">
        <LockClosedIcon className="pp-icon pp-icon--lock" />
      </span>
    </div>
  );
}

function IdentityField({ id, label, field, value, placeholder, editable, error, onChange, type = 'text', autoComplete, capitalize = false }: {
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
    <div className={cellClass(editable, value !== '')}>
      <label className="pp-inp-label" htmlFor={id}>{label}</label>
      {editable ? (
        <input
          id={id}
          type={type}
          className="pp-inp"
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
      <FieldError message={error} />
    </div>
  );
}

function PlainField({ id, label, value, placeholder, error, onChange, type = 'text', autoComplete, capitalize = false }: {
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
    <div>
      <label className="pp-inp-label" htmlFor={id}>{label}</label>
      <input
        id={id}
        type={type}
        className="pp-inp"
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
      <FieldError message={error} />
    </div>
  );
}

function SelectField({ id, label, value, options, error, onChange }: {
  id: string;
  label: string;
  value: string;
  options: readonly (readonly [string, string])[];
  error?: string;
  onChange: (value: string) => void;
}): ReactNode {
  return (
    <div>
      <label className="pp-inp-label" htmlFor={id}>{label}</label>
      <select id={id} className="pp-inp" value={value} onChange={(event) => onChange(event.target.value)}>
        {options.map(([optionValue, optionLabel]) => <option key={optionValue || 'empty'} value={optionValue}>{optionLabel}</option>)}
      </select>
      <FieldError message={error} />
    </div>
  );
}
