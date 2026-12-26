import { UnsavedChanges } from './UnsavedChanges';
import { isAxiosError } from 'axios';
import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { NationalitySelect } from '@/components/common/NationalitySelect';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { EmptyState } from '@/components/common/EmptyState';
import { FormSection } from '@/components/common/FormSection';
import { Icon, PencilIcon, SquarePenIcon, Trash2Icon, UserIcon } from '@/components/common/icons';
import { List, ListRow } from '@/components/common/List';
import { PasswordInput } from '@/components/common/PasswordInput';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { RowActions } from '@/components/common/RowActions';
import { Text } from '@/components/common/Text';
import { BookingCodeValue } from '@/components/common/BookingCodeValue';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { AdminSwitch } from '@/components/common/admin/AdminControls';
import { Button, ButtonAnchor } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EntityHeader } from '@/components/common/layout/EntityHeader';
import { Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import {
  GUARDIAN_RELATIONSHIPS,
  useAdminPatient,
  useRegenerateAdminPatientBookingCode,
  useRemoveAdminGuardian,
  useSendAdminPatientActivation,
  useSetAdminPatientActive,
  useUpdateAdminGuardian,
  useUpdateAdminPatient,
  type AdminGuardian,
  type AdminGuardianFields,
  type AdminPatientBookingCode,
  type AdminPatientDetail,
  type AdminPatientPortal,
} from '../../lib/api/admin/patients';
import { useFormModal } from '../../lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';
import { Ltr } from '@/components/common/Ltr';
import { formatDate } from '@/lib/admin/format';
import { AdminDividedRow } from '@/components/common/admin/AdminLayout';

/** The portal states as admin statuses: one colour, icon and label each (lib/admin/statusTone.ts). */
const PORTAL_STATUS: Record<AdminPatientPortal['badge'], 'active' | 'awaiting_first_login' | 'pending_activation' | 'not_activated'> = {
  active: 'active',
  awaiting_first_login: 'awaiting_first_login',
  activation_pending: 'pending_activation',
  not_activated: 'not_activated',
};

/** A server date label ("Jan 02, 2026") in the admin date format; "Today" and other words stay as sent. */
const SERVER_DAY = /^[A-Z][a-z]{2} \d{2}, \d{4}$/;
const dayLabel = (label: string | null): string => (label === null ? '—' : SERVER_DAY.test(label) ? formatDate(label) : label);

const capitalize = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

export function PatientDetailPage() {
  const [params, setParams] = useSearchParams();
  const id = params.get('patient') ?? '';
  const editing = params.get('edit') === 'identity';
  const setEditing = (open: boolean) => {
    const next = new URLSearchParams(params);
    if (open) next.set('edit', 'identity');
    else next.delete('edit');
    setParams(next, { replace: true });
  };
  const [removeId, setRemoveId] = useState<string | null>(null);
  // The dialog keeps the state it was opened for, so it does not flip when the refetch changes `is_active`.
  const [account, setAccount] = useState<{ open: boolean; enable: boolean }>({ open: false, enable: false });

  const detail = useAdminPatient(id);
  const row = detail.data;
  usePageMeta({
    title: row?.name || t('admin.patient_detail.patient_details'),
    breadcrumbs: [{ url: '/admin-dashboard/patients', label: t('admin.patient_detail.patients') }, { url: null, label: row?.name || t('admin.patient_detail.patient') }],
  });

  const toggle = useSetAdminPatientActive(id);
  const remove = useRemoveAdminGuardian(id);
  const guardian = useFormModal(useUpdateAdminGuardian(id), {
    empty: (): AdminGuardianFields => ({ first_name: '', last_name: '', phone: '', relationship: '' }),
    variables: (fields, link: AdminGuardian | null) => ({ guardianId: link?.id ?? '', ...fields }),
  });

  if (id === '') return <Page fill><Text>{t('admin.patient_detail.patient_not_found')}</Text></Page>;

  const accountVariant = account.enable ? 'confirm' : 'danger';

  return (
    <Page fill>
      <QueryBoundary query={detail} variant="detail">
        {(row) => (
          <>
            <EntityHeader
              layout="identity"
              avatar={<Avatar size="md" alt={row.name} fallback={row.initials} tone="auto" />}
              title={row.name || '—'}
              meta={row.discipline ? `${row.file_no} · ${row.discipline}` : row.file_no}
              badges={<StatusBadge status={row.is_active ? 'active' : 'disabled'} />}
              actions={
                <>
                  <AdminSwitch checked={row.is_active} disabled={toggle.isPending} onChange={(checked) => setAccount({ open: true, enable: checked })} label={t('admin.patient_detail.account_active')} />
                  {row.therapist?.id ? (
                    <ButtonAnchor variant="secondary" href={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist.id)}`} target="_blank" rel="noopener noreferrer">{t('admin.patient_detail.view_therapist_profile')}</ButtonAnchor>
                  ) : null}
                </>
              }
            />

            <div className="grid items-start gap-3 lg:grid-cols-2">
              <div className="flex min-w-0 flex-col gap-3">
                <Card
                  title={t('admin.patient_detail.identity_contact')}
                  subtitle={t('admin.patient_detail.admins_can_update_all_portal_identity_fields_clinical')}
                  stackHeaderActions
                  headerActions={!editing ? <Button size="sm" variant="secondary" type="button" icon={<Icon icon={SquarePenIcon} />} onClick={() => setEditing(true)}>{t('admin.patient_detail.edit')}</Button> : undefined}
                >
                  {editing ? (
                    <IdentityForm row={row} onDone={() => setEditing(false)} onCancel={() => setEditing(false)} />
                  ) : (
                    <DescriptionList compact wrap
                      columns={2}
                      items={[
                        { label: t('admin.patient_detail.full_name'), value: row.full_name },
                        { label: t('admin.patient_detail.middle_name'), value: row.edit.middle_name || '—' },
                        { label: t('admin.patient_detail.date_of_birth'), value: row.edit.date_of_birth !== '' ? formatDate(row.edit.date_of_birth) : (row.date_of_birth ?? '—') },
                        { label: t('admin.patient_detail.age'), value: row.age ?? '—' },
                        { label: t('admin.patient_detail.gender'), value: row.gender ?? '—' },
                        { label: t('admin.patient_detail.phone'), value: <Ltr>{row.phone_display}</Ltr> },
                        { label: t('admin.patient_detail.email'), value: row.email ? <Ltr>{row.email}</Ltr> : '—' },
                        { label: t('admin.patient_detail.nationality'), value: row.nationality },
                        { label: t('admin.patient_detail.blood_type'), value: row.blood_type },
                        { label: t('admin.patient_detail.password'), value: row.has_password ? t('admin.patient_detail.password_set_hidden') : t('admin.patient_detail.password_not_set') },
                        { label: t('admin.patient_detail.address'), value: row.address },
                      ]}
                    />
                  )}
                </Card>

                {row.guardians.length > 0 ? (
                  <Card title={t('admin.patient_detail.linked_guardian')} subtitle={t('admin.patient_detail.guardian_managed_note')}>
                    <Stack gap="2">
                      {row.guardians_need_phone ? <output>{t('admin.patient_detail.no_phone_on_file_for_the_patient_or_guardian')}</output> : null}
                      <List label={t('admin.patient_detail.guardians')}>
                        {row.guardians.map((link) => (
                          <ListRow
                            key={link.id}
                            title={link.name || t('admin.patient_detail.guardian')}
                            meta={guardianMeta(link)}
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
                    </Stack>
                  </Card>
                ) : null}
              </div>

              <div className="flex min-w-0 flex-col gap-3">
                <Card title={t('admin.patient_detail.account')}>
                  <Stack gap="4">
                    <DescriptionList compact wrap
                      columns={2}
                      items={[
                        { label: t('admin.patient_detail.status'), value: <StatusBadge status={row.is_active ? 'active' : 'disabled'} /> },
                        { label: t('admin.patient_detail.account_type'), value: row.account.account_type },
                        { label: t('admin.patient_detail.portal_access'), value: <StatusBadge status={PORTAL_STATUS[row.portal.badge]} /> },
                        { label: t('admin.patient_detail.created_by'), value: row.account.created_by ?? '—' },
                        { label: t('admin.patient_detail.created_on'), value: dayLabel(row.created_on) },
                        { label: t('admin.patient_detail.last_login'), value: row.last_login_at },
                      ]}
                    />
                    {row.portal.can_send ? <ActivationSection key={row.portal.phone} patientId={row.id} portal={row.portal} phoneCountries={row.phone_countries} /> : null}
                    <BookingCodeSection patientId={row.id} bookingCode={row.booking_code} />
                  </Stack>
                </Card>

                <Card title={t('admin.patient_detail.assigned_therapists')}>
                  {/* The patients list links here with #linked-clinicians, so the id stays. */}
                  <div id="linked-clinicians">
                    {row.therapists.length === 0 ? (
                      <EmptyState size="compact" icon={UserIcon} title={t('admin.patient_detail.no_therapist_assigned_yet')} description={t('admin.patient_detail.once_the_patient_is_linked_to_a_therapist')} />
                    ) : (
                      <Stack gap="4">
                        {row.therapists.map((therapist, index) => (
                          <AdminDividedRow key={`${therapist.id ?? 'none'}-${index}`}>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                              {therapist.name !== '' ? <Text weight="medium">{t('admin.patient_detail.dr_name', { name: therapist.name })}</Text> : <Text tone="muted">—</Text>}
                              {therapist.id ? <span><ButtonAnchor variant="secondary" size="sm" href={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(therapist.id)}`} target="_blank" rel="noopener noreferrer">{t('admin.patient_detail.view_therapist')}</ButtonAnchor></span> : null}
                            </div>
                            <Text tone="muted">{[therapist.type ?? '—', therapist.plan].filter((part) => part !== null && part !== '').join(' · ')}</Text>
                            <Text tone="muted">{t('admin.patient_detail.file_no')}{therapist.file_no}</Text>
                            <Text tone="muted">{t('admin.patient_detail.first_visit')}{dayLabel(therapist.first_visit)}</Text>
                          </AdminDividedRow>
                        ))}
                      </Stack>
                    )}
                  </div>
                </Card>
              </div>
            </div>
          </>
        )}
      </QueryBoundary>

      <FormModal
        title={t('admin.patient_detail.edit_guardian')}
        subtitle={t('admin.patient_detail.edit_guardian_subtitle')}
        dialogId="edit-guardian"
        busyLabel={t('admin.patient_detail.saving')}
        submitLabel={t('admin.patient_detail.save')}
        {...guardian.modal}
      >
        <div className="flex flex-col gap-3">
          <Field id="g-first" label={t('admin.patient_detail.first_name')} error={guardian.errors.first_name}><Input id="g-first" placeholder={t('admin.patient_detail.first_name_placeholder')} value={guardian.fields.first_name} onChange={(event) => guardian.set({ first_name: event.target.value })} /></Field>
          <Field id="g-last" label={t('admin.patient_detail.last_name')} error={guardian.errors.last_name}><Input id="g-last" placeholder={t('admin.patient_detail.last_name_placeholder')} value={guardian.fields.last_name} onChange={(event) => guardian.set({ last_name: event.target.value })} /></Field>
          <Field id="g-phone" label={t('admin.patient_detail.phone')} error={guardian.errors.phone}><PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id="g-phone" options={detail.data?.phone_countries ?? []} value={guardian.fields.phone} onChange={(phone) => guardian.set({ phone })} error={guardian.errors.phone} /></Field>
          <Field id="g-rel" label={t('admin.patient_detail.relationship')} error={guardian.errors.relationship}>
            <Select id="g-rel" value={guardian.fields.relationship} onChange={(event) => guardian.set({ relationship: event.target.value })}>
              <option value="">—</option>
              {relationshipOptions(guardian.target?.edit.relationship ?? '').map((value) => <option key={value} value={value}>{value}</option>)}
            </Select>
          </Field>
          {(guardian.target?.active_patient_count ?? 0) > 1 ? <Text>{t('admin.patient_detail.guardian_linked_to_patients', { count: guardian.target?.active_patient_count ?? 0 })}</Text> : null}
          {guardian.target?.has_claimed_account ? <Text>{t('admin.patient_detail.guardian_has_activated_their_account')}</Text> : null}
        </div>
      </FormModal>
      <ConfirmModal
        title={account.enable ? t('admin.patient_detail.enable_account') : t('admin.patient_detail.disable_account')}
        dialogId={account.enable ? 'enable-patient-account' : 'disable-patient-account'}
        variant={accountVariant}
        open={account.open}
        locked={toggle.isPending}
        onClose={() => { if (!toggle.isPending) setAccount((current) => ({ ...current, open: false })); }}
        onConfirm={() => toggle.mutate(account.enable, { onSettled: () => setAccount((current) => ({ ...current, open: false })) })}
        confirmLabel={account.enable ? t('admin.patient_detail.enable_account') : t('admin.patient_detail.disable_account')}
        busy={toggle.isPending}
        busyLabel={account.enable ? t('admin.patient_detail.enabling') : t('admin.patient_detail.disabling')}
        confirmDisabled={toggle.isPending}
        impact={account.enable ? undefined : t('admin.patient_detail.disable_account_impact', { name: row?.name ?? '' })}
      >
        <Text>{account.enable ? t('admin.patient_detail.enable_account_question', { name: row?.name ?? '' }) : t('admin.patient_detail.disable_account_question', { name: row?.name ?? '' })}</Text>
        {account.enable ? <Text tone="muted">{t('admin.patient_detail.enable_account_effect')}</Text> : null}
      </ConfirmModal>
      <ConfirmModal
        title={t('admin.patient_detail.remove_guardian')}
        subtitle={t('admin.patient_detail.remove_guardian_subtitle')}
        dialogId="remove-guardian"
        open={removeId !== null}
        locked={remove.isPending}
        onClose={() => setRemoveId(null)}
        onConfirm={() => removeId && remove.mutate(removeId, { onSuccess: () => setRemoveId(null) })}
        confirmLabel={t('admin.patient_detail.remove_guardian_confirm')}
        busy={remove.isPending}
        busyLabel={t('admin.patient_detail.removing')}
        confirmDisabled={remove.isPending}
        variant="danger"
      />
    </Page>
  );
}

