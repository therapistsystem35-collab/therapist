import { useEffect, useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Guardian = { id: string; name: string; phone_display: string; relationship: string; edit: { first_name: string; last_name: string; phone: string; relationship: string } };
type Detail = {
  id: string;
  name: string;
  initials: string;
  file_no: string;
  is_active: boolean;
  date_of_birth: string | null;
  age: number | null;
  gender: string;
  phone_display: string;
  email: string | null;
  nationality: string;
  blood_type: string;
  address: string;
  created_on: string | null;
  last_login_at: string;
  discipline: string | null;
  therapist: { id: string | null; name: string } | null;
  portal: { badge: string; can_send: boolean; phone: string };
  edit: { first_name: string; last_name: string; middle_name: string; date_of_birth: string; gender: string; email: string; phone: string; nationality: string; blood_type: string; address: string };
  guardians: Guardian[];
  phone_countries: PhoneCountryOption[];
  blood_types: string[];
};

export function PatientDetailPage() {
  const [params] = useSearchParams();
  const id = params.get('patient') ?? '';
  const startEditing = params.get('edit') === 'identity';
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState(startEditing);
  const [guardian, setGuardian] = useState<Guardian | null>(null);
  const [removeId, setRemoveId] = useState<string | null>(null);

  usePageStyles({ page: ['css/filament/Admin/Pages/patient-detail.css'], bundles: adminBundleStyles('PatientDetail') });

  const detail = useQuery({
    queryKey: queryKeys.admin.patient(id),
    enabled: id !== '',
    queryFn: async () => (await api.get<{ data: Detail }>(`/admin/patients/${encodeURIComponent(id)}`)).data.data,
  });
  const row = detail.data;
  usePageMeta({
    title: row?.name || 'Patient details',
    breadcrumbs: [{ url: '/admin-dashboard/patients', label: 'Patients' }, { url: null, label: row?.name || 'Patient' }],
  });

  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.admin.patient(id) });
  const toggle = useMutation({
    mutationFn: async (next: boolean) => api.patch(`/admin/patients/${encodeURIComponent(id)}/active`, { is_active: next }),
    onSuccess: (_data, next) => { toast({ title: next ? 'Patient account enabled' : 'Patient account disabled', status: next ? 'success' : 'warning' }); refresh(); },
    onError: (error) => toast({ title: 'Could not update the account', body: messageOf(error), status: 'danger' }),
  });
  const send = useMutation({
    mutationFn: async () => api.post(`/admin/patients/${encodeURIComponent(id)}/activation`, { phone: row?.portal.phone ?? '' }),
    onSuccess: () => { toast({ title: 'Activation link sent', body: 'The patient will receive a WhatsApp message with a link to set their password.', status: 'success' }); refresh(); },
    onError: (error) => toast({ title: 'Could not send the activation link', body: messageOf(error), status: 'danger' }),
  });
  const remove = useMutation({
    mutationFn: async (guardianId: string) => api.delete(`/admin/patients/${encodeURIComponent(id)}/guardians/${encodeURIComponent(guardianId)}`),
    onSuccess: () => { toast({ title: 'Guardian relationship removed', status: 'success' }); setRemoveId(null); refresh(); },
    onError: (error) => toast({ title: 'Could not remove the guardian', body: messageOf(error), status: 'danger' }),
  });

  if (id === '') return <PageFrame><p>Patient not found.</p></PageFrame>;

  return (
    <PageFrame>
      <div className="patient-detail">
        <AdminPageHeader
          title={row ? `${row.name} - react` : 'Patient - react'}
          subtitle={row?.file_no ?? ''}
          leading={<span className="patient-detail__avatar" aria-hidden="true">{row?.initials}</span>}
          meta={row && <span className={`admin-dashboard__badge admin-dashboard__badge--${row.is_active ? 'success' : 'neutral'}`}>{row.is_active ? 'Active' : 'Disabled'}</span>}
          actions={row && (
            <div className="patient-detail__header-actions">
              <div className="patient-detail__account-toggle">
                <span className="patient-detail__account-toggle-label">Account active</span>
                <button type="button" role="switch" className={`therapists-page__toggle${row.is_active ? ' is-on' : ''}`} aria-checked={row.is_active} disabled={toggle.isPending} onClick={() => toggle.mutate(!row.is_active)}>
                  <span className="therapists-page__toggle-track-wrap"><span className="therapists-page__toggle-track" aria-hidden="true"><span className="therapists-page__toggle-thumb" /></span></span>
                  <span className="therapists-page__toggle-label">{row.is_active ? 'On' : 'Off'}</span>
                </button>
              </div>
              {row.portal.can_send && (
                <button type="button" className="pcd-btn pcd-btn--secondary" disabled={send.isPending} onClick={() => send.mutate()}>
                  <BusyButton busy={send.isPending} idleLabel="Send activation link" busyLabel="Sending…" />
                </button>
              )}
            </div>
          )}
        />

        {row && (
          <div className="patient-detail__layout detail-layout">
            <article className="patient-detail__card">
              <header className="patient-detail__card-head patient-detail__card-head--split">
                <div>
                  <h2 className="patient-detail__card-title">Identity & contact</h2>
                  <p className="patient-detail__card-hint">Admins can update all portal identity fields. Clinical data belongs to the therapist record.</p>
                </div>
                {!editing && <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => setEditing(true)}><span className="pcd-btn__label">Edit</span></button>}
              </header>
              {editing ? <IdentityForm row={row} onDone={() => { setEditing(false); refresh(); }} onCancel={() => setEditing(false)} /> : (
                <dl className="patient-detail__kv-grid">
                  <Item label="Full name" value={row.name} />
                  <Item label="Middle name" value={row.edit.middle_name || '—'} />
                  <Item label="Date of birth" value={row.date_of_birth ?? '—'} />
                  <Item label="Age" value={row.age != null ? String(row.age) : '—'} />
                  <Item label="Gender" value={row.gender} />
                  <Item label="Phone" value={row.phone_display} />
                  <Item label="Email" value={row.email ?? '—'} />
                  <Item label="Nationality" value={row.nationality} />
                  <Item label="Blood type" value={row.blood_type} />
                  <Item label="Address" value={row.address} />
                  <Item label="Last login" value={row.last_login_at} />
                </dl>
              )}
            </article>

            <article className="patient-detail__card" id="assigned-therapists">
              <h2 className="patient-detail__card-title">Assigned therapist</h2>
              {row.therapist ? (
                row.therapist.id ? <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist.id)}`} className="patients-page__link">{row.therapist.name}</PanelLink> : <p>{row.therapist.name}</p>
              ) : <p>—</p>}
              {row.discipline && <p className="patients-page__sub">{row.discipline}</p>}
              <p className="patient-detail__kv-sub">Created {row.created_on ?? '—'}</p>
            </article>

            <article className="patient-detail__card">
              <h2 className="patient-detail__card-title">Guardians</h2>
              {row.guardians.length === 0 && <p>—</p>}
              {row.guardians.map((link) => (
                <div key={link.id} className="patient-detail__kv">
                  <p className="patient-detail__kv-value">{link.name} · {link.relationship}</p>
                  <p className="patient-detail__kv-sub">{link.phone_display}</p>
                  <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setGuardian(link)}>Edit</button>
                  <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setRemoveId(link.id)}>Remove</button>
                </div>
              ))}
            </article>
          </div>
        )}

        {row && guardian && <GuardianModal patientId={id} guardian={guardian} countries={row.phone_countries} onClose={() => setGuardian(null)} onDone={refresh} />}
        <ConfirmModal title="Remove guardian?" dialogId="remove-guardian" open={removeId !== null} locked={remove.isPending} onClose={() => setRemoveId(null)} footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setRemoveId(null)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => removeId && remove.mutate(removeId)}><BusyButton busy={remove.isPending} idleLabel="Remove" busyLabel="Removing…" /></button>
          </>
        }>
          <p className="tm-confirm-text">Remove this guardian relationship?</p>
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}

function IdentityForm({ row, onDone, onCancel }: { row: Detail; onDone: () => void; onCancel: () => void }) {
  const [fields, setFields] = useState({ ...row.edit, password: '', password_confirmation: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => { setFields({ ...row.edit, password: '', password_confirmation: '' }); }, [row]);
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/patients/${encodeURIComponent(row.id)}`, fields),
    onSuccess: (response) => {
      const reset = (response.data as { data?: { password_reset?: boolean } }).data?.password_reset;
      toast({ title: reset ? 'Patient updated. Share the new password with the user directly.' : 'Patient identity updated', status: 'success' });
      onDone();
    },
    onError: (error) => setErrors(fieldErrors(error)),
  });
  const set = (key: string, value: string) => setFields((current) => ({ ...current, [key]: value }));

  return (
    <form className="patient-detail__edit-grid" onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
      <Field label="First name" id="edit-first-name" error={errors.first_name}><input id="edit-first-name" className="patient-detail__input" value={fields.first_name} onChange={(event) => set('first_name', event.target.value)} /></Field>
      <Field label="Last name" id="edit-last-name" error={errors.last_name}><input id="edit-last-name" className="patient-detail__input" value={fields.last_name} onChange={(event) => set('last_name', event.target.value)} /></Field>
      <Field label="Middle name" id="edit-middle-name" error={errors.middle_name}><input id="edit-middle-name" className="patient-detail__input" value={fields.middle_name} onChange={(event) => set('middle_name', event.target.value)} /></Field>
      <Field label="Date of birth" id="edit-dob" error={errors.date_of_birth}><input id="edit-dob" type="date" className="patient-detail__input" value={fields.date_of_birth} onChange={(event) => set('date_of_birth', event.target.value)} /></Field>
      <Field label="Gender" id="edit-gender" error={errors.gender}>
        <select id="edit-gender" className="patient-detail__input" value={fields.gender} onChange={(event) => set('gender', event.target.value)}><option value="">—</option><option value="male">Male</option><option value="female">Female</option></select>
      </Field>
      <Field label="Email" id="edit-email" error={errors.email}><input id="edit-email" type="email" className="patient-detail__input" value={fields.email} onChange={(event) => set('email', event.target.value)} /></Field>
      <Field label="Phone" id="edit-phone" error={errors.phone}><PhoneCountryInput id="edit-phone" options={row.phone_countries} value={fields.phone} onChange={(phone) => set('phone', phone)} className="patient-detail__input" error={errors.phone} /></Field>
      <Field label="Nationality" id="edit-nationality" error={errors.nationality}><input id="edit-nationality" className="patient-detail__input" value={fields.nationality} onChange={(event) => set('nationality', event.target.value)} /></Field>
      <Field label="Blood type" id="edit-blood-type" error={errors.blood_type}>
        <select id="edit-blood-type" className="patient-detail__input" value={fields.blood_type} onChange={(event) => set('blood_type', event.target.value)}>
          <option value="">—</option>
          {row.blood_types.map((type) => <option key={type} value={type}>{type}</option>)}
        </select>
      </Field>
      <Field label="Address" id="edit-address" error={errors.address}><input id="edit-address" className="patient-detail__input" value={fields.address} onChange={(event) => set('address', event.target.value)} /></Field>
      <Field label="New password" id="edit-password" error={errors.password}><input id="edit-password" type="password" className="patient-detail__input" value={fields.password} onChange={(event) => set('password', event.target.value)} /></Field>
      <Field label="Confirm password" id="edit-password-confirmation" error={errors.password_confirmation}><input id="edit-password-confirmation" type="password" className="patient-detail__input" value={fields.password_confirmation} onChange={(event) => set('password_confirmation', event.target.value)} /></Field>
      <div className="patient-detail__edit-actions">
        <button type="button" className="tm-btn tm-btn--cancel" onClick={onCancel}>Cancel</button>
        <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}>{save.isPending ? 'Saving…' : 'Save changes'}</button>
      </div>
    </form>
  );
}

