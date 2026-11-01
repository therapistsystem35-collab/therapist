import { useEffect, useState } from 'react';
import { BanknotesIcon, PencilIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { BusyButton } from '../../components/loading/BusyButton';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Payment = {
  id: string;
  therapist_id: string | null;
  therapist_name: string;
  therapist_name_title: string;
  therapist_name_full: string;
  therapist_email: string;
  therapist_email_title: string;
  therapist_initials: string;
  plan_name: string;
  plan_name_title: string;
  plan_name_full: string;
  amount: string;
  amount_raw: string;
  currency: string;
  status_label: string;
  status_variant: string;
  billing_date: string;
  invoice_number: string;
  invoice_number_title: string;
};
type Payload = {
  data: Payment[];
  stats: { total_paid_formatted: string; paid_count: number; failed_count: number; outstanding_count: number };
  meta: { total: number; per_page: number; current_page: number; has_more: boolean; unfiltered: number };
  plans: Array<{ id: string; name: string }>;
};

const badge = (variant: string) => (variant === 'success' ? 'success' : variant === 'warning' ? 'warning' : variant === 'gray' ? 'neutral' : 'danger');

export function BillingPage() {
  usePageMeta({ title: 'Billing', breadcrumbs: [{ url: null, label: 'Billing' }] });
  usePageStyles({ page: ['css/filament/Admin/Pages/billing.css'], bundles: adminBundleStyles('Billing') });
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [status, setStatus] = useState('all');
  const [plan, setPlan] = useState('all');
  const [order, setOrder] = useState('newest');
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<Payment | null>(null);
  useEffect(() => { const timer = window.setTimeout(() => setDebounced(search.trim()), 300); return () => window.clearTimeout(timer); }, [search]);
  useEffect(() => { setPage(1); }, [debounced, status, plan, order]);

  const list = useQuery({
    queryKey: queryKeys.admin.billing({ search: debounced, status, plan, order, page }),
    queryFn: async () => (await api.get<Payload>('/admin/billing', { params: { search: debounced, status, plan, order, page } })).data,
  });
  const rows = list.data?.data ?? [];
  const stats = list.data?.stats;
  const meta = list.data?.meta;
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['admin', 'billing'] });

  return (
    <PageFrame>
      <div className="billing-page">
        <AdminPageHeader title="Billing - react" subtitle="Track therapist payments and subscription charges across the platform." />
        <section className="billing-page__stats" aria-label="Billing summary cards">
          <Stat label="Total paid" value={stats?.total_paid_formatted ?? '—'} icon="bank" />
          <Stat label="Paid payments" value={stats ? stats.paid_count.toLocaleString() : '—'} icon="paid" />
          <Stat label="Failed payments" value={stats ? stats.failed_count.toLocaleString() : '—'} icon="failed" />
          <Stat label="Outstanding" value={stats ? stats.outstanding_count.toLocaleString() : '—'} icon="outstanding" />
        </section>
        <section className="billing-page__table-section" aria-label="Billing payments table">
          <div className="billing-page__table-block">
            <div className="billing-page__filters" role="search">
              <div className="billing-page__filter billing-page__filter--search">
                <label className="billing-page__label" htmlFor="admin-billing-search">Search</label>
                <input id="admin-billing-search" className="billing-page__input" value={search} onChange={(event) => setSearch(event.target.value)} />
              </div>
              <div className="billing-page__filter">
                <label className="billing-page__label" htmlFor="admin-billing-status">Payment status</label>
                <select id="admin-billing-status" className="billing-page__select" value={status} onChange={(event) => setStatus(event.target.value)}>
                  <option value="all">All statuses</option><option value="paid">Paid</option><option value="failed">Failed</option><option value="pending">Pending</option><option value="overdue">Overdue</option><option value="refunded">Refunded</option>
                </select>
              </div>
              <div className="billing-page__filter">
                <label className="billing-page__label" htmlFor="admin-billing-plan">Plan</label>
                <select id="admin-billing-plan" className="billing-page__select" value={plan} onChange={(event) => setPlan(event.target.value)}>
                  <option value="all">All plans</option>
                  {(list.data?.plans ?? []).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                </select>
              </div>
              <div className="billing-page__filter">
                <label className="billing-page__label" htmlFor="admin-billing-order">Order</label>
                <select id="admin-billing-order" className="billing-page__select" value={order} onChange={(event) => setOrder(event.target.value)}>
                  <option value="newest">Newest</option><option value="oldest">Oldest</option>
                </select>
              </div>
              <div className="billing-page__filter billing-page__filter--actions">
                <span className="billing-page__label billing-page__label--spacer" aria-hidden="true">&nbsp;</span>
                <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setSearch(''); setStatus('all'); setPlan('all'); setOrder('newest'); }}><span className="pcd-btn__label">Clear filters</span></button>
              </div>
            </div>
            {(meta?.unfiltered ?? 0) > 0 && (
              <p className="billing-page__result-summary" aria-live="polite">
                {meta?.total === meta?.unfiltered ? `${meta?.total.toLocaleString()} payments` : <>{meta?.total.toLocaleString()} matching <span className="billing-page__result-summary-muted">· {meta?.unfiltered.toLocaleString()} total (unfiltered)</span></>}
              </p>
            )}
            {(meta?.total ?? 0) === 0 && !list.isLoading ? (
              <EmptyState icon={BanknotesIcon} title={(meta?.unfiltered ?? 0) === 0 ? 'No payments yet' : 'No payments match the selected filters'} description={(meta?.unfiltered ?? 0) === 0 ? 'Payments will appear here once therapists are billed.' : 'Try adjusting or clearing your filters.'} />
            ) : rows.length > 0 && (
              <>
                <div className="billing-page__table-wrap">
                  <table className="billing-page__table">
                    <thead><tr><th>Therapist</th><th>Plan</th><th>Amount</th><th>Payment Status</th><th>Billing Date</th><th className="billing-page__actions-col">Actions</th></tr></thead>
                    <tbody>
                      {rows.map((row) => (
                        <tr key={row.id}>
                          <td>
                            <div className="billing-page__therapist">
                              <span className="billing-page__avatar" aria-hidden="true">{row.therapist_initials}</span>
                              <div className="billing-page__therapist-meta">
                                <p className="billing-page__therapist-name" title={row.therapist_name_title || undefined}>{row.therapist_name}</p>
                                <p className="billing-page__therapist-email" title={row.therapist_email_title || undefined}>{row.therapist_email}</p>
                              </div>
                            </div>
                          </td>
                          <td><span className="billing-page__plan-chip" title={row.plan_name_title || undefined}>{row.plan_name}</span></td>
                          <td>
                            <button type="button" className="billing-page__amount-btn" aria-label={`Edit amount for ${row.therapist_name_full}`} onClick={() => setEditing(row)}>
                              <span className="billing-page__amount">{row.amount}</span>
                              <PencilIcon className="billing-page__amount-edit-icon" aria-hidden="true" />
                            </button>
                          </td>
                          <td><span className={`admin-dashboard__badge admin-dashboard__badge--${badge(row.status_variant)}`}>{row.status_label}</span></td>
                          <td>{row.billing_date}</td>
                          <td className="billing-page__actions-col">
                            <details className="billing-page__actions">
                              <summary aria-label={`Actions for ${row.therapist_name}`}><span className="billing-page__actions-trigger"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.75" /><circle cx="12" cy="12" r="1.75" /><circle cx="19" cy="12" r="1.75" /></svg></span></summary>
                              <div className="billing-page__actions-panel" role="menu" aria-label="Billing actions">
                                <span className="billing-page__action-item" title={row.invoice_number_title || undefined}>Invoice: {row.invoice_number}</span>
                                <button type="button" className="billing-page__action-item" role="menuitem" onClick={() => setEditing(row)}>Edit amount</button>
                                {row.therapist_id ? <PanelLink className="billing-page__action-item" to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist_id)}`}>View therapist</PanelLink> : <span className="billing-page__action-item billing-page__action-item--disabled">View therapist</span>}
                              </div>
                            </details>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {meta && <PaginationFooter total={meta.total} perPage={meta.per_page} currentPage={meta.current_page} hasMore={meta.has_more} hasPrev={meta.current_page > 1} onNext={() => setPage((current) => current + 1)} onPrev={() => setPage((current) => Math.max(1, current - 1))} label="payments" busy={list.isFetching} />}
              </>
            )}
          </div>
        </section>
        <AmountModal payment={editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />
      </div>
    </PageFrame>
  );
}

function Stat({ label, value, icon }: { label: string; value: string; icon: 'bank' | 'paid' | 'failed' | 'outstanding' }) {
  return (
    <article className="billing-page__stat-card">
      <div className="billing-page__stat-head">
        <p className="billing-page__stat-label">{label}</p>
        <span className={`billing-page__stat-icon${icon === 'paid' ? ' billing-page__stat-icon--success' : icon === 'failed' ? ' billing-page__stat-icon--danger' : icon === 'outstanding' ? ' billing-page__stat-icon--warning' : ''}`} aria-hidden="true">
          {icon === 'bank' && <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5"><path d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125H18.75v-3.379c0-.621-.504-1.125-1.125-1.125h-1.5a1.125 1.125 0 0 0-1.125 1.125v3.379H6.75v-3.379c0-.621-.504-1.125-1.125-1.125h-1.5a1.125 1.125 0 0 0-1.125 1.125v3.379H2.25V6Z" strokeLinecap="round" strokeLinejoin="round" /></svg>}
          {icon === 'paid' && <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5"><path d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" strokeLinecap="round" strokeLinejoin="round" /></svg>}
          {icon === 'failed' && <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5"><path d="m9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" strokeLinecap="round" strokeLinejoin="round" /></svg>}
          {icon === 'outstanding' && <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5"><path d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" strokeLinecap="round" strokeLinejoin="round" /></svg>}
        </span>
      </div>
      <p className="billing-page__stat-value">{value}</p>
    </article>
  );
}

function AmountModal({ payment, onClose, onSaved }: { payment: Payment | null; onClose: () => void; onSaved: () => void }) {
  const [amount, setAmount] = useState('');
  const [error, setError] = useState('');
  useEffect(() => { if (payment) { setAmount(payment.amount_raw); setError(''); } }, [payment]);
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/billing/payments/${encodeURIComponent(payment!.id)}`, { amount }),
    onSuccess: () => { toast({ title: 'Payment amount updated', status: 'success' }); onSaved(); },
    onError: (reason) => {
      const text = messageOf(reason);
      setError(text);
      toast({ title: 'Please fix the highlighted fields', body: text, status: 'danger' });
    },
  });
  return (
    <FormModal title="Edit amount" dialogId="edit-payment-amount" open={payment !== null} locked={save.isPending} onClose={onClose} modalClass="billing-amount-modal">
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; save.mutate(); }}>
        <dl className="billing-amount-modal__context" aria-label="Payment details">
          <div className="billing-amount-modal__context-item"><dt className="billing-amount-modal__k">Therapist</dt><dd className="billing-amount-modal__v">{payment?.therapist_name_full || '—'}</dd></div>
          <div className="billing-amount-modal__context-item"><dt className="billing-amount-modal__k">Plan</dt><dd className="billing-amount-modal__v">{payment?.plan_name_full || '—'}</dd></div>
          <div className="billing-amount-modal__context-item billing-amount-modal__context-item--full"><dt className="billing-amount-modal__k">Invoice</dt><dd className="billing-amount-modal__v">{payment?.invoice_number || '—'}</dd></div>
        </dl>
        <label className="tm-label" htmlFor="admin-payment-edit-amount">Amount <span className="tm-required">*</span></label>
        <div className="billing-amount-modal__money">
          <span className="billing-amount-modal__money-prefix" aria-hidden="true">$</span>
          <input id="admin-payment-edit-amount" className="billing-amount-modal__money-input" required inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} />
          <span className="billing-amount-modal__money-suffix">{payment?.currency || 'USD'}</span>
        </div>
        {error && <span className="tm-error">{error}</span>}
        <p className="billing-amount-modal__hint">Updates the recorded payment only — not the therapist’s plan or access.</p>
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save changes" busyLabel="Saving…" /></button>
        </div>
      </form>
    </FormModal>
  );
}

function messageOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? '');
}