/** The "send the activation link" block: the number is editable, and a guardian-managed patient's new number is saved on the guardian by the server. */
function ActivationSection({ patientId, portal, phoneCountries }: { patientId: string; portal: AdminPatientPortal; phoneCountries: AdminPatientDetail['phone_countries'] }) {
  const [phone, setPhone] = useState(portal.phone);
  const send = useSendAdminPatientActivation(patientId);
  const title = portal.uses_guardian_phone
    ? t('admin.patient_detail.activate_guardian_portal_access')
    : portal.has_prior_send ? t('admin.patient_detail.portal_activation_pending_title') : t('admin.patient_detail.send_portal_activation_link');
  const description = portal.uses_guardian_phone
    ? t('admin.patient_detail.activation_description_guardian')
    : portal.has_prior_send ? t('admin.patient_detail.activation_description_pending') : t('admin.patient_detail.activation_description_first');

  return (
    <section className="flex flex-col gap-3" id="patient-portal-activation">
      <Stack gap="2">
        <Text size="label" tone="muted">{t('admin.patient_detail.patient_portal')}</Text>
        <Text as="h3" weight="semibold">{title}</Text>
        <Text tone="muted">{description}</Text>
      </Stack>
      {portal.guardian !== null ? (
        <Stack gap="2">
          <Text size="label" tone="muted">{t('admin.patient_detail.linked_guardian')}</Text>
          <Text weight="medium">{portal.guardian.name}{portal.guardian.relationship ? ` · ${capitalize(portal.guardian.relationship)}` : ''}</Text>
          {portal.guardian.phone_display ? <Text tone="muted"><Ltr>{portal.guardian.phone_display}</Ltr></Text> : null}
        </Stack>
      ) : null}
      <Field id="activation-send-phone" label={t('admin.patient_detail.recipient_phone', { recipient: portal.recipient_label })} error={send.fieldErrors.phone}>
        <PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id="activation-send-phone" options={phoneCountries} value={phone} errorKey="phone" error={send.fieldErrors.phone} onChange={setPhone} />
      </Field>
      <Stack gap="2">
        <Button variant="secondary" type="button" disabled={send.isPending} onClick={() => send.mutate(phone)} busy={send.isPending} busyLabel={t('admin.patient_detail.sending')}>{t('admin.patient_detail.send_activation_link')}</Button>
      </Stack>
      {portal.uses_guardian_phone ? <Text size="label" tone="muted">{t('admin.patient_detail.activation_sent_to_guardian_note')}</Text> : null}
      {portal.last_sent !== null ? <Text size="label" tone="muted">{t('admin.patient_detail.last_sent', { when: portal.last_sent })}</Text> : null}
    </section>
  );
}

