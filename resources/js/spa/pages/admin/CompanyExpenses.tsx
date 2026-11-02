import { useState } from 'react';
import { EyeSlashIcon, PencilSquareIcon, PlusIcon, ReceiptPercentIcon, TagIcon, TrashIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { Checkbox } from '../../components/form/Checkbox';
import { Field } from '../../components/form/Field';
import { FilterSelect } from '../../components/form/FilterSelect';
import { Input } from '../../components/form/Input';
import { Select } from '../../components/form/Select';
import { Textarea } from '../../components/form/Textarea';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { DataTable, type DataTableColumn } from '../../components/ui/DataTable';
import { EmptyState } from '../../components/ui/EmptyState';
import { List, ListRow } from '../../components/ui/List';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { Pagination } from '../../components/ui/Pagination';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { customDateRangeCopy, customDateRangeIssue } from '../../lib/dates/customDateRange';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';

type Category = { id: string; name: string; is_active: boolean };
type Expense = {
  id: string;
  category_id: string;
  category_name: string;
  payee: string;
  description: string | null;
  description_short: string | null;
  amount: string;
  amount_label: string;
  paid_at: string;
  paid_at_label: string;
};
type Filters = { category: string; preset: string; dateFrom: string; dateTo: string };
type ExpenseForm = { expense_category_id: string; payee: string; description: string; amount: string; paid_at: string };
type Payload = {
  data: {
    expenses: Expense[];
    categories: Category[];
    filters: { category: string; preset: string; date_from: string; date_to: string; has_active_filters: boolean };
  };
  meta: { current_page: number; last_page: number; per_page: number; total: number };
};

const blankFilters: Filters = { category: 'all', preset: 'all', dateFrom: '', dateTo: '' };
const blankExpense = (): ExpenseForm => ({ expense_category_id: '', payee: '', description: '', amount: '', paid_at: '' });

function firstError(error: unknown, key: string): string {
  if (!isAxiosError(error)) return '';
  const value = error.response?.data?.errors?.[key];
  return Array.isArray(value) ? String(value[0]) : '';
}

function messageOf(error: unknown, fallback: string): string {
  if (!isAxiosError(error)) return fallback;
  const data = error.response?.data;
  const first = data?.errors ? Object.values(data.errors).flat()[0] : null;
  return typeof first === 'string' ? first : typeof data?.message === 'string' ? data.message : fallback;
}

export function CompanyExpensesPage() {
  usePageMeta({ title: 'Company Expenses', breadcrumbs: [{ url: null, label: 'Company Expenses' }] });
  const queryClient = useQueryClient();
  const [draft, setDraft] = useState<Filters>(blankFilters);
  const [applied, setApplied] = useState<Filters>(blankFilters);
  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [createForm, setCreateForm] = useState<ExpenseForm>(blankExpense);
  const [editing, setEditing] = useState<Expense | null>(null);
  const [editForm, setEditForm] = useState<ExpenseForm>(blankExpense);
  const [deleting, setDeleting] = useState<Expense | null>(null);
  const [categoriesOpen, setCategoriesOpen] = useState(false);
  const [categoryName, setCategoryName] = useState('');
  const [categoryEdit, setCategoryEdit] = useState<{ id: string; name: string; is_active: boolean } | null>(null);

  const query = useQuery({
    queryKey: queryKeys.admin.companyExpenses({ ...applied, page }),
    queryFn: async () => (await api.get<Payload>('/admin/company-expenses', {
      params: {
        category: applied.category,
        preset: applied.preset,
        date_from: applied.dateFrom,
        date_to: applied.dateTo,
        page,
      },
    })).data,
  });

  const refresh = () => queryClient.invalidateQueries({ queryKey: queryKeys.admin.companyExpenses({ ...blankFilters, page: 1 }).slice(0, 2) });
  const categories = query.data?.data.categories ?? [];
  const activeCategories = categories.filter((category) => category.is_active);
  const expenses = query.data?.data.expenses ?? [];
  const meta = query.data?.meta;
  const filtered = query.data?.data.filters.has_active_filters ?? (applied.category !== 'all' || applied.preset !== 'all');

  const createExpense = useMutation({
    mutationFn: async () => (await api.post('/admin/company-expenses', createForm)).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Expense recorded', status: 'success' });
      setCreateOpen(false);
      setCreateForm(blankExpense());
      setPage(1);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not record expense', body: messageOf(error, 'Check the form and try again.'), status: 'danger' }),
  });

  const updateExpense = useMutation({
    mutationFn: async () => (await api.put(`/admin/company-expenses/${editing?.id}`, editForm)).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Expense updated', status: 'success' });
      setEditing(null);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not update expense', body: messageOf(error, 'Check the form and try again.'), status: 'danger' }),
  });

  const removeExpense = useMutation({
    mutationFn: async (id: string) => (await api.delete(`/admin/company-expenses/${id}`)).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Expense deleted', status: 'success' });
      setDeleting(null);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not delete expense', body: messageOf(error, 'An unexpected error occurred. Please try again.'), status: 'danger' }),
  });

  const createCategory = useMutation({
    mutationFn: async () => (await api.post('/admin/company-expenses/categories', { name: categoryName })).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Category created', status: 'success' });
      setCategoryName('');
      refresh();
    },
    onError: (error) => toast({ title: 'Could not create category', body: messageOf(error, 'Category name is required.'), status: 'danger' }),
  });

  const updateCategory = useMutation({
    mutationFn: async (payload: { id: string; name: string; is_active: boolean }) => (
      await api.put(`/admin/company-expenses/categories/${payload.id}`, { name: payload.name, is_active: payload.is_active })
    ).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Category updated', status: 'success' });
      setCategoryEdit(null);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not update category', body: messageOf(error, 'Category name is required.'), status: 'danger' }),
  });

  const deactivateCategory = useMutation({
    mutationFn: async (id: string) => (await api.post(`/admin/company-expenses/categories/${id}/deactivate`)).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Category deactivated', status: 'success' });
      refresh();
    },
    onError: (error) => toast({ title: 'Could not update category', body: messageOf(error, 'Please try again.'), status: 'danger' }),
  });

  const apply = () => {
    if (draft.preset === 'custom') {
      const issue = customDateRangeIssue(draft.dateFrom, draft.dateTo);
      if (issue === 'incomplete') {
        toast({ title: customDateRangeCopy.incompleteTitle, body: customDateRangeCopy.incomplete, status: 'danger' });
        return;
      }
      if (issue === 'inverted') {
        toast({ title: customDateRangeCopy.invertedTitle, body: customDateRangeCopy.inverted, status: 'danger' });
        return;
      }
    }
    setApplied(draft);
    setPage(1);
  };

  const editCategories = (expense: Expense) => {
    const options = activeCategories.filter((category) => category.id !== expense.category_id);
    const current = categories.find((category) => category.id === expense.category_id);
    return current ? [current, ...options] : activeCategories;
  };

  const columns: DataTableColumn<Expense>[] = [
    {
      key: 'category',
      header: 'Category',
      render: (row) => <Badge tone="neutral">{row.category_name}</Badge>,
    },
    {
      key: 'payee',
      header: 'Payee',
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-1">
          <strong>{row.payee}</strong>
          {row.description_short ? <span title={row.description ?? undefined}>{row.description_short}</span> : null}
        </span>
      ),
    },
    { key: 'amount', header: 'Amount', render: (row) => row.amount_label },
    { key: 'paid', header: 'Paid', render: (row) => row.paid_at_label },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <span className="flex items-center gap-2">
          <Button
            type="button"
            variant="ghost"
            size="sm"
            aria-label={`Edit ${row.payee}`}
            icon={<PencilSquareIcon width={16} height={16} aria-hidden="true" />}
            onClick={() => {
              setEditForm({
                expense_category_id: row.category_id,
                payee: row.payee,
                description: row.description ?? '',
                amount: row.amount,
                paid_at: row.paid_at,
              });
              setEditing(row);
            }}
          />
          <Button type="button" variant="danger" size="sm" aria-label={`Delete ${row.payee}`} icon={<TrashIcon width={16} height={16} aria-hidden="true" />} onClick={() => setDeleting(row)} />
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title="Company Expenses"
        subtitle="Track TheraLink operating costs — hosting, subscriptions, contractors, and more."
        actions={(
          <>
            <Button type="button" variant="ghost" icon={<TagIcon width={16} height={16} aria-hidden="true" />} onClick={() => setCategoriesOpen(true)}>
              Categories
            </Button>
            <Button type="button" variant="primary" icon={<PlusIcon width={16} height={16} aria-hidden="true" />} onClick={() => { setCreateForm(blankExpense()); setCreateOpen(true); }}>
              Record expense
            </Button>
          </>
        )}
      />

      <Toolbar
        filters={
          <>
            <FilterSelect
              label="Category"
              value={draft.category}
              options={[{ value: 'all', label: 'All categories' }, ...activeCategories.map((category) => ({ value: category.id, label: category.name }))]}
              onChange={(value) => setDraft({ ...draft, category: value })}
            />
            <FilterSelect
              label="Paid date"
              value={draft.preset}
              options={[
                { value: 'all', label: 'All time' },
                { value: 'last_7', label: 'Last 7 days' },
                { value: 'last_30', label: 'Last 30 days' },
                { value: 'last_90', label: 'Last 90 days' },
                { value: 'custom', label: 'Custom range' },
              ]}
              onChange={(value) => setDraft({ ...draft, preset: value })}
            />
            {draft.preset === 'custom' ? (
              <>
                <Field id="cexp-from" label="From">
                  <Input id="cexp-from" type="date" value={draft.dateFrom} onChange={(event) => setDraft({ ...draft, dateFrom: event.target.value })} />
                </Field>
                <Field id="cexp-to" label="To">
                  <Input id="cexp-to" type="date" value={draft.dateTo} onChange={(event) => setDraft({ ...draft, dateTo: event.target.value })} />
                </Field>
              </>
            ) : null}
            <Button type="button" variant="primary" onClick={apply}>Apply</Button>
            {(applied.category !== 'all' || applied.preset !== 'all') ? (
              <Button type="button" variant="secondary" onClick={() => { setDraft(blankFilters); setApplied(blankFilters); setPage(1); }}>Clear</Button>
            ) : null}
          </>
        }
      />

      <DataTable
        columns={columns}
        rows={expenses}
        rowKey={(row) => row.id}
        loading={query.isFetching}
        empty={
          <EmptyState
            title={filtered ? 'No expenses match these filters' : 'No expenses yet'}
            description={filtered ? 'Try a different category or date range.' : 'Record your first operating expense to start tracking company costs.'}
            icon={ReceiptPercentIcon}
            actions={filtered ? undefined : (
              <Button type="button" variant="primary" icon={<PlusIcon width={16} height={16} aria-hidden="true" />} onClick={() => { setCreateForm(blankExpense()); setCreateOpen(true); }}>
                Record expense
              </Button>
            )}
          />
        }
      />

      {meta ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasPrev={meta.current_page > 1}
          hasMore={meta.current_page < meta.last_page}
          onPrev={() => setPage((current) => Math.max(1, current - 1))}
          onNext={() => setPage((current) => current + 1)}
          label="expenses"
          busy={query.isFetching}
        />
      ) : null}

      <FormModal
        title="Record expense"
        subtitle="Log a company operating expense."
        dialogId="create-company-expense-modal"
        open={createOpen}
        locked={createExpense.isPending}
        busy={createExpense.isPending}
        busyLabel="Saving…"
        submitLabel="Record expense"
        onClose={() => { if (!createExpense.isPending) { setCreateOpen(false); setCreateForm(blankExpense()); } }}
        onSubmit={() => createExpense.mutate()}
      >
        <ExpenseFields idPrefix="create" form={createForm} categories={activeCategories} error={createExpense.error} onChange={setCreateForm} />
      </FormModal>

      <FormModal
        title="Edit expense"
        subtitle="Update this operating expense."
        dialogId="edit-company-expense-modal"
        open={editing !== null}
        locked={updateExpense.isPending}
        busy={updateExpense.isPending}
        busyLabel="Saving…"
        submitLabel="Save changes"
        onClose={() => { if (!updateExpense.isPending) setEditing(null); }}
        onSubmit={() => updateExpense.mutate()}
      >
        <ExpenseFields idPrefix="edit" form={editForm} categories={editing ? editCategories(editing) : activeCategories} error={updateExpense.error} onChange={setEditForm} />
      </FormModal>

      <ConfirmModal
        title="Delete expense?"
        dialogId="delete-company-expense-modal"
        open={deleting !== null}
        locked={removeExpense.isPending}
        onClose={() => { if (!removeExpense.isPending) setDeleting(null); }}
        onConfirm={() => deleting && removeExpense.mutate(deleting.id)}
        confirmLabel="Delete"
        busy={removeExpense.isPending}
        busyLabel="Deleting…"
        confirmDisabled={removeExpense.isPending}
        variant="alert"
      >
        <p>
          Delete expense for <strong>{deleting?.payee}</strong>? This cannot be undone.
        </p>
      </ConfirmModal>

      <FormModal
        title="Manage categories"
        subtitle="Add or deactivate expense categories used in the ledger."
        dialogId="manage-expense-categories-modal"
        open={categoriesOpen}
        locked={createCategory.isPending || updateCategory.isPending}
        cancelLabel="Close"
        onClose={() => { if (!createCategory.isPending && !updateCategory.isPending) { setCategoriesOpen(false); setCategoryName(''); setCategoryEdit(null); } }}
      >
        <div className="flex flex-col gap-4">
          <div className="flex flex-col gap-2">
            <h3>Add category</h3>
            <div className="flex flex-wrap items-center gap-2">
              <Input type="text" value={categoryName} maxLength={255} placeholder="New category name" onChange={(event) => setCategoryName(event.target.value)} />
              <Button variant="primary" type="button" disabled={createCategory.isPending} onClick={() => createCategory.mutate()} busy={createCategory.isPending} busyLabel="Adding…">Add</Button>
            </div>
            {firstError(createCategory.error, 'name') ? <p>{firstError(createCategory.error, 'name')}</p> : null}
          </div>

          <div className="flex flex-col gap-2">
            <h3>Existing categories</h3>
            <List>
              {categories.map((category) => (
                <ListRow
                  key={category.id}
                  title={category.name}
                  meta={!category.is_active ? <Badge tone="neutral">Inactive</Badge> : undefined}
                  trailing={
                    category.is_active ? (
                      <span className="flex items-center gap-2">
                        <Button type="button" variant="ghost" size="sm" aria-label={`Edit ${category.name}`} icon={<PencilSquareIcon width={16} height={16} aria-hidden="true" />} onClick={() => setCategoryEdit({ id: category.id, name: category.name, is_active: true })} />
                        <Button type="button" variant="danger" size="sm" aria-label={`Deactivate ${category.name}`} icon={<EyeSlashIcon width={16} height={16} aria-hidden="true" />} onClick={() => deactivateCategory.mutate(category.id)} />
                      </span>
                    ) : (
                      <Button type="button" variant="ghost" size="sm" onClick={() => updateCategory.mutate({ id: category.id, name: category.name, is_active: true })}>Reactivate</Button>
                    )
                  }
                />
              ))}
            </List>
          </div>

          {categoryEdit ? (
            <div className="flex flex-col gap-2">
              <h4>Edit category</h4>
              <div className="flex flex-wrap items-center gap-2">
                <Input type="text" maxLength={255} value={categoryEdit.name} onChange={(event) => setCategoryEdit({ ...categoryEdit, name: event.target.value })} />
                <Checkbox label="Active" checked={categoryEdit.is_active} onChange={(event) => setCategoryEdit({ ...categoryEdit, is_active: event.target.checked })} />
                <Button type="button" variant="primary" disabled={updateCategory.isPending} onClick={() => updateCategory.mutate(categoryEdit)}>Save</Button>
              </div>
              {firstError(updateCategory.error, 'name') ? <p>{firstError(updateCategory.error, 'name')}</p> : null}
            </div>
          ) : null}
        </div>
      </FormModal>
    </Page>
  );
}

