import { useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { BusyButton } from '../../../components/loading/BusyButton';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { physioBundleStyles } from '../../../lib/styles/registry';
import { usePageStyles } from '../../../lib/styles/usePageStyles';

type ProfileForm = Record<string, string | number | null>;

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
  saved?: boolean;
  warning?: string | null;
};

type Handoff = { guardian_name: string; relationship: string; patient_name: string };

const PAGE_CSS = [
  'css/filament/Physio/Patient/patientDetails.css',
  'css/filament/Physio/Pages/patients.css',
  'css/filament/modal-overlay.css',
  'css/filament/Physio/Patient/patientSubjectiveInfo.css',
  'css/filament/Physio/Pages/appointments.css',
  'css/filament/loading.css',
];

export function SubjectiveInfoPage(): ReactNode {
  usePageStyles({ page: PAGE_CSS, bundles: physioBundleStyles('PatientSubjectiveInfo') });
  const [params] = useSearchParams();
  const patientId = params.get('patient_id') ?? '';
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: queryKeys.physio.subjective(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<SubjectivePayload>(`/physio/patients/${encodeURIComponent(patientId)}/subjective`)).data,
  });
  const [tab, setTab] = useState<'overview' | 'clinical'>('overview');
  const [draft, setDraft] = useState<ProfileForm | null>(null);
  const [blood, setBlood] = useState<string | null>(null);
  const [dirty, setDirty] = useState(false);
  const [error, setError] = useState('');
  const [handoff, setHandoff] = useState<Handoff | null>(null);

  const data = query.data;
  const form = draft ?? data?.profileForm ?? {};
  const bloodType = blood ?? data?.form_blood_type ?? '';

  const save = useMutation({
    mutationFn: async (confirmHandoff: boolean) => {
      const path = tab === 'overview' ? 'overview' : 'clinical';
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
      await queryClient.invalidateQueries({ queryKey: queryKeys.physio.subjective(patientId) });
    },
    onError: (reason: unknown) => {
      const body = (reason as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }).response?.data;
      const first = body?.errors ? Object.values(body.errors)[0]?.[0] : undefined;
      setError(first ?? body?.message ?? 'Could not save.');
    },
  });

  const submit = (event: FormEvent): void => {
    event.preventDefault();
    save.mutate(false);
  };

  if (patientId === '') {
    return <p className="si-title">Subjective Info</p>;
  }

  if (query.isPending || !data) {
    return <p className="si-title">Subjective Info</p>;
  }

  const editable = new Set(data.editable);

  return (
    <div className="si-page patients-page page-container pp-page">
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
          <a href={data.links.profile}>Profile</a>
          {' · '}
          <a href={data.links.appointments}>Appointments</a>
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
                <p className="pp-section-label">Identity &amp; Contact</p>
                <div className="si-overview-grid">
                  <Field label="First name" value={String(form.first_name ?? '')} readOnly={!editable.has('first_name')} onChange={(value) => setField(setDraft, setDirty, form, 'first_name', value)} />
                  <Field label="Middle name" value={String(form.middle_name ?? '')} readOnly={!editable.has('middle_name')} onChange={(value) => setField(setDraft, setDirty, form, 'middle_name', value)} />
                  <Field label="Last name" value={String(form.last_name ?? '')} readOnly={!editable.has('last_name')} onChange={(value) => setField(setDraft, setDirty, form, 'last_name', value)} />
                  <Field label="Date of birth" type="date" value={String(form.date_of_birth ?? '')} readOnly={!editable.has('date_of_birth')} onChange={(value) => setField(setDraft, setDirty, form, 'date_of_birth', value)} />
                  <Field label="Phone" value={String(form.phone ?? '')} readOnly={!editable.has('phone')} onChange={(value) => setField(setDraft, setDirty, form, 'phone', value)} />
                  <Field label="Email" value={String(form.email ?? '')} readOnly={!editable.has('email')} onChange={(value) => setField(setDraft, setDirty, form, 'email', value)} />
                  <Field label="Nationality" value={String(form.nationality ?? '')} readOnly={!editable.has('nationality')} onChange={(value) => setField(setDraft, setDirty, form, 'nationality', value)} />
                  <Field label="Address" value={String(form.address ?? '')} readOnly={!editable.has('address')} onChange={(value) => setField(setDraft, setDirty, form, 'address', value)} />
                  <Field label="Blood type" value={bloodType} readOnly={!editable.has('blood_type')} onChange={(value) => { setBlood(value); setDirty(true); }} />
                  <Field label="Emergency contact" value={String(form.emergency_contact_name ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'emergency_contact_name', value)} />
                  <Field label="Relation" value={String(form.emergency_contact_relation ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'emergency_contact_relation', value)} />
                  <Field label="Family phone" value={String(form.family_tel ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'family_tel', value)} />
                  <Field label="Insurance provider" value={String(form.insurance_provider ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'insurance_provider', value)} />
                  <Field label="Insurance holder" value={String(form.insurance_holder_name ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'insurance_holder_name', value)} />
                  <Field label="Insurance phone" value={String(form.insurance_phone ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'insurance_phone', value)} />
                </div>
              </div>
            ) : (
              <div className="pp-card si-clinical-card" id="section-social">
                <p className="pp-section-label">Demographic</p>
                <div className="si-clinical-block" id="section-social-fields">
                  <p className="si-clinical-block__title">Social &amp; Background</p>
                  <div className="si-overview-grid">
                    <Field label="Profession" value={String(form.profession ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'profession', value)} />
                    <Field label="Education" value={String(form.educational_level ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'educational_level', value)} />
                    <Field label="Marital status" value={String(form.marital_status ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'marital_status', value)} />
                    <Field label="Children" value={String(form.nb_children ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'nb_children', value)} />
                    <Field label="Mother" value={String(form.mother_name ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'mother_name', value)} />
                    <Field label="Father" value={String(form.father_name ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'father_name', value)} />
                    <Field label="First visit" type="date" value={String(form.first_visit_date ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'first_visit_date', value)} />
                    <Field label="Workplace" value={String(form.workplace ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'workplace', value)} />
                    <Field label="Work phone" value={String(form.work_phone ?? '')} onChange={(value) => setField(setDraft, setDirty, form, 'work_phone', value)} />
                  </div>
                </div>
                <div className="si-clinical-block" id="section-clinical-note">
                  <p className="si-clinical-block__title">Note</p>
                  <label className="si-overview-grid__full">
                    Clinical note
                    <textarea value={String(form.clinical_note ?? '')} onChange={(event) => setField(setDraft, setDirty, form, 'clinical_note', event.target.value)} />
                  </label>
                </div>
              </div>
            )}
          </fieldset>
          {error ? <p className="si-field-error">{error}</p> : null}
          {data.warning ? <p className="si-overview-form__hint">{data.warning}</p> : null}
          <div className={dirty ? 'pp-form-actions si-overview-form__actions is-active' : 'pp-form-actions si-overview-form__actions'}>
            <p className="si-overview-form__hint">{dirty ? 'Unsaved changes' : 'No unsaved changes'}</p>
            {dirty ? (
              <button type="button" className="pp-btn-cancel" disabled={save.isPending} onClick={() => { setDraft(null); setBlood(null); setDirty(false); setError(''); }}>
                Discard
              </button>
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

function setField(
  setDraft: (value: ProfileForm) => void,
  setDirty: (value: boolean) => void,
  form: ProfileForm,
  key: string,
  value: string,
): void {
  setDraft({ ...form, [key]: value });
  setDirty(true);
}

function Field({ label, value, onChange, readOnly = false, type = 'text' }: { label: string; value: string; onChange: (value: string) => void; readOnly?: boolean; type?: string }): ReactNode {
  return (
    <label>
      {label}
      <input type={type} value={value} readOnly={readOnly} onChange={(event) => onChange(event.target.value)} />
    </label>
  );
}
