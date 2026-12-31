import { useTableView } from './useTableView';
import { useListState } from '@/lib/admin/listState';
import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { EyeOffIcon, Icon, PlusIcon, ReceiptTextIcon, SquarePenIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { Alert } from '@/components/common/Alert';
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
import { formatCount, formatDate, formatMoney } from '@/lib/admin/format';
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

/** The amount from the raw value, in the admin money format; the server's label stands in when the value is not a number. */
const amountOf = (row: Expense): string => (Number.isNaN(Number(row.amount)) ? row.amount_label : formatMoney(Number(row.amount)));

const blankExpense = (): ExpenseForm => ({ expense_category_id: '', payee: '', description: '', amount: '', paid_at: '' });

export function CompanyExpensesPage() {
  usePageMeta({ title: t('admin.company_expenses.company_expenses'), breadcrumbs: [{ url: null, label: t('admin.company_expenses.company_expenses') }] });
  const [category, setCategory] = useListState('category', 'all');
  const [preset, setPreset] = useListState('preset', 'all');
  const [dateFrom, setDateFrom] = useListState('dateFrom', '');
  const [dateTo, setDateTo] = useListState('dateTo', '');
  const [page, setPage] = useListState('page', 1);
  const [deleting, setDeleting] = useState<Expense | null>(null);
  const [categoriesOpen, setCategoriesOpen] = useState(false);
  const [categoryName, setCategoryName] = useState('');
  const [categoryEdit, setCategoryEdit] = useState<ExpenseCategory | null>(null);

  // A custom range only filters once it is complete and ordered; until then the list shows every period.
  const rangeIncomplete = preset === 'custom' && (dateFrom === '' || dateTo === '');
  const rangeInverted = preset === 'custom' && dateFrom !== '' && dateTo !== '' && dateFrom > dateTo;
  const rangeReady = preset !== 'custom' || (!rangeIncomplete && !rangeInverted);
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
      appearance="admin"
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
      primary: true,
      header: t('admin.company_expenses.payee'),
      render: (row) => <IdentityCell name={row.payee} subtitle={row.description_short} />,
    },
    { key: 'amount', header: t('admin.company_expenses.amount'), numeric: true, render: (row) => amountOf(row) },
    { key: 'paid', header: t('admin.company_expenses.paid'), render: (row) => formatDate(row.paid_at) },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.company_expenses.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('CompanyExpenses', columns);

  return (
    <Page>
      <PageHeader
        title={t('admin.company_expenses.company_expenses')}
        subtitle={t('admin.company_expenses.track_thera_link_operating_costs_hosting_subscriptions_contractors')}
        actions={(
          <>
            {tableView.control}
            <Button type="button" variant="ghost" icon={<Icon icon={TagIcon} />} onClick={() => setCategoriesOpen(true)}>{t('admin.company_expenses.categories')}</Button>
            <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{t('admin.company_expenses.record_expense')}</Button>
          </>
        )}
      />

      <div aria-live="polite">
        <Text tone="muted">{query.isPending ? '' : t((meta?.total ?? 0) === 1 ? 'admin.company_expenses.count_expense' : 'admin.company_expenses.count_expenses', { count: formatCount(meta?.total ?? 0) })}</Text>
      </div>

      <FilterBar
        appearance="admin"
        activeCount={(category !== 'all' ? 1 : 0) + (preset !== 'all' ? 1 : 0)}
        filters={
          <>
            <FilterSelect
              label={t('admin.company_expenses.category')}
              value={category}
              options={[{ value: 'all', label: t('admin.company_expenses.all_categories') }, ...activeCategories.map((item) => ({ value: item.id, label: item.name }))]}
              onChange={(value) => { setCategory(value); setPage(1); }}
            />
            <DateRangeFilter
              label={t('admin.company_expenses.date_range')}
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

      {rangeIncomplete ? (
        <Alert tone="warning" title={t('admin.company_expenses.incomplete_date_range')}>{t('admin.company_expenses.set_both_from_and_to_dates_then_click_apply_or_use_a_period_pill')}</Alert>
      ) : null}
      {rangeInverted ? <Alert tone="warning" title={t('admin.company_expenses.invalid_date_range')}>{t('admin.company_expenses.from_date_must_be_on_or_before_to_date')}</Alert> : null}

      <DataTable
        appearance="admin"
        columns={tableView.columns} density={tableView.density}
        rows={expenses}
        rowKey={(row) => row.id}
        loading={query.isPending}
        refetching={query.isFetching && !query.isPending}
        error={query.isError && query.data === undefined}
        onRetry={() => void query.refetch()}
        mobile={(row) => <ListRow title={row.payee} meta={`${row.category_name} · ${amountOf(row)} · ${formatDate(row.paid_at)}`} actions={actionsFor(row)} />}
        pagination={meta && expenses.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.company_expenses.expenses') } : undefined}
        empty={
          <EmptyState
            appearance="admin"
            size="compact"
            title={filtered ? t('admin.company_expenses.no_expenses_match_these_filters') : t('admin.company_expenses.no_expenses_yet')}
            description={filtered ? t('admin.company_expenses.try_a_different_category_or_date_range') : t('admin.company_expenses.record_your_first_operating_expense_to_start_tracking')}
            icon={ReceiptTextIcon}
            action={filtered ? undefined : (
              <Button type="button" variant="secondary" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{t('admin.company_expenses.record_expense')}</Button>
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
        <ExpenseFields idPrefix="create" showOptionalHint form={create.fields} categories={activeCategories} errors={create.errors} onChange={create.set} />
      </FormModal>

      <FormModal
        title={t('admin.company_expenses.edit_expense')}
        subtitle={t('admin.company_expenses.update_expense_details')}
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
        <Text>{t('admin.company_expenses.delete_expense_for')}<strong>{deleting?.payee}</strong>{t('admin.company_expenses.this_cannot_be_undone')}</Text>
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
            {createCategory.fieldErrors.name ? <Text>{createCategory.fieldErrors.name}</Text> : null}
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
                <Input type="text" maxLength={255} aria-label={t('admin.company_expenses.category_name')} value={categoryEdit.name} onChange={(event) => setCategoryEdit({ ...categoryEdit, name: event.target.value })} />
                <Checkbox label={t('admin.company_expenses.active')} checked={categoryEdit.is_active} onCheckedChange={(checked) => setCategoryEdit({ ...categoryEdit, is_active: checked })} />
                <Button type="button" variant="primary" disabled={updateCategory.isPending} onClick={() => saveCategory(categoryEdit)}>{t('admin.company_expenses.save')}</Button>
              </div>
              {updateCategory.fieldErrors.name ? <Text>{updateCategory.fieldErrors.name}</Text> : null}
            </div>
          ) : null}
        </div>
      </FormModal>
    </Page>
  );
}

function ExpenseFields({ idPrefix, showOptionalHint = false, form, categories, errors, onChange }: {
  idPrefix: string;
  showOptionalHint?: boolean;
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
      <Field id={`${idPrefix}-cexp-description`} full label={t('admin.company_expenses.description')} hint={showOptionalHint ? t('admin.company_expenses.optional') : undefined} error={errors.description}>
        <Textarea id={`${idPrefix}-cexp-description`} rows={3} maxLength={5000} invalid={Boolean(errors.description)} placeholder={t('admin.company_expenses.invoice_notes_plan_tier_billing_period')} value={form.description} onChange={(event) => onChange({ description: event.target.value })} />
      </Field>
    </FormSection>
  );
}
