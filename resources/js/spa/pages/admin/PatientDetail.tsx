import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { FormSection } from '@/components/common/FormSection';
import { Icon, PencilIcon, Trash2Icon } from '@/components/common/icons';
import { List, ListRow } from '@/components/common/List';
import { PasswordInput } from '@/components/common/PasswordInput';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { RowActions } from '@/components/common/RowActions';
import { Text } from '@/components/common/Text';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EntityHeader } from '@/components/common/layout/EntityHeader';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import {
  GUARDIAN_RELATIONSHIPS,
  useAdminPatient,
  useRemoveAdminGuardian,
  useSendAdminPatientActivation,
  useSetAdminPatientActive,
  useUpdateAdminGuardian,
  useUpdateAdminPatient,
  type AdminGuardian,
  type AdminGuardianFields,
  type AdminPatientDetail,
} from '../../lib/api/admin/patients';
import { useFormModal } from '../../lib/hooks/useFormModal';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

export function PatientDetailPage() {
  const [params] = useSearchParams();
  const id = params.get('patient') ?? '';
  const startEditing = params.get('edit') === 'identity';
  const [editing, setEditing] = useState(startEditing);
  const [removeId, setRemoveId] = useState<string | null>(null);

  const detail = useAdminPatient(id);
  const row = detail.data;
  usePageMeta({
    title: row?.name || t('admin.patient_detail.patient_details'),
    breadcrumbs: [{ url: '/admin-dashboard/patients', label: t('admin.patient_detail.patients') }, { url: null, label: row?.name || t('admin.patient_detail.patient') }],
  });

  const toggle = useSetAdminPatientActive(id);
  const send = useSendAdminPatientActivation(id);
  const remove = useRemoveAdminGuardian(id);
  const guardian = useFormModal(useUpdateAdminGuardian(id), {
    empty: (): AdminGuardianFields => ({ first_name: '', last_name: '', phone: '', relationship: '' }),
    variables: (fields, link: AdminGuardian | null) => ({ guardianId: link?.id ?? '', ...fields }),
  });

  if (id === '') return <Page><p>{t('admin.patient_detail.patient_not_found')}</p></Page>;

  return (
    <Page>
      <QueryBoundary query={detail} variant="detail">
        {(row) => (
          <>
            <EntityHeader
              back={{ to: '/admin-dashboard/patients', label: t('admin.patient_detail.patients') }}
              avatar={<Avatar alt={row.name} fallback={row.initials} />}
              title={row.name || '—'}
              meta={row.file_no}
              badges={<Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? t('admin.patient_detail.active') : t('admin.patient_detail.disabled')}</Badge>}
              actions={
                <span className="flex flex-wrap items-center gap-3">
                  <Switch checked={row.is_active} disabled={toggle.isPending} onChange={(checked) => toggle.mutate(checked)} label={row.is_active ? t('admin.patient_detail.account_active') : t('admin.patient_detail.account_disabled')} />
                  {row.portal.can_send ? (
                    <Button variant="secondary" type="button" disabled={send.isPending} onClick={() => send.mutate(row.portal.phone)} busy={send.isPending} busyLabel={t('admin.patient_detail.sending')}>{t('admin.patient_detail.send_activation_link')}</Button>
                  ) : null}
                </span>
              }
            />

            <div className="grid gap-4 lg:grid-cols-2">
              <Card
                title={t('admin.patient_detail.identity_contact')}
                subtitle={t('admin.patient_detail.admins_can_update_all_portal_identity_fields_clinical')}
                actions={!editing ? <Button variant="secondary" type="button" onClick={() => setEditing(true)}>{t('admin.patient_detail.edit')}</Button> : undefined}
              >
                {editing ? (
                  <IdentityForm row={row} onDone={() => setEditing(false)} onCancel={() => setEditing(false)} />
                ) : (
                  <DescriptionList
                    columns={2}
                    items={[
                      { label: t('admin.patient_detail.full_name'), value: row.name || '—' },
                      { label: t('admin.patient_detail.middle_name'), value: row.edit.middle_name || '—' },
                      { label: t('admin.patient_detail.date_of_birth'), value: row.date_of_birth ?? '—' },
                      { label: t('admin.patient_detail.age'), value: row.age ?? '—' },
                      { label: t('admin.patient_detail.gender'), value: row.gender ?? '—' },
                      { label: t('admin.patient_detail.phone'), value: row.phone_display },
                      { label: t('admin.patient_detail.email'), value: row.email ?? '—' },
                      { label: t('admin.patient_detail.nationality'), value: row.nationality },
                      { label: t('admin.patient_detail.blood_type'), value: row.blood_type },
                      { label: t('admin.patient_detail.address'), value: row.address },
                      { label: t('admin.patient_detail.last_login'), value: row.last_login_at },
                    ]}
                  />
                )}
              </Card>

              <div className="flex flex-col gap-4">
                <Card title={t('admin.patient_detail.assigned_therapist')}>
                  {/* The patients list links here with #linked-clinicians, so the id stays. */}
                  <div id="linked-clinicians">
                    <Stack gap="2">
                      {row.therapist ? (
                        row.therapist.id
                          ? <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist.id)}`}>{row.therapist.name}</PanelLink>
                          : <Text weight="medium">{row.therapist.name}</Text>
                      ) : <Text tone="muted">—</Text>}
                      {row.discipline ? <Text tone="muted">{row.discipline}</Text> : null}
                      <Text tone="muted">{t('admin.patient_detail.created')}{row.created_on ?? '—'}</Text>
                    </Stack>
                  </div>
                </Card>

                <Card title={t('admin.patient_detail.guardians')}>
                  {row.guardians.length === 0 ? (
                    <Text tone="muted">—</Text>
                  ) : (
                    <List label={t('admin.patient_detail.guardians')}>
                      {row.guardians.map((link) => (
                        <ListRow
                          key={link.id}
                          title={link.name}
                          meta={`${link.relationship} · ${link.phone_display}`}
                          actions={
                            <RowActions
                              label={link.name}
                              primary={{ label: t('admin.patient_detail.edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => guardian.openWith({ ...link.edit, relationship: knownRelationship(link.edit.relationship) }, link) }}
                              items={[{ label: t('admin.patient_detail.remove'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setRemoveId(link.id) }]}
                            />
                          }
                        />
                      ))}
                    </List>
                  )}
                </Card>
              </div>
            </div>
          </>
        )}
      </QueryBoundary>

      <FormModal
        title={t('admin.patient_detail.edit_guardian')}
        dialogId="edit-guardian"
        busyLabel={t('admin.patient_detail.saving')}
        submitLabel={t('admin.patient_detail.save_changes')}
        {...guardian.modal}
      >
        <div className="flex flex-col gap-3">
          <Field id="g-first" label={t('admin.patient_detail.first_name')} error={guardian.errors.first_name}><Input id="g-first" placeholder={t('admin.patient_detail.first_name_placeholder')} value={guardian.fields.first_name} onChange={(event) => guardian.set({ first_name: event.target.value })} /></Field>
          <Field id="g-last" label={t('admin.patient_detail.last_name')} error={guardian.errors.last_name}><Input id="g-last" placeholder={t('admin.patient_detail.last_name_placeholder')} value={guardian.fields.last_name} onChange={(event) => guardian.set({ last_name: event.target.value })} /></Field>
          <Field id="g-phone" label={t('admin.patient_detail.phone')} error={guardian.errors.phone}><PhoneCountryInput id="g-phone" options={detail.data?.phone_countries ?? []} value={guardian.fields.phone} onChange={(phone) => guardian.set({ phone })} error={guardian.errors.phone} /></Field>
          <Field id="g-rel" label={t('admin.patient_detail.relationship')} error={guardian.errors.relationship}>
            <Select id="g-rel" value={guardian.fields.relationship} onChange={(event) => guardian.set({ relationship: event.target.value })}>
              <option value="">—</option>
              {relationshipOptions(guardian.target?.edit.relationship ?? '').map((value) => <option key={value} value={value}>{value}</option>)}
            </Select>
          </Field>
        </div>
      </FormModal>
      <ConfirmModal
        title={t('admin.patient_detail.remove_guardian')}
        dialogId="remove-guardian"
        open={removeId !== null}
        locked={remove.isPending}
        onClose={() => setRemoveId(null)}
        onConfirm={() => removeId && remove.mutate(removeId, { onSuccess: () => setRemoveId(null) })}
        confirmLabel={t('admin.patient_detail.remove')}
        busy={remove.isPending}
        busyLabel={t('admin.patient_detail.removing')}
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <p>{t('admin.patient_detail.remove_this_guardian_relationship')}</p>
      </ConfirmModal>
    </Page>
  );
}

/** A stored value the server would accept (it compares trimmed and lowercased) in its listed form; anything else as stored. */
function knownRelationship(stored: string): string {
  const normalized = stored.trim().toLowerCase();
  return GUARDIAN_RELATIONSHIPS.includes(normalized) ? normalized : stored;
}

/** The accepted values, plus a stored one outside the list so the modal still shows what is on file. */
function relationshipOptions(stored: string): readonly string[] {
  const current = knownRelationship(stored);
  return current === '' || GUARDIAN_RELATIONSHIPS.includes(current) ? GUARDIAN_RELATIONSHIPS : [...GUARDIAN_RELATIONSHIPS, current];
}

function IdentityForm({ row, onDone, onCancel }: { row: AdminPatientDetail; onDone: () => void; onCancel: () => void }) {
  const [fields, setFields] = useState({ ...row.edit, password: '', password_confirmation: '' });
  const [formRow, setFormRow] = useState(row);
  if (row !== formRow) {
    setFormRow(row);
    setFields({ ...row.edit, password: '', password_confirmation: '' });
  }
  const save = useUpdateAdminPatient(row.id);
  const errors = save.fieldErrors;
  const set = (key: string, value: string) => setFields((current) => ({ ...current, [key]: value }));

  return (
    <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); save.mutate(fields, { onSuccess: onDone }); }}>
      <FormSection title={t('admin.patient_detail.identity')} columns={2}>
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
        <Field id="edit-nationality" label={t('admin.patient_detail.nationality')} error={errors.nationality}><Input id="edit-nationality" value={fields.nationality} onChange={(event) => set('nationality', event.target.value)} /></Field>
        <Field id="edit-blood-type" label={t('admin.patient_detail.blood_type')} error={errors.blood_type}>
          <Select id="edit-blood-type" value={fields.blood_type} onChange={(event) => set('blood_type', event.target.value)}>
            <option value="">—</option>
            {row.blood_types.map((type) => <option key={type} value={type}>{type}</option>)}
          </Select>
        </Field>
      </FormSection>
      <FormSection title={t('admin.patient_detail.contact')} columns={2}>
        <Field id="edit-email" label={t('admin.patient_detail.email')} error={errors.email}><Input id="edit-email" type="email" value={fields.email} onChange={(event) => set('email', event.target.value)} /></Field>
        <Field id="edit-phone" label={t('admin.patient_detail.phone')} error={errors.phone}><PhoneCountryInput id="edit-phone" options={row.phone_countries} value={fields.phone} onChange={(phone) => set('phone', phone)} error={errors.phone} /></Field>
        <Field id="edit-address" label={t('admin.patient_detail.address')} error={errors.address}><Input id="edit-address" value={fields.address} onChange={(event) => set('address', event.target.value)} /></Field>
      </FormSection>
      <FormSection title={t('admin.patient_detail.password')} columns={2}>
        <Field id="edit-password" label={t('admin.patient_detail.new_password')} error={errors.password}><PasswordInput id="edit-password" value={fields.password} onChange={(event) => set('password', event.target.value)} /></Field>
        <Field id="edit-password-confirmation" label={t('admin.patient_detail.confirm_password')} error={errors.password_confirmation}><PasswordInput id="edit-password-confirmation" value={fields.password_confirmation} onChange={(event) => set('password_confirmation', event.target.value)} /></Field>
      </FormSection>
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="secondary" type="button" onClick={onCancel}>{t('admin.patient_detail.cancel')}</Button>
        <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('admin.patient_detail.saving')}>{t('admin.patient_detail.save_changes')}</Button>
      </div>
    </form>
  );
}