/** The account's booking code with copy, and "Create new code" (confirmed) with the reminder to check the request came from the patient's registered phone. */
function BookingCodeSection({ patientId, bookingCode }: { patientId: string; bookingCode: AdminPatientBookingCode }) {
  const [confirming, setConfirming] = useState(false);
  const regenerate = useRegenerateAdminPatientBookingCode(patientId);
  const rateLimited = isAxiosError(regenerate.error) && regenerate.error.response?.status === 429;

  return (
    <section className="flex flex-col gap-3" id="patient-booking-code">
      <Stack gap="2">
        <Text size="label" tone="muted">{t('admin.patient_detail.booking_code')}</Text>
        {bookingCode.value ? (
          <Text weight="medium">
            <BookingCodeValue code={bookingCode.value} copyLabel={t('admin.patient_detail.copy_booking_code')} copiedLabel={t('admin.patient_detail.booking_code_copied')} />
          </Text>
        ) : (
          <Text tone="muted">{t('admin.patient_detail.no_booking_code')}</Text>
        )}
      </Stack>
      {bookingCode.can_regenerate ? (
        <Stack gap="2">
          <div className="flex flex-wrap items-center gap-3">
            <Button variant="secondary" type="button" disabled={regenerate.isPending} onClick={() => setConfirming(true)}>{t('admin.patient_detail.regenerate_booking_code')}</Button>
            <Text size="label" tone="muted">{t('admin.patient_detail.regenerate_booking_code_hint')}</Text>
          </div>
          {rateLimited ? <Text size="label" tone="muted" role="alert">{t('admin.patient_detail.booking_code_rate_limited')}</Text> : null}
        </Stack>
      ) : null}
      <ConfirmModal
        title={t('admin.patient_detail.regenerate_confirm_title')}
        dialogId="regenerate-booking-code"
        open={confirming}
        locked={regenerate.isPending}
        onClose={() => { if (!regenerate.isPending) setConfirming(false); }}
        onConfirm={() => regenerate.mutate(undefined, { onSettled: () => setConfirming(false) })}
        confirmLabel={t('admin.patient_detail.regenerate_booking_code')}
        busy={regenerate.isPending}
        busyLabel={t('admin.patient_detail.regenerating')}
        confirmDisabled={regenerate.isPending}
        impact={t('admin.patient_detail.regenerate_booking_code_hint')}
      >
        <Text>{t('admin.patient_detail.regenerate_confirm_question')}</Text>
      </ConfirmModal>
    </section>
  );
}

