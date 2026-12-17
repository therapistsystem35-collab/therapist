import { useTableView } from './useTableView';
import { useSearchParams } from 'react-router-dom';
import { Icon, PencilIcon, PlusIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
import { Avatar } from '@/components/common/Avatar';
import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { FormModal } from '@/components/common/modal/FormModal';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FormSection } from '@/components/common/FormSection';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { PasswordInput } from '@/components/common/PasswordInput';
import { RowActions } from '@/components/common/RowActions';
import { useAdmins, useCreateAdmin, useUpdateAdmin, type AdminFields, type AdminRow } from '@/lib/api/admin/admins';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { formatTelInputDisplay } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { Ltr } from '@/components/common/Ltr';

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

  const actionsFor = (row: AdminRow) => (
    <span className="flex items-center justify-end gap-1">
      <Button
        type="button"
        variant="secondary"
        size="sm"
        hitArea="sm"
        icon={<Icon icon={PencilIcon} />}
        aria-label={`${t('admin.admins.edit')}: ${row.name}`}
        onClick={() => openEdit(row)}
      >
        {t('admin.admins.edit')}
      </Button>
      <RowActions
        appearance="admin"
        label={row.name}
        items={[{ label: t('admin.admins.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', disabled: true, title: t('admin.admins.delete_is_not_available_yet') }]}
      />
    </span>
  );

  const columns: DataTableColumn<AdminRow>[] = [
    { key: 'name', primary: true, header: t('admin.admins.name'), render: (row) => <IdentityCell name={row.name} initials={row.initials} /> },
    { key: 'email', header: t('admin.admins.email'), render: (row) => <Ltr>{row.email}</Ltr> },
    { key: 'phone_display', header: t('admin.admins.phone'), render: (row) => <Ltr>{row.phone_display}</Ltr> },
    { key: 'created_at', header: t('admin.admins.created'), render: (row) => row.created_at ?? '—' },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.admins.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('Admins', columns);

  return (
    <Page>
      <PageHeader
        title={t('admin.admins.admins')}
        subtitle={t('admin.admins.create_and_manage_administrator_accounts')}
        actions={
          <>
            {tableView.control}
            <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{t('admin.admins.create_admin')}</Button>
          </>
        }
      />

      <DataTable
        appearance="admin"
        columns={tableView.columns} density={tableView.density}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobile={(row) => (
          <ListRow
            leading={<Avatar fallback={row.initials} seed={row.initials} size="sm" />}
            title={row.name}
            meta={<span className="grid gap-0.5">{row.email !== '' ? <Ltr>{row.email}</Ltr> : null}{row.phone_display !== '' ? <Ltr>{row.phone_display}</Ltr> : null}<span>{t('admin.admins.created')}: {row.created_at ?? '—'}</span></span>}
            actions={actionsFor(row)}
          />
        )}
        pagination={meta && rows.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => goToPage(meta.current_page - 1), onNext: () => goToPage(meta.current_page + 1), label: t('admin.admins.admins_2') } : undefined}
        empty={<EmptyState title={t('admin.admins.no_admin_accounts_yet')} description={t('admin.admins.admin_accounts_will_appear_here_once_created')} icon={UsersIcon} size="compact" />}
      />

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
          <FormSection title={t('admin.admins.account_credentials')} columns={2}>
              <Field id="ca-email" label={t('admin.admins.email')} required error={create.errors.email}>
                <Input id="ca-email" name="email" type="email" placeholder={t('admin.admins.email_placeholder')} required maxLength={255} autoComplete="off" value={create.fields.email} invalid={Boolean(create.errors.email)} onChange={(event) => create.set({ email: event.target.value })} />
              </Field>
              <Field id="ca-phone" label={t('admin.admins.phone')} required hint={t('admin.admins.e_164_e_g_96170123456')} error={create.errors.phone}>
                <PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id="ca-phone" name="phone" options={countries} value={create.fields.phone} blurSync errorKey="phone" error={create.errors.phone} onChange={(phone) => create.set({ phone })} />
              </Field>
              <PasswordFields idPrefix="ca" fields={create.fields} errors={create.errors} required onChange={create.set} />
          </FormSection>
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
          <FormSection title={t('admin.admins.account_credentials')} columns={2}>
              <Field id="ea-email" label={t('admin.admins.email')} required error={edit.errors.email}>
                <Input id="ea-email" name="email" type="email" required maxLength={255} autoComplete="off" placeholder={t('admin.admins.email_placeholder')} value={edit.fields.email} invalid={Boolean(edit.errors.email)} onChange={(event) => edit.set({ email: event.target.value })} />
              </Field>
              <Field id="ea-phone" label={t('admin.admins.phone')} required hint={t('admin.admins.e_164_e_g_96170123456')} error={edit.errors.phone}>
                <Input
                  placeholder={t('admin.admins.phone_placeholder')}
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
          </FormSection>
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
    <FormSection title={t('admin.admins.personal_information')} columns={2}>
        <Field id={`${idPrefix}-first-name`} label={t('admin.admins.first_name')} required error={errors.first_name}>
          <Input
            id={`${idPrefix}-first-name`}
            name="first_name"
            type="text"
            placeholder={t('admin.admins.first_name_placeholder')}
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
            placeholder={t('admin.admins.last_name_placeholder')}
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
            placeholder={t('admin.admins.middle_name_placeholder')}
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
    </FormSection>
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
        <PasswordInput
          id={`${idPrefix}-password`}
          name="password"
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
        <PasswordInput
          id={`${idPrefix}-password-confirmation`}
          name="password_confirmation"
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
