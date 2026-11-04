import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { ErrorState } from '@/components/common/ErrorState';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { Page } from '@/components/common/layout/Page';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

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
    onError: (error) => toast({ title: 'Could not update the account', body: axiosMessage(error), status: 'danger' }),
  });
  const send = useMutation({
    mutationFn: async () => api.post(`/admin/patients/${encodeURIComponent(id)}/activation`, { phone: row?.portal.phone ?? '' }),
    onSuccess: () => { toast({ title: 'Activation link sent', body: 'The patient will receive a WhatsApp message with a link to set their password.', status: 'success' }); refresh(); },
    onError: (error) => toast({ title: 'Could not send the activation link', body: axiosMessage(error), status: 'danger' }),
  });
  const remove = useMutation({
    mutationFn: async (guardianId: string) => api.delete(`/admin/patients/${encodeURIComponent(id)}/guardians/${encodeURIComponent(guardianId)}`),
    onSuccess: () => { toast({ title: 'Guardian relationship removed', status: 'success' }); setRemoveId(null); refresh(); },
    onError: (error) => toast({ title: 'Could not remove the guardian', body: axiosMessage(error), status: 'danger' }),
  });

  if (id === '') return <Page><p>{t('admin.patient_detail.patient_not_found')}</p></Page>;

  return (
    <Page>
      <DetailHeader
        avatar={<Avatar alt={row?.name ?? ''} fallback={row?.initials ?? '?'} />}
        title={row?.name ?? 'Patient'}
        meta={row?.file_no}
        badges={row ? <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? 'Active' : 'Disabled'}</Badge> : null}
        actions={row ? (
          <span className="flex flex-wrap items-center gap-3">
            <Switch checked={row.is_active} disabled={toggle.isPending} onChange={(checked) => toggle.mutate(checked)} label={row.is_active ? 'Account active' : 'Account disabled'} />
            {row.portal.can_send ? (
              <Button variant="secondary" type="button" disabled={send.isPending} onClick={() => send.mutate()} busy={send.isPending} busyLabel="Sending…">{t('admin.patient_detail.send_activation_link')}</Button>
            ) : null}
          </span>
        ) : null}
      />

      {row ? (
        <div className="grid gap-4 lg:grid-cols-2">
          <Card
            title={t('admin.patient_detail.identity_contact')}
            subtitle="Admins can update all portal identity fields. Clinical data belongs to the therapist record."
            actions={!editing ? <Button variant="secondary" type="button" onClick={() => setEditing(true)}>{t('admin.patient_detail.edit')}</Button> : undefined}
          >
            {editing ? (
              <IdentityForm row={row} onDone={() => { setEditing(false); refresh(); }} onCancel={() => setEditing(false)} />
            ) : (
              <DescriptionList
                columns={2}
                items={[
                  { label: 'Full name', value: row.name },
                  { label: 'Middle name', value: row.edit.middle_name || '—' },
                  { label: 'Date of birth', value: row.date_of_birth ?? '—' },
                  { label: 'Age', value: row.age != null ? String(row.age) : '—' },
                  { label: 'Gender', value: row.gender },
                  { label: 'Phone', value: row.phone_display },
                  { label: 'Email', value: row.email ?? '—' },
                  { label: 'Nationality', value: row.nationality },
                  { label: 'Blood type', value: row.blood_type },
                  { label: 'Address', value: row.address },
                  { label: 'Last login', value: row.last_login_at },
                ]}
              />
            )}
          </Card>

          <div className="flex flex-col gap-4">
            <Card title={t('admin.patient_detail.assigned_therapist')}>
              <div className="flex flex-col gap-2" id="linked-clinicians">
                {row.therapist ? (
                  row.therapist.id
                    ? <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist.id)}`}>{row.therapist.name}</PanelLink>
                    : <p>{row.therapist.name}</p>
                ) : <p>—</p>}
                {row.discipline ? <p>{row.discipline}</p> : null}
                <p>{t('admin.patient_detail.created')}{row.created_on ?? '—'}</p>
              </div>
            </Card>

            <Card title={t('admin.patient_detail.guardians')}>
              {row.guardians.length === 0 ? <p>—</p> : null}
              <div className="flex flex-col gap-3">
                {row.guardians.map((link) => (
                  <div key={link.id} className="flex flex-col gap-2">
                    <p>{link.name} · {link.relationship}</p>
                    <p>{link.phone_display}</p>
                    <span className="flex flex-wrap items-center gap-2">
                      <Button variant="secondary" type="button" onClick={() => setGuardian(link)}>{t('admin.patient_detail.edit')}</Button>
                      <Button variant="secondary" type="button" onClick={() => setRemoveId(link.id)}>{t('admin.patient_detail.remove')}</Button>
                    </span>
                  </div>
                ))}
              </div>
            </Card>
          </div>
        </div>
      ) : detail.isError ? (
        <ErrorState onRetry={() => void detail.refetch()} retrying={detail.isFetching} />
      ) : null}

      {row && guardian ? (
        <GuardianModal patientId={id} guardian={guardian} countries={row.phone_countries} onClose={() => setGuardian(null)} onDone={refresh} />
      ) : null}
      <ConfirmModal
        title={t('admin.patient_detail.remove_guardian')}
        dialogId="remove-guardian"
        open={removeId !== null}
        locked={remove.isPending}
        onClose={() => setRemoveId(null)}
        onConfirm={() => removeId && remove.mutate(removeId)}
        confirmLabel="Remove"
        busy={remove.isPending}
        busyLabel="Removing…"
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <p>{t('admin.patient_detail.remove_this_guardian_relationship')}</p>
      </ConfirmModal>
    </Page>
  );
}

function IdentityForm({ row, onDone, onCancel }: { row: Detail; onDone: () => void; onCancel: () => void }) {
  const [fields, setFields] = useState({ ...row.edit, password: '', password_confirmation: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [formRow, setFormRow] = useState(row);
  if (row !== formRow) {
    setFormRow(row);
    setFields({ ...row.edit, password: '', password_confirmation: '' });
  }
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/patients/${encodeURIComponent(row.id)}`, fields),
    onSuccess: (response) => {
      const reset = (response.data as { data?: { password_reset?: boolean } }).data?.password_reset;
      toast({ title: reset ? 'Patient updated. Share the new password with the user directly.' : 'Patient identity updated', status: 'success' });
      onDone();
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const set = (key: string, value: string) => setFields((current) => ({ ...current, [key]: value }));

  return (
    <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
      <div className="grid gap-3 md:grid-cols-2">
        <Field id="edit-first-name" label={t('admin.patient_detail.first_name')} error={errors.first_name}><Input id="edit-first-name" value={fields.first_name} onChange={(event) => set('first_name', event.target.value)} /></Field>
        <Field id="edit-last-name" label={t('admin.patient_detail.last_name')} error={errors.last_name}><Input id="edit-last-name" value={fields.last_name} onChange={(event) => set('last_name', event.target.value)} /></Field>
        <Field id="edit-middle-name" label={t('admin.patient_detail.middle_name')} error={errors.middle_name}><Input id="edit-middle-name" value={fields.middle_name} onChange={(event) => set('middle_name', event.target.value)} /></Field>
        <Field id="edit-dob" label={t('admin.patient_detail.date_of_birth')} error={errors.date_of_birth}><DatePicker id="edit-dob" value={fields.date_of_birth} onChange={(value) => set('date_of_birth', value)} /></Field>
        <Field id="edit-gender" label={t('admin.patient_detail.gender')} error={errors.gender}>
          <Select id="edit-gender" value={fields.gender} onChange={(event) => set('gender', event.target.value)}>
            <option value="">—</option>
            <option value="male">{t('admin.patient_detail.male')}</option>
            <option value="female">{t('admin.patient_detail.female')}</option>
          </Select>
        </Field>
        <Field id="edit-email" label={t('admin.patient_detail.email')} error={errors.email}><Input id="edit-email" type="email" value={fields.email} onChange={(event) => set('email', event.target.value)} /></Field>
        <Field id="edit-phone" label={t('admin.patient_detail.phone')} error={errors.phone}><PhoneCountryInput id="edit-phone" options={row.phone_countries} value={fields.phone} onChange={(phone) => set('phone', phone)} error={errors.phone} /></Field>
        <Field id="edit-nationality" label={t('admin.patient_detail.nationality')} error={errors.nationality}><Input id="edit-nationality" value={fields.nationality} onChange={(event) => set('nationality', event.target.value)} /></Field>
        <Field id="edit-blood-type" label={t('admin.patient_detail.blood_type')} error={errors.blood_type}>
          <Select id="edit-blood-type" value={fields.blood_type} onChange={(event) => set('blood_type', event.target.value)}>
            <option value="">—</option>
            {row.blood_types.map((type) => <option key={type} value={type}>{type}</option>)}
          </Select>
        </Field>
        <Field id="edit-address" label={t('admin.patient_detail.address')} error={errors.address}><Input id="edit-address" value={fields.address} onChange={(event) => set('address', event.target.value)} /></Field>
        <Field id="edit-password" label={t('admin.patient_detail.new_password')} error={errors.password}><Input id="edit-password" type="password" value={fields.password} onChange={(event) => set('password', event.target.value)} /></Field>
        <Field id="edit-password-confirmation" label={t('admin.patient_detail.confirm_password')} error={errors.password_confirmation}><Input id="edit-password-confirmation" type="password" value={fields.password_confirmation} onChange={(event) => set('password_confirmation', event.target.value)} /></Field>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="secondary" type="button" onClick={onCancel}>{t('admin.patient_detail.cancel')}</Button>
        <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">{t('admin.patient_detail.save_changes')}</Button>
      </div>
    </form>
  );
}

function GuardianModal({ patientId, guardian, countries, onClose, onDone }: { patientId: string; guardian: Guardian; countries: PhoneCountryOption[]; onClose: () => void; onDone: () => void }) {
  const [fields, setFields] = useState(guardian.edit);
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/patients/${encodeURIComponent(patientId)}/guardians/${encodeURIComponent(guardian.id)}`, fields),
    onSuccess: () => { toast({ title: 'Guardian contact updated', status: 'success' }); onClose(); onDone(); },
    onError: (error) => toast({ title: 'Could not update the guardian', body: axiosMessage(error), status: 'danger' }),
  });
  return (
    <FormModal
      title={t('admin.patient_detail.edit_guardian')}
      dialogId="edit-guardian"
      open
      locked={save.isPending}
      busy={save.isPending}
      busyLabel="Saving…"
      submitLabel="Save changes"
      onClose={onClose}
      onSubmit={() => save.mutate()}
    >
      <div className="flex flex-col gap-3">
        <Field id="g-first" label={t('admin.patient_detail.first_name')}><Input id="g-first" value={fields.first_name} onChange={(event) => setFields({ ...fields, first_name: event.target.value })} /></Field>
        <Field id="g-last" label={t('admin.patient_detail.last_name')}><Input id="g-last" value={fields.last_name} onChange={(event) => setFields({ ...fields, last_name: event.target.value })} /></Field>
        <Field id="g-phone" label={t('admin.patient_detail.phone')}><PhoneCountryInput id="g-phone" options={countries} value={fields.phone} onChange={(phone) => setFields({ ...fields, phone })} /></Field>
        <Field id="g-rel" label={t('admin.patient_detail.relationship')}><Input id="g-rel" value={fields.relationship} onChange={(event) => setFields({ ...fields, relationship: event.target.value })} /></Field>
      </div>
    </FormModal>
  );
}