function guardianMeta(link: AdminGuardian): string {
  const parts = [link.relationship !== '' ? capitalize(link.relationship) : t('admin.patient_detail.guardian'), link.phone_display, link.email];
  return parts.filter((part) => part !== null && part !== '').join(' · ') || t('admin.patient_detail.no_contact_on_file');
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
  if (row.id !== formRow.id) {
    setFormRow(row);
    setFields({ ...row.edit, password: '', password_confirmation: '' });
  }
  const dirty = Object.entries(fields).some(([key, value]) => value !== (formRow.edit[key as keyof typeof formRow.edit] ?? ''));
  const save = useUpdateAdminPatient(row.id);
  const errors = save.fieldErrors;
  const set = (key: string, value: string) => setFields((current) => ({ ...current, [key]: value }));

  return (
    <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); save.mutate(fields, { onSuccess: onDone }); }}>
      <UnsavedChanges dirty={dirty} />
      <Grid>
        <Field id="edit-first-name" label={t('admin.patient_detail.first_name')} error={errors.first_name}><Input id="edit-first-name" value={fields.first_name} onChange={(event) => set('first_name', event.target.value)} /></Field>
        <Field id="edit-last-name" label={t('admin.patient_detail.last_name')} error={errors.last_name}><Input id="edit-last-name" value={fields.last_name} onChange={(event) => set('last_name', event.target.value)} /></Field>
        <Field id="edit-middle-name" full label={t('admin.patient_detail.middle_name')} error={errors.middle_name}><Input id="edit-middle-name" value={fields.middle_name} onChange={(event) => set('middle_name', event.target.value)} /></Field>
        <Field id="edit-dob" label={t('admin.patient_detail.date_of_birth')} error={errors.date_of_birth}><DatePicker id="edit-dob" value={fields.date_of_birth} onChange={(value) => set('date_of_birth', value)} /></Field>
        <Field id="edit-gender" label={t('admin.patient_detail.gender')} error={errors.gender}>
          <Select id="edit-gender" value={fields.gender} onChange={(event) => set('gender', event.target.value)}>
            <option value="">{t('admin.patient_detail.select')}</option>
            <option value="male">{t('admin.patient_detail.male')}</option>
            <option value="female">{t('admin.patient_detail.female')}</option>
          </Select>
        </Field>
        <Field id="edit-email" full label={t('admin.patient_detail.email')} error={errors.email}><Input id="edit-email" type="email" value={fields.email} onChange={(event) => set('email', event.target.value)} /></Field>
        <Field id="edit-phone" full label={t('admin.patient_detail.phone')} error={errors.phone}><PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id="edit-phone" options={row.phone_countries} value={fields.phone} onChange={(phone) => set('phone', phone)} error={errors.phone} /></Field>
        <Field id="edit-nationality" full label={t('admin.patient_detail.nationality')} error={errors.nationality}><NationalitySelect id="edit-nationality" options={row.nationalities} value={fields.nationality} onChange={(nationality) => set('nationality', nationality)} /></Field>
        <Field id="edit-blood-type" label={t('admin.patient_detail.blood_type')} error={errors.blood_type}>
          <Select id="edit-blood-type" value={fields.blood_type} onChange={(event) => set('blood_type', event.target.value)}>
            <option value="">{t('admin.patient_detail.select')}</option>
            {row.blood_types.map((type) => <option key={type} value={type}>{type}</option>)}
          </Select>
        </Field>
        <Field id="edit-address" full label={t('admin.patient_detail.address')} error={errors.address}><Textarea id="edit-address" rows={3} placeholder={t('admin.patient_detail.address_placeholder')} value={fields.address} onChange={(event) => set('address', event.target.value)} /></Field>
      </Grid>
      <FormSection title={t('admin.patient_detail.password')} columns={2}>
        <Field full><Text>{row.has_password ? t('admin.patient_detail.password_set_hidden') : t('admin.patient_detail.password_not_set')}</Text></Field>
        <Field id="edit-password" label={t('admin.patient_detail.new_password')} error={errors.password}><PasswordInput id="edit-password" autoComplete="new-password" placeholder={row.has_password ? t('admin.patient_detail.leave_blank_to_keep_current') : t('admin.patient_detail.set_a_password')} value={fields.password} onChange={(event) => set('password', event.target.value)} /></Field>
        <Field id="edit-password-confirmation" label={t('admin.patient_detail.confirm_password')} error={errors.password_confirmation}><PasswordInput id="edit-password-confirmation" autoComplete="new-password" placeholder={t('admin.patient_detail.repeat_new_password')} value={fields.password_confirmation} onChange={(event) => set('password_confirmation', event.target.value)} /></Field>
        <Field full><Text size="label" tone="muted">{t('admin.patient_detail.password_note')}</Text></Field>
      </FormSection>
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="secondary" type="button" onClick={onCancel}>{t('admin.patient_detail.cancel')}</Button>
        <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('admin.patient_detail.saving')}>{t('admin.patient_detail.save')}</Button>
      </div>
    </form>
  );
}
