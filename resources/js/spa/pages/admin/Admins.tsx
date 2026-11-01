import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { isAxiosError } from 'axios';
import { PencilIcon, PlusIcon, TrashIcon, UsersIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { FormModal } from '../../components/modal/FormModal';
import { Input } from '../../components/form/Input';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { FormFieldError, fieldA11y } from '../../components/form/FormFieldError';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { formatTelInputDisplay, type PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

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

/**
 * Admin accounts. Markup matches resources/views/filament/admin/pages/admins.blade.php
 * and the create / edit modal partials.
 */
export function AdminsPage() {
  const stylesReady = usePageStyles({
    page: ['css/filament/Admin/Pages/admins.css'],
    bundles: adminBundleStyles('Admins'),
  });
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
  const loading = !stylesReady || list.isPending;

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

  function submitCreate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (createAdmin.isPending || !event.currentTarget.reportValidity()) {
      return;
    }
    setCreateErrors({});
    createAdmin.mutate(createFields);
  }

  function submitEdit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (updateAdmin.isPending || !editId || !event.currentTarget.reportValidity()) {
      return;
    }
    setEditErrors({});
    updateAdmin.mutate({ id: editId, fields: editFields });
  }

  return (
    <PageFrame>
      <div className="admins-page">
        <AdminPageHeader
          title="Admins - react"
          subtitle="Create and manage administrator accounts."
          actions={
            <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => setCreateOpen(true)}>
              <PlusIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
              <span className="pcd-btn__label">Create admin</span>
            </button>
          }
        />

        <section className="admins-page__table-section" aria-label="Administrator accounts">
          <div className={loading ? 'admins-page__table-container tl-loading-section-anchor tl-loading-section-anchor--min' : 'admins-page__table-container'}>
            <SectionOverlay show={loading} message="Loading admins…" />
            <TableOverlay show={!loading && list.isFetching} />
            <div className="admins-page__table-scroller">
              <table className="admins-page__table">
                <thead>
                  <tr>
                    <th className="admins-page__col-name">Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Created</th>
                    <th className="admins-page__actions-col">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {!loading && rows.length === 0 && (
                    <tr>
                      <td colSpan={5}>
                        <EmptyState title="No admin accounts yet" description="Admin accounts will appear here once created." icon={UsersIcon} size="compact" />
                      </td>
                    </tr>
                  )}
                  {rows.map((row) => (
                    <tr key={row.id}>
                      <td className="admins-page__col-name">
                        <div className="admins-page__name">
                          <span className="admins-page__avatar" aria-hidden="true">
                            {row.initials}
                          </span>
                          <div className="admins-page__name-meta">
                            <p className="admins-page__name-title">{row.name}</p>
                          </div>
                        </div>
                      </td>
                      <td>{row.email}</td>
                      <td>
                        <span className="admins-page__phone">{row.phone_display}</span>
                      </td>
                      <td>{row.created_at}</td>
                      <td className="admins-page__actions-col">
                        <div className="admins-page__row-actions" role="group" aria-label={`Actions for ${row.name}`}>
                          <button type="button" className="pcd-icon-btn pcd-icon-btn--edit" onClick={() => openEdit(row)} aria-label={`Edit ${row.name}`}>
                            <PencilIcon className="pcd-icon size-4" aria-hidden="true" />
                          </button>
                          <button
                            type="button"
                            className="pcd-icon-btn pcd-icon-btn--danger"
                            disabled
                            aria-disabled="true"
                            title="Delete is not available yet"
                            aria-label={`Delete ${row.name} (not available yet)`}
                          >
                            <TrashIcon className="pcd-icon size-4" aria-hidden="true" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </section>

        {meta && (
          <section className="admins-page__pagination" aria-label="Pagination">
            <PaginationFooter
              total={meta.total}
              perPage={meta.per_page}
              currentPage={meta.current_page}
              hasMore={meta.current_page < meta.last_page}
              hasPrev={meta.current_page > 1}
              onNext={() => goToPage(meta.current_page + 1)}
              onPrev={() => goToPage(meta.current_page - 1)}
              label="admins"
              busy={list.isFetching}
            />
          </section>
        )}

        <FormModal title="Create admin" subtitle="Add a new administrator account. They can sign in immediately with this password." dialogId="create-admin-modal" open={createOpen} locked={createAdmin.isPending} onClose={closeCreate}>
          <form onSubmit={submitCreate}>
            <fieldset className="tm-form-body" disabled={createAdmin.isPending}>
              <NameFields idPrefix="ca" fields={createFields} errors={createErrors} onChange={(patch) => setCreateFields((current) => ({ ...current, ...patch }))} />
              <section className="tm-section">
                <h3 className="tm-section__title">Account credentials</h3>
                <div className="tm-grid">
                  <div className="tm-field">
                    <label htmlFor="ca-email" className="tm-label">
                      Email <span className="tm-required">*</span>
                    </label>
                    <Input id="ca-email" name="email" type="email" placeholder="admin@clinic.com" required maxLength={255} autoComplete="off" value={createFields.email} invalid={Boolean(createErrors.email)} onChange={(event) => setCreateFields((current) => ({ ...current, email: event.target.value }))} {...fieldA11y('email', createErrors.email)} />
                    <FormFieldError field="email" error={createErrors.email} />
                  </div>
                  <div className="tm-field">
                    <label htmlFor="ca-phone" className="tm-label">
                      Phone <span className="tm-required">*</span>
                      <span className="tm-hint">E.164, e.g. +96170123456</span>
                    </label>
                    <PhoneCountryInput id="ca-phone" name="phone" options={countries} value={createFields.phone} blurSync className={createErrors.phone ? 'tm-input is-invalid' : 'tm-input'} errorKey="phone" error={createErrors.phone} onChange={(phone) => setCreateFields((current) => ({ ...current, phone }))} />
                    <FormFieldError field="phone" error={createErrors.phone} />
                  </div>
                  <PasswordFields idPrefix="ca" fields={createFields} errors={createErrors} required onChange={(patch) => setCreateFields((current) => ({ ...current, ...patch }))} />
                </div>
              </section>
            </fieldset>
            <div className="tm-footer">
              <button type="button" className="tm-btn tm-btn--cancel" disabled={createAdmin.isPending} onClick={closeCreate}>
                Cancel
              </button>
              <button type="submit" className="tm-btn tm-btn--primary" disabled={createAdmin.isPending}>
                <BusyButton busy={createAdmin.isPending} idleLabel="Create admin" busyLabel="Creating…" />
              </button>
            </div>
          </form>
        </FormModal>

        <FormModal title="Edit admin" subtitle="Update this administrator’s name and contact details." dialogId="edit-admin-modal" open={editOpen} locked={updateAdmin.isPending} onClose={closeEdit}>
          <form onSubmit={submitEdit}>
            <fieldset className="tm-form-body" disabled={updateAdmin.isPending}>
              <NameFields idPrefix="ea" fields={editFields} errors={editErrors} onChange={(patch) => setEditFields((current) => ({ ...current, ...patch }))} />
              <section className="tm-section">
                <h3 className="tm-section__title">Account credentials</h3>
                <div className="tm-grid">
                  <div className="tm-field">
                    <label htmlFor="ea-email" className="tm-label">
                      Email <span className="tm-required">*</span>
                    </label>
                    <Input id="ea-email" name="email" type="email" required maxLength={255} autoComplete="off" value={editFields.email} invalid={Boolean(editErrors.email)} onChange={(event) => setEditFields((current) => ({ ...current, email: event.target.value }))} {...fieldA11y('edit-email', editErrors.email)} />
                    <FormFieldError field="edit-email" error={editErrors.email} />
                  </div>
                  <div className="tm-field">
                    <label htmlFor="ea-phone" className="tm-label">
                      Phone <span className="tm-required">*</span>
                      <span className="tm-hint">E.164, e.g. +96170123456</span>
                    </label>
                    <Input
                      id="ea-phone"
                      name="phone"
                      type="tel"
                      required
                      autoComplete="tel"
                      value={formatTelInputDisplay(editFields.phone)}
                      invalid={Boolean(editErrors.phone)}
                      onChange={(event) => setEditFields((current) => ({ ...current, phone: event.target.value.replace(/\s+/g, '') }))}
                      {...fieldA11y('edit-phone', editErrors.phone)}
                    />
                    <FormFieldError field="edit-phone" error={editErrors.phone} />
                  </div>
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
              </section>
            </fieldset>
            <div className="tm-footer">
              <button type="button" className="tm-btn tm-btn--cancel" disabled={updateAdmin.isPending} onClick={closeEdit}>
                Cancel
              </button>
              <button type="submit" className="tm-btn tm-btn--primary" disabled={updateAdmin.isPending}>
                <BusyButton busy={updateAdmin.isPending} idleLabel="Save changes" busyLabel="Saving…" />
              </button>
            </div>
          </form>
        </FormModal>
      </div>
    </PageFrame>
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
    <section className="tm-section">
      <h3 className="tm-section__title">Personal information</h3>
      <div className="tm-grid">
        <div className="tm-field">
          <label htmlFor={`${idPrefix}-first-name`} className="tm-label">
            First name <span className="tm-required">*</span>
          </label>
          <Input
            id={`${idPrefix}-first-name`}
            name="first_name"
            type="text"
            placeholder="Jane"
            required
            minLength={1}
            maxLength={100}
            autoComplete="given-name"
            value={fields.first_name}
            invalid={Boolean(errors.first_name)}
            onChange={(event) => onChange({ first_name: event.target.value })}
            onBlur={(event) => blurName('first_name', event.target.value)}
            {...fieldA11y(`${idPrefix}-first-name`, errors.first_name)}
          />
          <FormFieldError field={`${idPrefix}-first-name`} error={errors.first_name} />
        </div>
        <div className="tm-field">
          <label htmlFor={`${idPrefix}-last-name`} className="tm-label">
            Last name <span className="tm-required">*</span>
          </label>
          <Input
            id={`${idPrefix}-last-name`}
            name="last_name"
            type="text"
            placeholder="Doe"
            required
            minLength={1}
            maxLength={100}
            autoComplete="family-name"
            value={fields.last_name}
            invalid={Boolean(errors.last_name)}
            onChange={(event) => onChange({ last_name: event.target.value })}
            onBlur={(event) => blurName('last_name', event.target.value)}
            {...fieldA11y(`${idPrefix}-last-name`, errors.last_name)}
          />
          <FormFieldError field={`${idPrefix}-last-name`} error={errors.last_name} />
        </div>
        <div className="tm-field tm-field--full">
          <label htmlFor={`${idPrefix}-middle-name`} className="tm-label">
            Middle name
            <span className="tm-hint">Optional</span>
          </label>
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
            {...fieldA11y(`${idPrefix}-middle-name`, errors.middle_name)}
          />
          <FormFieldError field={`${idPrefix}-middle-name`} error={errors.middle_name} />
        </div>
      </div>
    </section>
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
      <div className="tm-field">
        <label htmlFor={`${idPrefix}-password`} className="tm-label">
          {passwordLabel} {required && <span className="tm-required">*</span>}
          <span className="tm-hint">{passwordHint}</span>
        </label>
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
          {...fieldA11y(`${idPrefix}-password`, errors.password)}
        />
        <FormFieldError field={`${idPrefix}-password`} error={errors.password} />
      </div>
      <div className="tm-field">
        <label htmlFor={`${idPrefix}-password-confirmation`} className="tm-label">
          {confirmLabel} {required && <span className="tm-required">*</span>}
        </label>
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
          {...fieldA11y(`${idPrefix}-password-confirmation`, errors.password_confirmation)}
        />
        <FormFieldError field={`${idPrefix}-password-confirmation`} error={errors.password_confirmation} />
      </div>
    </>
  );
}
