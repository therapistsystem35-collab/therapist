import { useState } from 'react';
import { EyeOffIcon, Icon, PlusIcon, ReceiptTextIcon, SquarePenIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { List, ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { DateRangeFilter } from '@/components/common/DateRangeFilter';
import { FilterBar } from '@/components/common/FilterBar';
import { FormSection } from '@/components/common/FormSection';
import { IdentityCell } from '@/components/common/IdentityCell';
import { RowActions } from '@/components/common/RowActions';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import {
  useCompanyExpenses,
  useCreateExpense,
  useCreateExpenseCategory,
  useDeactivateExpenseCategory,
  useDeleteExpense,
  useUpdateExpense,
  useUpdateExpenseCategory,
  type Expense,
  type ExpenseCategory,
  type ExpenseFields as ExpenseForm,
} from '../../lib/api/admin/companyExpenses';
import type { FieldErrors } from '../../lib/api/mutation';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

const blankExpense = (): ExpenseForm => ({ expense_category_id: '', payee: '', description: '', amount: '', paid_at: '' });

export function CompanyExpensesPage() {
  usePageMeta({ title: t('admin.company_expenses.company_expenses'), breadcrumbs: [{ url: null, label: t('admin.company_expenses.company_expenses') }] });
  const [category, setCategory] = useState('all');
  const [preset, setPreset] = useState('all');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [page, setPage] = useState(1);
  const [deleting, setDeleting] = useState<Expense | null>(null);
  const [categoriesOpen, setCategoriesOpen] = useState(false);
  const [categoryName, setCategoryName] = useState('');
  const [categoryEdit, setCategoryEdit] = useState<ExpenseCategory | null>(null);

  // A custom range only filters once it is complete; until then the list stays as it was.
  const rangeReady = preset !== 'custom' || (dateFrom !== '' && dateTo !== '');
  const query = useCompanyExpenses({ category, preset: rangeReady ? preset : 'all', dateFrom, dateTo, page });
  const categories = query.data?.data.categories ?? [];
  const activeCategories = categories.filter((category) => category.is_active);
  const expenses = query.data?.data.expenses ?? [];
  const meta = query.data?.meta;
  const filtered = query.data?.data.filters.has_active_filters ?? (category !== 'all' || preset !== 'all');

  const create = useFormModal(useCreateExpense(), {
    empty: blankExpense,
    variables: (fields) => fields,
    onSaved: () => setPage(1),
  });
  const edit = useFormModal(useUpdateExpense(), {
    empty: blankExpense,
    variables: (fields, expense: Expense | null) => ({ ...fields, id: expense?.id ?? '' }),
  });
  const removeExpense = useDeleteExpense();
  const createCategory = useCreateExpenseCategory();
  const updateCategory = useUpdateExpenseCategory();
  const deactivateCategory = useDeactivateExpenseCategory();

  const saveCategory = (category: ExpenseCategory) => updateCategory.mutate(category, { onSuccess: () => setCategoryEdit(null) });

  // Every filter applies at once, and a new filter starts again at page one.
  const selectPreset = (value: string) => {
    setPreset(value);
    if (value !== 'custom') {
      setDateFrom('');
      setDateTo('');
      setPage(1);
    }
  };
  const clear = () => {
    setCategory('all');
    setPreset('all');
    setDateFrom('');
    setDateTo('');
    setPage(1);
  };

  const editCategories = (expense: Expense) => {
    const options = activeCategories.filter((category) => category.id !== expense.category_id);
    const current = categories.find((category) => category.id === expense.category_id);
    return current ? [current, ...options] : activeCategories;
  };

  const openEdit = (row: Expense) => edit.openWith({
    expense_category_id: row.category_id,
    payee: row.payee,
    description: row.description ?? '',
    amount: row.amount,
    paid_at: row.paid_at,
  }, row);

  const actionsFor = (row: Expense) => (
    <RowActions
      label={row.payee}
      primary={{ label: t('admin.company_expenses.edit'), icon: <Icon icon={SquarePenIcon} />, onSelect: () => openEdit(row) }}
      items={[{ label: t('admin.company_expenses.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setDeleting(row) }]}
    />
  );

  const columns: DataTableColumn<Expense>[] = [
    {
      key: 'category',
      header: t('admin.company_expenses.category'),
      render: (row) => <Badge tone="neutral">{row.category_name}</Badge>,
    },
    {
      key: 'payee',
      header: t('admin.company_expenses.payee'),
      render: (row) => <IdentityCell name={row.payee} subtitle={row.description_short} />,
    },
    { key: 'amount', header: t('admin.company_expenses.amount'), render: (row) => row.amount_label },
    { key: 'paid', header: t('admin.company_expenses.paid'), render: (row) => row.paid_at_label },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.company_expenses.actions')}</span>,
      align: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.company_expenses.company_expenses')}
        subtitle={t('admin.company_expenses.track_thera_link_operating_costs_hosting_subscriptions_contractors')}
        actions={(
          <>
            <Button type="button" variant="ghost" icon={<Icon icon={TagIcon} />} onClick={() => setCategoriesOpen(true)}>{t('admin.company_expenses.categories')}</Button>
            <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{t('admin.company_expenses.record_expense')}</Button>
          </>
        )}
      />

      <SummaryStrip label={t('admin.company_expenses.expenses')} loading={query.isPending} items={[{ label: t('admin.company_expenses.expenses'), value: (meta?.total ?? 0).toLocaleString('en-US') }]} />

      <FilterBar
        filters={
          <>
            <FilterSelect
              label={t('admin.company_expenses.category')}
              value={category}
              options={[{ value: 'all', label: t('admin.company_expenses.all_categories') }, ...activeCategories.map((item) => ({ value: item.id, label: item.name }))]}
              onChange={(value) => { setCategory(value); setPage(1); }}
            />
            <DateRangeFilter
              value={preset}
              options={[
                { value: 'all', label: t('admin.company_expenses.all_time') },
                { value: 'last_7', label: t('admin.company_expenses.last_7_days') },
                { value: 'last_30', label: t('admin.company_expenses.last_30_days') },
                { value: 'last_90', label: t('admin.company_expenses.last_90_days') },
                { value: 'custom', label: t('admin.company_expenses.custom_range') },
              ]}
              onChange={selectPreset}
              range={{ from: dateFrom, to: dateTo }}
              onRange={(range) => { setDateFrom(range.from); setDateTo(range.to); setPage(1); }}
              onClear={() => selectPreset('all')}
            />
          </>
        }
        active={category !== 'all' || preset !== 'all'}
        onClear={clear}
        busy={query.isFetching}
      />

      <DataTable
        columns={columns}
        rows={expenses}
        rowKey={(row) => row.id}
        loading={query.isPending}
        refetching={query.isFetching && !query.isPending}
        error={query.isError && query.data === undefined}
        onRetry={() => void query.refetch()}
        mobile={(row) => <ListRow title={row.payee} meta={`${row.category_name} · ${row.amount_label} · ${row.paid_at_label}`} actions={actionsFor(row)} />}
        pagination={meta && expenses.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.company_expenses.expenses') } : undefined}
        empty={
          <EmptyState
            title={filtered ? t('admin.company_expenses.no_expenses_match_these_filters') : t('admin.company_expenses.no_expenses_yet')}
            description={filtered ? t('admin.company_expenses.try_a_different_category_or_date_range') : t('admin.company_expenses.record_your_first_operating_expense_to_start_tracking')}
            icon={ReceiptTextIcon}
            action={filtered ? undefined : (
              <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{t('admin.company_expenses.record_expense')}</Button>
            )}
          />
        }
      />

      <FormModal
        title={t('admin.company_expenses.record_expense')}
        subtitle={t('admin.company_expenses.log_a_company_operating_expense')}
        dialogId="create-company-expense-modal"
        busyLabel={t('admin.company_expenses.saving')}
        submitLabel={t('admin.company_expenses.record_expense')}
        {...create.modal}
      >
        <ExpenseFields idPrefix="create" form={create.fields} categories={activeCategories} errors={create.errors} onChange={create.set} />
      </FormModal>

      <FormModal
        title={t('admin.company_expenses.edit_expense')}
        subtitle={t('admin.company_expenses.update_this_operating_expense')}
        dialogId="edit-company-expense-modal"
        busyLabel={t('admin.company_expenses.saving')}
        submitLabel={t('admin.company_expenses.save_changes')}
        {...edit.modal}
      >
        <ExpenseFields idPrefix="edit" form={edit.fields} categories={edit.target ? editCategories(edit.target) : activeCategories} errors={edit.errors} onChange={edit.set} />
      </FormModal>

      <ConfirmModal
        title={t('admin.company_expenses.delete_expense')}
        dialogId="delete-company-expense-modal"
        open={deleting !== null}
        locked={removeExpense.isPending}
        onClose={() => { if (!removeExpense.isPending) setDeleting(null); }}
        onConfirm={() => deleting && removeExpense.mutate(deleting.id, { onSuccess: () => setDeleting(null) })}
        confirmLabel={t('admin.company_expenses.delete')}
        busy={removeExpense.isPending}
        busyLabel={t('admin.company_expenses.deleting')}
        confirmDisabled={removeExpense.isPending}
        variant="alert"
      >
        <p>{t('admin.company_expenses.delete_expense_for')}<strong>{deleting?.payee}</strong>{t('admin.company_expenses.this_cannot_be_undone')}</p>
      </ConfirmModal>

      <FormModal
        title={t('admin.company_expenses.manage_categories')}
        subtitle={t('admin.company_expenses.add_or_deactivate_expense_categories_used_in_the')}
        dialogId="manage-expense-categories-modal"
        open={categoriesOpen}
        locked={createCategory.isPending || updateCategory.isPending}
        cancelLabel={t('admin.company_expenses.close')}
        onClose={() => {
          if (createCategory.isPending || updateCategory.isPending) return;
          setCategoriesOpen(false);
          setCategoryName('');
          setCategoryEdit(null);
          createCategory.reset();
          updateCategory.reset();
        }}
      >
        <div className="flex flex-col gap-4">
          <div className="flex flex-col gap-2">
            <h3>{t('admin.company_expenses.add_category')}</h3>
            <div className="flex flex-wrap items-center gap-2">
              <Input type="text" value={categoryName} maxLength={255} aria-label={t('admin.company_expenses.new_category_name')} placeholder={t('admin.company_expenses.new_category_name')} onChange={(event) => setCategoryName(event.target.value)} />
              <Button variant="primary" type="button" disabled={createCategory.isPending} onClick={() => createCategory.mutate(categoryName, { onSuccess: () => setCategoryName('') })} busy={createCategory.isPending} busyLabel={t('admin.company_expenses.adding')}>{t('admin.company_expenses.add')}</Button>
            </div>
            {createCategory.fieldErrors.name ? <p>{createCategory.fieldErrors.name}</p> : null}
          </div>

          <div className="flex flex-col gap-2">
            <h3>{t('admin.company_expenses.existing_categories')}</h3>
            <List>
              {categories.map((category) => (
                <ListRow
                  key={category.id}
                  title={category.name}
                  meta={!category.is_active ? <Badge tone="neutral">{t('admin.company_expenses.inactive')}</Badge> : undefined}
                  trailing={
                    category.is_active ? (
                      <span className="flex items-center gap-2">
                        <Button type="button" variant="ghost" size="sm" aria-label={t('admin.company_expenses.edit_name', { name: category.name })} icon={<Icon icon={SquarePenIcon} />} onClick={() => setCategoryEdit({ id: category.id, name: category.name, is_active: true })} />
                        <Button type="button" variant="danger" size="sm" aria-label={t('admin.company_expenses.deactivate_name', { name: category.name })} icon={<Icon icon={EyeOffIcon} />} onClick={() => deactivateCategory.mutate(category.id)} />
                      </span>
                    ) : (
                      <Button type="button" variant="ghost" size="sm" onClick={() => saveCategory({ id: category.id, name: category.name, is_active: true })}>{t('admin.company_expenses.reactivate')}</Button>
                    )
                  }
                />
              ))}
            </List>
          </div>

          {categoryEdit ? (
            <div className="flex flex-col gap-2">
              <h4>{t('admin.company_expenses.edit_category')}</h4>
              <div className="flex flex-wrap items-center gap-2">
                <Input type="text" maxLength={255} aria-label={t('admin.company_expenses.category_name')} placeholder={t('admin.company_expenses.category_name')} value={categoryEdit.name} onChange={(event) => setCategoryEdit({ ...categoryEdit, name: event.target.value })} />
                <Checkbox label={t('admin.company_expenses.active')} checked={categoryEdit.is_active} onCheckedChange={(checked) => setCategoryEdit({ ...categoryEdit, is_active: checked })} />
                <Button type="button" variant="primary" disabled={updateCategory.isPending} onClick={() => saveCategory(categoryEdit)}>{t('admin.company_expenses.save')}</Button>
              </div>
              {updateCategory.fieldErrors.name ? <p>{updateCategory.fieldErrors.name}</p> : null}
            </div>
          ) : null}
        </div>
      </FormModal>
    </Page>
  );
}

function ExpenseFields({ idPrefix, form, categories, errors, onChange }: {
  idPrefix: string;
  form: ExpenseForm;
  categories: ExpenseCategory[];
  errors: FieldErrors;
  onChange: (patch: Partial<ExpenseForm>) => void;
}) {
  return (
    <FormSection title={t('admin.company_expenses.expense_details')} columns={2}>
        <Field id={`${idPrefix}-cexp-category`} label={t('admin.company_expenses.category')} required error={errors.expense_category_id}>
          <Select id={`${idPrefix}-cexp-category`} invalid={Boolean(errors.expense_category_id)} required value={form.expense_category_id} onChange={(event) => onChange({ expense_category_id: event.target.value })}>
            <option value="">{t('admin.company_expenses.select')}</option>
            {categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
          </Select>
        </Field>
        <Field id={`${idPrefix}-cexp-payee`} label={t('admin.company_expenses.payee')} required error={errors.payee}>
          <Input id={`${idPrefix}-cexp-payee`} type="text" required maxLength={255} invalid={Boolean(errors.payee)} placeholder={t('admin.company_expenses.cloudflare_twilio_freelancer')} value={form.payee} onChange={(event) => onChange({ payee: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-cexp-amount`} label={t('admin.company_expenses.amount_usd')} required error={errors.amount}>
          <Input id={`${idPrefix}-cexp-amount`} type="number" required step="0.01" min="0.01" invalid={Boolean(errors.amount)} placeholder={t('admin.company_expenses.amount_placeholder')} value={form.amount} onChange={(event) => onChange({ amount: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-cexp-paid`} label={t('admin.company_expenses.paid_date')} required error={errors.paid_at}>
          <DatePicker id={`${idPrefix}-cexp-paid`} required invalid={Boolean(errors.paid_at)} value={form.paid_at} onChange={(value) => onChange({ paid_at: value })} />
        </Field>
      <Field id={`${idPrefix}-cexp-description`} full label={t('admin.company_expenses.description')} hint={t('admin.company_expenses.optional')} error={errors.description}>
        <Textarea id={`${idPrefix}-cexp-description`} rows={3} maxLength={5000} invalid={Boolean(errors.description)} placeholder={t('admin.company_expenses.invoice_notes_plan_tier_billing_period')} value={form.description} onChange={(event) => onChange({ description: event.target.value })} />
      </Field>
    </FormSection>
  );
}