function GuardianModal({ patientId, guardian, countries, onClose, onDone }: { patientId: string; guardian: Guardian; countries: PhoneCountryOption[]; onClose: () => void; onDone: () => void }) {
  const [fields, setFields] = useState(guardian.edit);
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/patients/${encodeURIComponent(patientId)}/guardians/${encodeURIComponent(guardian.id)}`, fields),
    onSuccess: () => { toast({ title: 'Guardian contact updated', status: 'success' }); onClose(); onDone(); },
    onError: (error) => toast({ title: 'Could not update the guardian', body: messageOf(error), status: 'danger' }),
  });
  return (
    <FormModal title="Edit guardian" dialogId="edit-guardian" open locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <label className="tm-label" htmlFor="g-first">First name</label>
        <input id="g-first" className="tm-input" value={fields.first_name} onChange={(event) => setFields({ ...fields, first_name: event.target.value })} />
        <label className="tm-label" htmlFor="g-last">Last name</label>
        <input id="g-last" className="tm-input" value={fields.last_name} onChange={(event) => setFields({ ...fields, last_name: event.target.value })} />
        <label className="tm-label" htmlFor="g-phone">Phone</label>
        <PhoneCountryInput id="g-phone" options={countries} value={fields.phone} onChange={(phone) => setFields({ ...fields, phone })} className="tm-input" />
        <label className="tm-label" htmlFor="g-rel">Relationship</label>
        <input id="g-rel" className="tm-input" value={fields.relationship} onChange={(event) => setFields({ ...fields, relationship: event.target.value })} />
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}>Save changes</button>
        </div>
      </form>
    </FormModal>
  );
}

function Item({ label, value }: { label: string; value: string }) {
  return <div className="patient-detail__kv"><dt className="patient-detail__kv-label">{label}</dt><dd className="patient-detail__kv-value">{value}</dd></div>;
}

function Field({ label, id, error, children }: { label: string; id: string; error?: string; children: ReactNode }) {
  return <div className="patient-detail__edit-field"><label className="patient-detail__kv-label" htmlFor={id}>{label}</label>{children}{error && <span className="patient-detail__field-error">{error}</span>}</div>;
}

function messageOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? '');
}

function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) return {};
  const bag = error.response.data?.errors;
  if (!bag || typeof bag !== 'object') return {};
  const out: Record<string, string> = {};
  for (const [key, messages] of Object.entries(bag as Record<string, string[]>)) {
    if (typeof messages[0] === 'string') out[key] = messages[0];
  }
  return out;
}