function ExpenseFields({ idPrefix, form, categories, error, onChange }: {
  idPrefix: string;
  form: ExpenseForm;
  categories: Category[];
  error: unknown;
  onChange: (next: ExpenseForm) => void;
}) {
  return (
    <div className="flex flex-col gap-3">
      <div className="grid gap-3 md:grid-cols-2">
        <Field id={`${idPrefix}-cexp-category`} label="Category" required error={firstError(error, 'expense_category_id')}>
          <Select id={`${idPrefix}-cexp-category`} invalid={firstError(error, 'expense_category_id') !== ''} required value={form.expense_category_id} onChange={(event) => onChange({ ...form, expense_category_id: event.target.value })}>
            <option value="">— Select —</option>
            {categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
          </Select>
        </Field>
        <Field id={`${idPrefix}-cexp-payee`} label="Payee" required error={firstError(error, 'payee')}>
          <Input id={`${idPrefix}-cexp-payee`} type="text" required maxLength={255} invalid={firstError(error, 'payee') !== ''} placeholder="Cloudflare, Twilio, freelancer…" value={form.payee} onChange={(event) => onChange({ ...form, payee: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-cexp-amount`} label="Amount (USD)" required error={firstError(error, 'amount')}>
          <Input id={`${idPrefix}-cexp-amount`} type="number" required step="0.01" min="0.01" invalid={firstError(error, 'amount') !== ''} value={form.amount} onChange={(event) => onChange({ ...form, amount: event.target.value })} />
        </Field>
        <Field id={`${idPrefix}-cexp-paid`} label="Paid date" required error={firstError(error, 'paid_at')}>
          <Input id={`${idPrefix}-cexp-paid`} type="date" required invalid={firstError(error, 'paid_at') !== ''} value={form.paid_at} onChange={(event) => onChange({ ...form, paid_at: event.target.value })} />
        </Field>
      </div>
      <Field id={`${idPrefix}-cexp-description`} label="Description" hint="Optional" error={firstError(error, 'description')}>
        <Textarea id={`${idPrefix}-cexp-description`} rows={3} maxLength={5000} invalid={firstError(error, 'description') !== ''} placeholder="Invoice notes, plan tier, billing period…" value={form.description} onChange={(event) => onChange({ ...form, description: event.target.value })} />
      </Field>
    </div>
  );
}
