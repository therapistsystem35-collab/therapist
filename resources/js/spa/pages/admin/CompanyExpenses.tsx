import { useState } from 'react';
import { EyeSlashIcon, PencilSquareIcon, PlusIcon, ReceiptPercentIcon, TagIcon, TrashIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { BusyButton } from '../../components/loading/BusyButton';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { customDateRangeCopy, customDateRangeIssue } from '../../lib/dates/customDateRange';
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
  usePageStyles({
    page: ['css/filament/Admin/Pages/company-expenses.css'],
    bundles: adminBundleStyles('CompanyExpenses'),
  });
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

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['admin', 'company-expenses'] });
  const categories = query.data?.data.categories ?? [];
  const activeCategories = categories.filter((category) => category.is_active);
  const expenses = query.data?.data.expenses ?? [];
  const meta = query.data?.meta;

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

  return (
    <PageFrame>
      <div className="company-expenses-page">
        <AdminPageHeader
          title="Company Expenses - react"
          subtitle="Track TheraLink operating costs — hosting, subscriptions, contractors, and more."
          actions={(
            <>
              <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--section-edit" onClick={() => setCategoriesOpen(true)}>
                <TagIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                <span className="pcd-btn__label">Categories</span>
              </button>
              <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => { setCreateForm(blankExpense()); setCreateOpen(true); }}>
                <PlusIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                <span className="pcd-btn__label">Record expense</span>
              </button>
            </>
          )}
        />

        <section className="company-expenses-page__panel" aria-label="Company expenses">
          <div className="company-expenses-page__toolbar" role="search" aria-label="Expense filters">
            <div className="company-expenses-page__filterbar">
              <div className="company-expenses-page__filterbar-left">
                <div className="company-expenses-page__filter company-expenses-page__filterbar-filter">
                  <label className="company-expenses-page__label" htmlFor="ce-filter-category">Category</label>
                  <select id="ce-filter-category" className="company-expenses-page__select" value={draft.category} onChange={(event) => setDraft({ ...draft, category: event.target.value })}>
                    <option value="all">All categories</option>
                    {activeCategories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
                  </select>
                </div>
                <div className="company-expenses-page__filter company-expenses-page__filterbar-filter">
                  <label className="company-expenses-page__label" htmlFor="ce-filter-preset">Paid date</label>
                  <select id="ce-filter-preset" className="company-expenses-page__select" value={draft.preset} onChange={(event) => setDraft({ ...draft, preset: event.target.value })}>
                    <option value="all">All time</option>
                    <option value="last_7">Last 7 days</option>
                    <option value="last_30">Last 30 days</option>
                    <option value="last_90">Last 90 days</option>
                    <option value="custom">Custom range</option>
                  </select>
                </div>
                {draft.preset === 'custom' && (
                  <>
                    <div className="company-expenses-page__filter">
                      <label className="company-expenses-page__label" htmlFor="ce-date-from">From</label>
                      <input id="ce-date-from" type="date" className="company-expenses-page__input" value={draft.dateFrom} onChange={(event) => setDraft({ ...draft, dateFrom: event.target.value })} />
                    </div>
                    <div className="company-expenses-page__filter">
                      <label className="company-expenses-page__label" htmlFor="ce-date-to">To</label>
                      <input id="ce-date-to" type="date" className="company-expenses-page__input" value={draft.dateTo} onChange={(event) => setDraft({ ...draft, dateTo: event.target.value })} />
                    </div>
                  </>
                )}
              </div>
              <div className="company-expenses-page__filterbar-actions">
                <span className="company-expenses-page__label company-expenses-page__label--spacer" aria-hidden="true">&nbsp;</span>
                <div className="company-expenses-page__filter-actions">
                  <button type="button" className="pcd-btn pcd-btn--primary-sm" onClick={apply}>Apply</button>
                  {(applied.category !== 'all' || applied.preset !== 'all') && (
                    <button type="button" className="pcd-btn pcd-btn--ghost" onClick={() => { setDraft(blankFilters); setApplied(blankFilters); setPage(1); }}>Clear</button>
                  )}
                </div>
              </div>
            </div>
          </div>

          {query.isSuccess && expenses.length === 0 ? (
            <div className="company-expenses-page__empty">
              <div className="company-expenses-page__empty-icon">
                <ReceiptPercentIcon className="size-8 text-gray-400" />
              </div>
              <h3 className="company-expenses-page__empty-title">No expenses yet</h3>
              <p className="company-expenses-page__empty-copy">
                {query.data?.data.filters.has_active_filters ? 'No expenses match these filters.' : 'Record your first operating expense to start tracking company costs.'}
              </p>
            </div>
          ) : (
            <div className="company-expenses-page__table-wrap">
              <TableOverlay show={query.isFetching} />
              <table className="company-expenses-page__table">
                <thead>
                  <tr>
                    <th>Category</th>
                    <th>Payee</th>
                    <th className="company-expenses-page__col-amount">Amount</th>
                    <th>Paid</th>
                    <th className="company-expenses-page__actions-col"><span className="sr-only">Actions</span></th>
                  </tr>
                </thead>
                <tbody>
                  {expenses.map((expense) => (
                    <tr key={expense.id}>
                      <td data-label="Category">
                        <span className="company-expenses-page__badge company-expenses-page__badge--category">{expense.category_name}</span>
                      </td>
                      <td data-label="Payee">
                        <strong>{expense.payee}</strong>
                        {expense.description_short && (
                          <span className="company-expenses-page__description" title={expense.description ?? undefined}>{expense.description_short}</span>
                        )}
                      </td>
                      <td className="company-expenses-page__col-amount" data-label="Amount">{expense.amount_label}</td>
                      <td data-label="Paid">{expense.paid_at_label}</td>
                      <td className="company-expenses-page__actions-col" data-label="Actions">
                        <div className="company-expenses-page__row-actions" role="group" aria-label={`Actions for ${expense.payee}`}>
                          <button
                            type="button"
                            className="pcd-icon-btn pcd-icon-btn--edit"
                            aria-label={`Edit ${expense.payee}`}
                            onClick={() => {
                              setEditForm({
                                expense_category_id: expense.category_id,
                                payee: expense.payee,
                                description: expense.description ?? '',
                                amount: expense.amount,
                                paid_at: expense.paid_at,
                              });
                              setEditing(expense);
                            }}
                          >
                            <PencilSquareIcon className="pcd-icon size-4" aria-hidden="true" />
                          </button>
                          <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label={`Delete ${expense.payee}`} onClick={() => setDeleting(expense)}>
                            <TrashIcon className="pcd-icon size-4" aria-hidden="true" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {meta && (
            <div className="company-expenses-page__pagination">
              <PaginationFooter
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
            </div>
          )}
        </section>
      </div>

      <FormModal title="Record expense" subtitle="Log a company operating expense." dialogId="create-company-expense-modal" open={createOpen} locked={createExpense.isPending} onClose={() => { if (!createExpense.isPending) { setCreateOpen(false); setCreateForm(blankExpense()); } }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) createExpense.mutate(); }}>
          <fieldset className="tm-form-body" disabled={createExpense.isPending}>
            <ExpenseFields idPrefix="create" form={createForm} categories={activeCategories} error={createExpense.error} onChange={setCreateForm} />
          </fieldset>
          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel" disabled={createExpense.isPending} onClick={() => setCreateOpen(false)}>Cancel</button>
            <button type="submit" className="tm-btn tm-btn--primary" disabled={createExpense.isPending}>
              <BusyButton busy={createExpense.isPending} idleLabel="Record expense" busyLabel="Saving…" />
            </button>
          </div>
        </form>
      </FormModal>

      <FormModal title="Edit expense" subtitle="Update this operating expense." dialogId="edit-company-expense-modal" open={editing !== null} locked={updateExpense.isPending} onClose={() => { if (!updateExpense.isPending) setEditing(null); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) updateExpense.mutate(); }}>
          <fieldset className="tm-form-body" disabled={updateExpense.isPending}>
            <ExpenseFields idPrefix="edit" form={editForm} categories={editing ? editCategories(editing) : activeCategories} error={updateExpense.error} onChange={setEditForm} />
          </fieldset>
          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel" disabled={updateExpense.isPending} onClick={() => setEditing(null)}>Cancel</button>
            <button type="submit" className="tm-btn tm-btn--primary" disabled={updateExpense.isPending}>
              <BusyButton busy={updateExpense.isPending} idleLabel="Save changes" busyLabel="Saving…" />
            </button>
          </div>
        </form>
      </FormModal>

      <ConfirmModal title="Delete expense?" dialogId="delete-company-expense-modal" open={deleting !== null} locked={removeExpense.isPending} onClose={() => { if (!removeExpense.isPending) setDeleting(null); }} footer={(
        <>
          <button type="button" className="tm-btn tm-btn--cancel" disabled={removeExpense.isPending} onClick={() => setDeleting(null)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={removeExpense.isPending} onClick={() => deleting && removeExpense.mutate(deleting.id)}>
            <BusyButton busy={removeExpense.isPending} idleLabel="Delete" busyLabel="Deleting…" />
          </button>
        </>
      )}>
        <p className="tm-confirm-body">
          Delete expense for <strong>{deleting?.payee}</strong>? This cannot be undone.
        </p>
      </ConfirmModal>

      <FormModal title="Manage categories" subtitle="Add or deactivate expense categories used in the ledger." dialogId="manage-expense-categories-modal" open={categoriesOpen} locked={createCategory.isPending || updateCategory.isPending} onClose={() => { if (!createCategory.isPending && !updateCategory.isPending) { setCategoriesOpen(false); setCategoryName(''); setCategoryEdit(null); } }}>
        <div className="company-expenses-page__categories">
          <section className="tm-section">
            <h3 className="tm-section__title">Add category</h3>
            <div className="company-expenses-page__category-add">
              <input type="text" className="tm-input" value={categoryName} maxLength={255} placeholder="New category name" onChange={(event) => setCategoryName(event.target.value)} />
              <button type="button" className="tm-btn tm-btn--primary" disabled={createCategory.isPending} onClick={() => createCategory.mutate()}>
                <BusyButton busy={createCategory.isPending} idleLabel="Add" busyLabel="Adding…" />
              </button>
            </div>
            {firstError(createCategory.error, 'name') && <span className="tm-error">{firstError(createCategory.error, 'name')}</span>}
          </section>
          <section className="tm-section">
            <h3 className="tm-section__title">Existing categories</h3>
            <ul className="company-expenses-page__category-list">
              {categories.map((category) => (
                <li key={category.id} className="company-expenses-page__category-item">
                  <div className="company-expenses-page__category-main">
                    <strong>{category.name}</strong>
                    {!category.is_active && <span className="company-expenses-page__badge company-expenses-page__badge--inactive">Inactive</span>}
                  </div>
                  <div className="company-expenses-page__category-actions">
                    {category.is_active ? (
                      <>
                        <button type="button" className="pcd-icon-btn pcd-icon-btn--edit" aria-label={`Edit ${category.name}`} onClick={() => setCategoryEdit({ id: category.id, name: category.name, is_active: true })}>
                          <PencilSquareIcon className="pcd-icon size-4" aria-hidden="true" />
                        </button>
                        <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label={`Deactivate ${category.name}`} onClick={() => deactivateCategory.mutate(category.id)}>
                          <EyeSlashIcon className="pcd-icon size-4" aria-hidden="true" />
                        </button>
                      </>
                    ) : (
                      <button type="button" className="tm-btn tm-btn--ghost tm-btn--sm" onClick={() => updateCategory.mutate({ id: category.id, name: category.name, is_active: true })}>Reactivate</button>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          </section>
          {categoryEdit && (
            <div className="company-expenses-page__category-edit">
              <h4 className="tm-section__title">Edit category</h4>
              <div className="company-expenses-page__category-add">
                <input type="text" className="tm-input" maxLength={255} value={categoryEdit.name} onChange={(event) => setCategoryEdit({ ...categoryEdit, name: event.target.value })} />
                <label className="company-expenses-page__toggle">
                  <input type="checkbox" checked={categoryEdit.is_active} onChange={(event) => setCategoryEdit({ ...categoryEdit, is_active: event.target.checked })} />
                  <span>Active</span>
                </label>
                <button type="button" className="tm-btn tm-btn--primary" disabled={updateCategory.isPending} onClick={() => updateCategory.mutate(categoryEdit)}>Save</button>
              </div>
              {firstError(updateCategory.error, 'name') && <span className="tm-error">{firstError(updateCategory.error, 'name')}</span>}
            </div>
          )}
        </div>
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setCategoriesOpen(false)}>Close</button>
        </div>
      </FormModal>
    </PageFrame>
  );
}

function ExpenseFields({ idPrefix, form, categories, error, onChange }: {
  idPrefix: string;
  form: ExpenseForm;
  categories: Category[];
  error: unknown;
  onChange: (next: ExpenseForm) => void;
}) {
  const invalid = (key: string) => (firstError(error, key) ? 'tm-input is-invalid' : 'tm-input');
  return (
    <section className="tm-section">
      <h3 className="tm-section__title">Expense details</h3>
      <div className="tm-grid">
        <div className="tm-field tm-field--full">
          <label htmlFor={`${idPrefix}-ce-category`} className="tm-label">Category <span className="tm-required">*</span></label>
          <select id={`${idPrefix}-ce-category`} className={invalid('expense_category_id')} required value={form.expense_category_id} onChange={(event) => onChange({ ...form, expense_category_id: event.target.value })}>
            <option value="">— Select —</option>
            {categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
          </select>
          {firstError(error, 'expense_category_id') && <span className="tm-error">{firstError(error, 'expense_category_id')}</span>}
        </div>
        <div className="tm-field tm-field--full">
          <label htmlFor={`${idPrefix}-ce-payee`} className="tm-label">Payee <span className="tm-required">*</span></label>
          <input id={`${idPrefix}-ce-payee`} type="text" required maxLength={255} className={invalid('payee')} placeholder="Cloudflare, Twilio, freelancer…" value={form.payee} onChange={(event) => onChange({ ...form, payee: event.target.value })} />
          {firstError(error, 'payee') && <span className="tm-error">{firstError(error, 'payee')}</span>}
        </div>
        <div className="tm-field">
          <label htmlFor={`${idPrefix}-ce-amount`} className="tm-label">Amount (USD) <span className="tm-required">*</span></label>
          <input id={`${idPrefix}-ce-amount`} type="number" required step="0.01" min="0.01" className={invalid('amount')} value={form.amount} onChange={(event) => onChange({ ...form, amount: event.target.value })} />
          {firstError(error, 'amount') && <span className="tm-error">{firstError(error, 'amount')}</span>}
        </div>
        <div className="tm-field">
          <label htmlFor={`${idPrefix}-ce-paid-at`} className="tm-label">Paid date <span className="tm-required">*</span></label>
          <input id={`${idPrefix}-ce-paid-at`} type="date" required className={invalid('paid_at')} value={form.paid_at} onChange={(event) => onChange({ ...form, paid_at: event.target.value })} />
          {firstError(error, 'paid_at') && <span className="tm-error">{firstError(error, 'paid_at')}</span>}
        </div>
        <div className="tm-field tm-field--full">
          <label htmlFor={`${idPrefix}-ce-description`} className="tm-label">Description <span className="tm-hint">Optional</span></label>
          <textarea id={`${idPrefix}-ce-description`} rows={3} maxLength={5000} className={invalid('description')} placeholder="Invoice notes, plan tier, billing period…" value={form.description} onChange={(event) => onChange({ ...form, description: event.target.value })} />
          {firstError(error, 'description') && <span className="tm-error">{firstError(error, 'description')}</span>}
        </div>
      </div>
    </section>
  );
}
