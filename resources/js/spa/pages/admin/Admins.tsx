import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { isAxiosError } from 'axios';
import { Icon, PencilIcon, PlusIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { formatTelInputDisplay, type PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

type AdminRow = {
  id: string;
  first_name: string;
  middle_name: string;
  last_name: string;
  name: string;
  initials: string;
  email: string;
  phone: string;
  phone_display: string;
  created_at: string | null;
};

type AdminsPayload = {
  data: AdminRow[];
  meta: { total: number; per_page: number; current_page: number; last_page: number };
  phone_countries: PhoneCountryOption[];
};

type Fields = {
  first_name: string;
  middle_name: string;
  last_name: string;
  email: string;
  phone: string;
  password: string;
  password_confirmation: string;
};

type FieldErrors = Partial<Record<keyof Fields, string>>;

function emptyFields(): Fields {
  return {
    first_name: '',
    middle_name: '',
    last_name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
  };
}

function capitalizeName(value: string): string {
  if (!/[A-Za-z]/.test(value)) {
    return value;
  }
  return value.replace(/(^|[\s-'])([a-z])/g, (_match, boundary: string, letter: string) => boundary + letter.toUpperCase());
}

function fieldErrors(error: unknown): FieldErrors | null {
  if (!isAxiosError(error) || error.response?.status !== 422) {
    return null;
  }
  const errors = (error.response.data as { errors?: Record<string, unknown> } | undefined)?.errors;
  if (!errors) {
    return null;
  }
  const out: FieldErrors = {};
  for (const [key, messages] of Object.entries(errors)) {
    if (Array.isArray(messages) && typeof messages[0] === 'string') {
      out[key as keyof Fields] = messages[0];
    }
  }
  return out;
}

function firstError(errors: FieldErrors): string {
  return Object.values(errors).find((message) => message) ?? 'Check the form and try again.';
}

export function AdminsPage() {
  usePageMeta({ title: 'Admins', breadcrumbs: [{ url: null, label: 'Admins' }] });

  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') || '1') || 1);
  const queryClient = useQueryClient();

  const list = useQuery({
    queryKey: queryKeys.admin.admins(page),
    queryFn: async () => (await api.get<AdminsPayload>('/admin/admins', { params: { page } })).data,
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const countries = list.data?.phone_countries ?? [];

  const [createOpen, setCreateOpen] = useState(false);
  const [createFields, setCreateFields] = useState<Fields>(emptyFields);
  const [createErrors, setCreateErrors] = useState<FieldErrors>({});

  const [editOpen, setEditOpen] = useState(false);
  const [editId, setEditId] = useState<string | null>(null);
  const [editFields, setEditFields] = useState<Fields>(emptyFields);
  const [editErrors, setEditErrors] = useState<FieldErrors>({});

  const goToPage = (next: number) => {
    const value = Math.max(1, next);
    setParams(value <= 1 ? {} : { page: String(value) });
  };

  const createAdmin = useMutation({
    mutationFn: async (fields: Fields) => (await api.post<{ data: AdminRow }>('/admin/admins', fields)).data.data,
    onSuccess: async () => {
      toast({ title: 'Admin created', status: 'success' });
      setCreateOpen(false);
      setCreateFields(emptyFields());
      setCreateErrors({});
      if (page === 1) {
        await queryClient.invalidateQueries({ queryKey: queryKeys.admin.admins(1) });
      } else {
        goToPage(1);
      }
    },
    onError: (error) => {
      const errors = fieldErrors(error);
      if (errors) {
        setCreateErrors(errors);
        toast({ title: 'Please fix the highlighted fields', body: firstError(errors), status: 'danger' });
        return;
      }
      toast({ title: 'Could not create admin', body: 'An unexpected error occurred while creating the admin. Please try again.', status: 'danger' });
    },
  });

  const updateAdmin = useMutation({
    mutationFn: async (input: { id: string; fields: Fields }) =>
      (await api.put<{ data: AdminRow }>(`/admin/admins/${encodeURIComponent(input.id)}`, input.fields)).data.data,
    onSuccess: async () => {
      toast({ title: 'Admin updated', status: 'success' });
      closeEdit();
      await queryClient.invalidateQueries({ queryKey: queryKeys.admin.admins(page) });
    },
    onError: (error) => {
      if (isAxiosError(error) && error.response?.status === 404) {
        toast({ title: 'Admin not found', body: 'That admin account is no longer available.', status: 'danger' });
        closeEdit();
        void queryClient.invalidateQueries({ queryKey: queryKeys.admin.admins(page) });
        return;
      }
      const errors = fieldErrors(error);
      if (errors) {
        setEditErrors(errors);
        toast({ title: 'Please fix the highlighted fields', body: firstError(errors), status: 'danger' });
        return;
      }
      toast({ title: 'Could not update admin', body: 'An unexpected error occurred while updating the admin. Please try again.', status: 'danger' });
    },
  });

  function closeCreate() {
    if (createAdmin.isPending) {
      return;
    }
    setCreateOpen(false);
    setCreateFields(emptyFields());
    setCreateErrors({});
  }

  function closeEdit() {
    if (updateAdmin.isPending) {
      return;
    }
    setEditOpen(false);
    setEditId(null);
    setEditFields(emptyFields());
    setEditErrors({});
  }

  function openEdit(row: AdminRow) {
    setEditId(row.id);
    setEditFields({
      first_name: row.first_name,
      middle_name: row.middle_name,
      last_name: row.last_name,
      email: row.email,
      phone: row.phone,
      password: '',
      password_confirmation: '',
    });
    setEditErrors({});
    setEditOpen(true);
  }

  function submitCreate() {
    if (createAdmin.isPending) {
      return;
    }
    setCreateErrors({});
    createAdmin.mutate(createFields);
  }

  function submitEdit() {
    if (updateAdmin.isPending || !editId) {
      return;
    }
    setEditErrors({});
    updateAdmin.mutate({ id: editId, fields: editFields });
  }

  const columns: DataTableColumn<AdminRow>[] = [
    {
      key: 'name',
      header: 'Name',
      render: (row) => (
        <span className="flex items-center gap-3">
          <Avatar alt={row.name} fallback={row.initials} />
          <span>{row.name}</span>
        </span>
      ),
    },
    { key: 'email', header: 'Email' },
    { key: 'phone_display', header: 'Phone' },
    { key: 'created_at', header: 'Created', render: (row) => row.created_at ?? '—' },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <span className="flex items-center gap-2" role="group" aria-label={`Actions for ${row.name}`}>
          <Button type="button" variant="ghost" size="sm" iconOnly icon={<Icon icon={PencilIcon} />} onClick={() => openEdit(row)} aria-label={`Edit ${row.name}`} />
          <Button type="button" variant="danger" size="sm" iconOnly icon={<Icon icon={Trash2Icon} />} disabled title={t('admin.admins.delete_is_not_available_yet')} aria-label={`Delete ${row.name} (not available yet)`} />
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.admins.admins')}
        subtitle="Create and manage administrator accounts."
        actions={
          <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => setCreateOpen(true)}>{t('admin.admins.create_admin')}</Button>
        }
      />

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending || list.isFetching}
        empty={<EmptyState title={t('admin.admins.no_admin_accounts_yet')} description={t('admin.admins.admin_accounts_will_appear_here_once_created')} icon={UsersIcon} size="compact" />}
      />

      {meta ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasMore={meta.current_page < meta.last_page}
          hasPrev={meta.current_page > 1}
          onNext={() => goToPage(meta.current_page + 1)}
          onPrev={() => goToPage(meta.current_page - 1)}
          label={t('admin.admins.admins_2')}
          busy={list.isFetching}
        />
      ) : null}

      <FormModal
        title={t('admin.admins.create_admin')}
        subtitle="Add a new administrator account. They can sign in immediately with this password."
        dialogId="create-staff-modal"
        open={createOpen}
        locked={createAdmin.isPending}
        busy={createAdmin.isPending}
        busyLabel="Creating…"
        submitLabel="Create admin"
        onClose={closeCreate}
        onSubmit={submitCreate}
      >
        <fieldset className="flex flex-col gap-4" disabled={createAdmin.isPending}>
          <NameFields idPrefix="ca" fields={createFields} errors={createErrors} onChange={(patch) => setCreateFields((current) => ({ ...current, ...patch }))} />
          <SettingsSection title={t('admin.admins.account_credentials')}>
            <div className="grid gap-3 md:grid-cols-2">
              <Field id="ca-email" label={t('admin.admins.email')} required error={createErrors.email}>
                <Input id="ca-email" name="email" type="email" placeholder={t('admin.admins.admin_clinic_com')} required maxLength={255} autoComplete="off" value={createFields.email} invalid={Boolean(createErrors.email)} onChange={(event) => setCreateFields((current) => ({ ...current, email: event.target.value }))} />
              </Field>
              <Field id="ca-phone" label={t('admin.admins.phone')} required hint="E.164, e.g. +96170123456" error={createErrors.phone}>
                <PhoneCountryInput id="ca-phone" name="phone" options={countries} value={createFields.phone} blurSync errorKey="phone" error={createErrors.phone} onChange={(phone) => setCreateFields((current) => ({ ...current, phone }))} />
              </Field>
              <PasswordFields idPrefix="ca" fields={createFields} errors={createErrors} required onChange={(patch) => setCreateFields((current) => ({ ...current, ...patch }))} />
            </div>
          </SettingsSection>
        </fieldset>
      </FormModal>

      <FormModal
        title={t('admin.admins.edit_admin')}
        subtitle="Update this administrator’s name and contact details."
        dialogId="edit-staff-modal"
        open={editOpen}
        locked={updateAdmin.isPending}
        busy={updateAdmin.isPending}
        busyLabel="Saving…"
        submitLabel="Save changes"
        onClose={closeEdit}
        onSubmit={submitEdit}
      >
        <fieldset className="flex flex-col gap-4" disabled={updateAdmin.isPending}>
          <NameFields idPrefix="ea" fields={editFields} errors={editErrors} onChange={(patch) => setEditFields((current) => ({ ...current, ...patch }))} />
          <SettingsSection title={t('admin.admins.account_credentials')}>
            <div className="grid gap-3 md:grid-cols-2">
              <Field id="ea-email" label={t('admin.admins.email')} required error={editErrors.email}>
                <Input id="ea-email" name="email" type="email" required maxLength={255} autoComplete="off" value={editFields.email} invalid={Boolean(editErrors.email)} onChange={(event) => setEditFields((current) => ({ ...current, email: event.target.value }))} />
              </Field>
              <Field id="ea-phone" label={t('admin.admins.phone')} required hint="E.164, e.g. +96170123456" error={editErrors.phone}>
                <Input
                  id="ea-phone"
                  name="phone"
                  type="tel"
                  required
                  autoComplete="tel"
                  value={formatTelInputDisplay(editFields.phone)}
                  invalid={Boolean(editErrors.phone)}
                  onChange={(event) => setEditFields((current) => ({ ...current, phone: event.target.value.replace(/\s+/g, '') }))}
                />
              </Field>
              <PasswordFields
                idPrefix="ea"
                fields={editFields}
                errors={editErrors}
                onChange={(patch) => setEditFields((current) => ({ ...current, ...patch }))}
                passwordLabel="New password"
                passwordHint="Leave blank to keep the current password"
                confirmLabel="Confirm new password"
              />
            </div>
          </SettingsSection>
        </fieldset>
      </FormModal>
    </Page>
  );
}

function NameFields({
  idPrefix,
  fields,
  errors,
  onChange,
}: {
  idPrefix: string;
  fields: Fields;
  errors: FieldErrors;
  onChange: (patch: Partial<Fields>) => void;
}) {
  const blurName = (key: 'first_name' | 'middle_name' | 'last_name', value: string) => {
    onChange({ [key]: capitalizeName(value) });
  };

  return (
    <SettingsSection title={t('admin.admins.personal_information')}>
      <div className="grid gap-3 md:grid-cols-2">
        <Field id={`${idPrefix}-first-name`} label={t('admin.admins.first_name')} required error={errors.first_name}>
          <Input
            id={`${idPrefix}-first-name`}
            name="first_name"
            type="text"
            placeholder={t('admin.admins.jane')}
            required
            minLength={1}
            maxLength={100}
            autoComplete="given-name"
            value={fields.first_name}
            invalid={Boolean(errors.first_name)}
            onChange={(event) => onChange({ first_name: event.target.value })}
            onBlur={(event) => blurName('first_name', event.target.value)}
          />
        </Field>
        <Field id={`${idPrefix}-last-name`} label={t('admin.admins.last_name')} required error={errors.last_name}>
          <Input
            id={`${idPrefix}-last-name`}
            name="last_name"
            type="text"
            placeholder={t('admin.admins.doe')}
            required
            minLength={1}
            maxLength={100}
            autoComplete="family-name"
            value={fields.last_name}
            invalid={Boolean(errors.last_name)}
            onChange={(event) => onChange({ last_name: event.target.value })}
            onBlur={(event) => blurName('last_name', event.target.value)}
          />
        </Field>
        <Field id={`${idPrefix}-middle-name`} label={t('admin.admins.middle_name')} hint="Optional" error={errors.middle_name}>
          <Input
            id={`${idPrefix}-middle-name`}
            name="middle_name"
            type="text"
            maxLength={100}
            autoComplete="additional-name"
            value={fields.middle_name}
            invalid={Boolean(errors.middle_name)}
            onChange={(event) => onChange({ middle_name: event.target.value })}
            onBlur={(event) => blurName('middle_name', event.target.value)}
          />
        </Field>
      </div>
    </SettingsSection>
  );
}

function PasswordFields({
  idPrefix,
  fields,
  errors,
  onChange,
  required = false,
  passwordLabel = 'Password',
  passwordHint = 'At least 8 characters',
  confirmLabel = 'Confirm password',
}: {
  idPrefix: string;
  fields: Fields;
  errors: FieldErrors;
  onChange: (patch: Partial<Fields>) => void;
  required?: boolean;
  passwordLabel?: string;
  passwordHint?: string;
  confirmLabel?: string;
}) {
  return (
    <>
      <Field id={`${idPrefix}-password`} label={passwordLabel} required={required} hint={passwordHint} error={errors.password}>
        <Input
          id={`${idPrefix}-password`}
          name="password"
          type="password"
          required={required}
          minLength={required || fields.password.length > 0 ? 8 : undefined}
          maxLength={255}
          autoComplete="new-password"
          value={fields.password}
          invalid={Boolean(errors.password)}
          onChange={(event) => onChange({ password: event.target.value })}
        />
      </Field>
      <Field id={`${idPrefix}-password-confirmation`} label={confirmLabel} required={required || fields.password.length > 0} error={errors.password_confirmation}>
        <Input
          id={`${idPrefix}-password-confirmation`}
          name="password_confirmation"
          type="password"
          required={required || fields.password.length > 0}
          minLength={required || fields.password.length > 0 ? 8 : undefined}
          maxLength={255}
          autoComplete="new-password"
          value={fields.password_confirmation}
          invalid={Boolean(errors.password_confirmation)}
          onChange={(event) => onChange({ password_confirmation: event.target.value })}
        />
      </Field>
    </>
  );
}
