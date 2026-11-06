import { ErrorState } from '@/components/common/ErrorState';
import { useSearchParams } from 'react-router-dom';
import { Icon, PencilIcon, PlusIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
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
import { useAdmins, useCreateAdmin, useUpdateAdmin, type AdminFields, type AdminRow } from '@/lib/api/admin/admins';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { formatTelInputDisplay } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

type Fields = AdminFields;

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

export function AdminsPage() {
  usePageMeta({ title: t('admin.admins.admins'), breadcrumbs: [{ url: null, label: t('admin.admins.admins') }] });

  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') || '1') || 1);

  const list = useAdmins(page);
  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const countries = list.data?.phone_countries ?? [];

  const goToPage = (next: number) => {
    const value = Math.max(1, next);
    setParams(value <= 1 ? {} : { page: String(value) });
  };

  const create = useFormModal(useCreateAdmin(), {
    empty: emptyFields,
    variables: (fields) => fields,
    // A new admin is listed first.
    onSaved: () => goToPage(1),
  });
  const edit = useFormModal(useUpdateAdmin(), {
    empty: emptyFields,
    variables: (fields, admin: AdminRow | null) => ({ ...fields, id: admin?.id ?? '' }),
  });

  const openEdit = (row: AdminRow) => edit.openWith({
    first_name: row.first_name,
    middle_name: row.middle_name,
    last_name: row.last_name,
    email: row.email,
    phone: row.phone,
    password: '',
    password_confirmation: '',
  }, row);

  const columns: DataTableColumn<AdminRow>[] = [
    {
      key: 'name',
      header: t('admin.admins.name'),
      render: (row) => (
        <span className="flex items-center gap-3">
          <Avatar alt={row.name} fallback={row.initials} />
          <span>{row.name}</span>
        </span>
      ),
    },
    { key: 'email', header: t('admin.admins.email') },
    { key: 'phone_display', header: t('admin.admins.phone') },
    { key: 'created_at', header: t('admin.admins.created'), render: (row) => row.created_at ?? '—' },
    {
      key: 'actions',
      header: t('admin.admins.actions'),
      render: (row) => (
        <span className="flex items-center gap-2" role="group" aria-label={t('admin.admins.actions_for_name', { name: row.name })}>
          <Button type="button" variant="ghost" size="sm" iconOnly icon={<Icon icon={PencilIcon} />} onClick={() => openEdit(row)} aria-label={t('admin.admins.edit_name', { name: row.name })} />
          <Button type="button" variant="danger" size="sm" iconOnly icon={<Icon icon={Trash2Icon} />} disabled title={t('admin.admins.delete_is_not_available_yet')} aria-label={t('admin.admins.delete_name_not_available_yet', { name: row.name })} />
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.admins.admins')}
        subtitle={t('admin.admins.create_and_manage_administrator_accounts')}
        actions={
          <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{t('admin.admins.create_admin')}</Button>
        }
      />

      {list.isError && list.data === undefined ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          loading={list.isPending || list.isFetching}
          empty={<EmptyState title={t('admin.admins.no_admin_accounts_yet')} description={t('admin.admins.admin_accounts_will_appear_here_once_created')} icon={UsersIcon} size="compact" />}
        />
      )}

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
        subtitle={t('admin.admins.add_a_new_administrator_account_they_can_sign')}
        dialogId="create-staff-modal"
        busyLabel={t('admin.admins.creating')}
        submitLabel={t('admin.admins.create_admin')}
        {...create.modal}
      >
        <fieldset className="flex flex-col gap-4" disabled={create.pending}>
          <NameFields idPrefix="ca" fields={create.fields} errors={create.errors} onChange={create.set} />
          <SettingsSection title={t('admin.admins.account_credentials')}>
            <div className="grid gap-3 md:grid-cols-2">
              <Field id="ca-email" label={t('admin.admins.email')} required error={create.errors.email}>
                <Input id="ca-email" name="email" type="email" placeholder={t('admin.admins.admin_clinic_com')} required maxLength={255} autoComplete="off" value={create.fields.email} invalid={Boolean(create.errors.email)} onChange={(event) => create.set({ email: event.target.value })} />
              </Field>
              <Field id="ca-phone" label={t('admin.admins.phone')} required hint={t('admin.admins.e_164_e_g_96170123456')} error={create.errors.phone}>
                <PhoneCountryInput id="ca-phone" name="phone" options={countries} value={create.fields.phone} blurSync errorKey="phone" error={create.errors.phone} onChange={(phone) => create.set({ phone })} />
              </Field>
              <PasswordFields idPrefix="ca" fields={create.fields} errors={create.errors} required onChange={create.set} />
            </div>
          </SettingsSection>
        </fieldset>
      </FormModal>

      <FormModal
        title={t('admin.admins.edit_admin')}
        subtitle={t('admin.admins.update_this_administrator_s_name_and_contact_details')}
        dialogId="edit-staff-modal"
        busyLabel={t('admin.admins.saving')}
        submitLabel={t('admin.admins.save_changes')}
        {...edit.modal}
      >
        <fieldset className="flex flex-col gap-4" disabled={edit.pending}>
          <NameFields idPrefix="ea" fields={edit.fields} errors={edit.errors} onChange={edit.set} />
          <SettingsSection title={t('admin.admins.account_credentials')}>
            <div className="grid gap-3 md:grid-cols-2">
              <Field id="ea-email" label={t('admin.admins.email')} required error={edit.errors.email}>
                <Input id="ea-email" name="email" type="email" required maxLength={255} autoComplete="off" value={edit.fields.email} invalid={Boolean(edit.errors.email)} onChange={(event) => edit.set({ email: event.target.value })} />
              </Field>
              <Field id="ea-phone" label={t('admin.admins.phone')} required hint={t('admin.admins.e_164_e_g_96170123456')} error={edit.errors.phone}>
                <Input
                  id="ea-phone"
                  name="phone"
                  type="tel"
                  required
                  autoComplete="tel"
                  value={formatTelInputDisplay(edit.fields.phone)}
                  invalid={Boolean(edit.errors.phone)}
                  onChange={(event) => edit.set({ phone: event.target.value.replace(/\s+/g, '') })}
                />
              </Field>
              <PasswordFields
                idPrefix="ea"
                fields={edit.fields}
                errors={edit.errors}
                onChange={edit.set}
                passwordLabel={t('admin.admins.new_password')}
                passwordHint={t('admin.admins.leave_blank_to_keep_the_current_password')}
                confirmLabel={t('admin.admins.confirm_new_password')}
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
        <Field id={`${idPrefix}-middle-name`} label={t('admin.admins.middle_name')} hint={t('admin.admins.optional')} error={errors.middle_name}>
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
  passwordLabel = t('admin.admins.password'),
  passwordHint = t('admin.admins.at_least_8_characters'),
  confirmLabel = t('admin.admins.confirm_password'),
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
