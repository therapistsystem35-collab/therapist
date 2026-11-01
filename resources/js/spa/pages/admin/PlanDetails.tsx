import { useEffect, useState } from 'react';
import { ClipboardDocumentListIcon, TagIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type PlanEdit = {
  name: string;
  price: string;
  max_patients: number;
  max_storage_gb: number;
  desc: string;
  is_active: boolean;
  has_1_month: boolean;
  has_12_month: boolean;
  duration_days: number | null;
  features: Record<string, unknown>;
};
type SubscriptionRow = {
  therapist_name: string;
  therapist_email: string;
  plan_name: string;
  total_price: string;
  discount: string;
  created_at: string;
  cancelled_at: string;
  notes: string;
};
type DiscountRow = {
  id: string;
  type: string;
  type_label: string;
  value: string;
  is_active: boolean;
  status_label: string;
  billing_periods: string;
  expiry_date: string;
  is_expired: boolean;
  created_at: string;
};
type Details = {
  id: string;
  name: string;
  price_label: string;
  is_active: boolean;
  max_patients: number;
  storage_label: string;
  billing_periods: string;
  desc: string;
  can_delete: boolean;
  edit: PlanEdit;
  subscriptions: SubscriptionRow[];
  discounts: DiscountRow[];
  meta: {
    discount_total: number;
    has_active_discount: boolean;
    discount_types: Array<{ value: string; label: string }>;
    subscriptions: { total: number; per_page: number; current_page: number; has_more: boolean };
  };
};

const blankDiscount = () => ({ discount_type: 'percentage', discount_value: '', is_active: true, expiry_date: '', has_1_month: true, has_12_month: false });

export function PlanDetailsPage() {
  const [params] = useSearchParams();
  const planId = params.get('plan_id') ?? '';
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [type, setType] = useState('all');
  const [status, setStatus] = useState('all');
  const [subscriptionPage, setSubscriptionPage] = useState(1);
  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [adding, setAdding] = useState(false);
  const [subscription, setSubscription] = useState<SubscriptionRow | null>(null);
  const [discount, setDiscount] = useState<DiscountRow | null>(null);
  const [toggle, setToggle] = useState<DiscountRow | null>(null);

  usePageStyles({
    page: ['css/filament/Admin/Pages/subscription-plans.css', 'css/filament/Admin/Pages/plan-details.css'],
    bundles: adminBundleStyles('PlanDetails'),
  });

  useEffect(() => {
    setSubscriptionPage(1);
  }, [planId]);

  const details = useQuery({
    queryKey: queryKeys.admin.planDetails(planId, type, status, subscriptionPage),
    enabled: planId !== '',
    queryFn: async () => (await api.get<{ data: Details }>(`/admin/subscription-plans/${encodeURIComponent(planId)}/details`, {
      params: { type, status, subscriptions_page: subscriptionPage },
    })).data.data,
  });
  const plan = details.data;
  usePageMeta({
    title: plan?.name || 'Plan details',
    breadcrumbs: [{ url: '/admin-dashboard/subscription-plans', label: 'Subscription Plans' }, { url: null, label: plan?.name || 'Plan details' }],
  });
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['admin', 'plan-details', planId] });
  const remove = useMutation({
    mutationFn: async () => api.delete(`/admin/subscription-plans/${encodeURIComponent(planId)}`),
    onSuccess: () => { toast({ title: 'Subscription plan deleted', status: 'success' }); void navigate('/admin-dashboard/subscription-plans'); },
    onError: (error) => toast({ title: 'Could not delete the plan', body: messageOf(error), status: 'danger' }),
  });
  const setActive = useMutation({
    mutationFn: async (row: DiscountRow) => api.patch(`/admin/subscription-plans/${encodeURIComponent(planId)}/discounts/${encodeURIComponent(row.id)}`, { is_active: !row.is_active }),
    onSuccess: (_data, row) => { toast({ title: row.is_active ? 'Discount deactivated' : 'Discount activated', status: 'success' }); setToggle(null); refresh(); },
    onError: (error) => toast({ title: 'Cannot activate this discount', body: messageOf(error), status: 'danger' }),
  });

  const blocked = toggle !== null && !toggle.is_active && (toggle.is_expired || (plan?.meta.has_active_discount ?? false));
  const blockReason = toggle?.is_expired
    ? 'This discount has expired. Update its expiry date before activating it.'
    : 'Another discount is already active for this plan. Deactivate it first.';

  if (planId === '' || (details.isError && !details.isLoading)) {
    return <PageFrame><EmptyState icon={TagIcon} title="Plan not found" description="Open a plan from Subscription Plans." /></PageFrame>;
  }

  return (
    <PageFrame>
      <div className="plan-details-page">
        <AdminPageHeader title={`${plan?.name ?? 'Plan details'} - react`} subtitle="Review limits, pricing, subscriptions, and discounts for this plan." actions={plan && (
          <div className="plan-details-page__header-actions admin-page-actions" aria-label="Plan actions">
            <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" onClick={() => setEditing(true)}><Icon name="pencil" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Edit</span></button>
            <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit" disabled={!plan.can_delete} aria-disabled={!plan.can_delete} title={plan.can_delete ? 'Delete this subscription plan' : 'Remove or reassign all subscriptions before deleting this plan.'} onClick={() => plan.can_delete && setDeleting(true)}><Icon name="trash" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Delete</span></button>
          </div>
        )} />

        {plan && (
          <>
            <section className="plan-details-page__section" aria-labelledby="plan-general-heading">
              <article className="plan-details-page__section-card">
                <h2 id="plan-general-heading" className="plan-details-page__section-title">General information</h2>
                <div className="plan-details-page__info-grid">
                  <Info label="Plan name" value={plan.name} />
                  <Info label="Price" value={plan.price_label} />
                  <Info label="Status" value={plan.is_active ? 'Active' : 'Inactive'} />
                  <Info label="Max patients" value={plan.max_patients.toLocaleString()} />
                  <Info label="Storage limit" value={plan.storage_label} />
                  <Info label="Billing periods" value={plan.billing_periods} />
                  {plan.desc !== '' && <div className="plan-details-page__info plan-details-page__desc-block"><p className="plan-details-page__info-label">Description</p><p className="plan-details-page__info-value plan-details-page__info-value--clamp" title={plan.desc}>{plan.desc}</p></div>}
                </div>
              </article>
            </section>

            <section className="plan-details-page__section" aria-labelledby="plan-subscriptions-heading">
              <h2 id="plan-subscriptions-heading" className="plan-details-page__section-title">Subscriptions</h2>
              {plan.subscriptions.length === 0 ? <EmptyState icon={ClipboardDocumentListIcon} size="compact" title="No subscriptions yet" description="No subscriptions use this plan yet." /> : (
                <div className="plan-details-page__table-wrap">
                  <table className="plan-details-page__table">
                    <thead><tr><th className="plan-details-page__col-therapist">Therapist</th><th className="plan-details-page__col-status">Total price</th><th className="plan-details-page__col-date">Created</th><th className="plan-details-page__col-actions">Details</th></tr></thead>
                    <tbody>
                      {plan.subscriptions.map((row, index) => (
                        <tr key={`${row.therapist_email}-${index}`}>
                          <td className="plan-details-page__col-therapist"><span className="plan-details-page__cell-text">{row.therapist_name}</span><span className="plan-details-page__therapist-email plan-details-page__cell-text">{row.therapist_email}</span></td>
                          <td className="plan-details-page__col-status"><span className="plan-details-page__cell-text">{row.total_price}</span></td>
                          <td className="plan-details-page__col-date"><span className="plan-details-page__cell-text">{row.created_at}</span></td>
                          <td className="plan-details-page__col-actions"><button type="button" className="pcd-icon-btn pcd-icon-btn--edit" title="View full subscription details" aria-label="View full subscription details" onClick={() => setSubscription(row)}><Icon name="eye" className="pcd-icon" /></button></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <PaginationFooter
                    total={plan.meta.subscriptions.total}
                    perPage={plan.meta.subscriptions.per_page}
                    currentPage={plan.meta.subscriptions.current_page}
                    hasMore={plan.meta.subscriptions.has_more}
                    hasPrev={plan.meta.subscriptions.current_page > 1}
                    onNext={() => setSubscriptionPage((current) => current + 1)}
                    onPrev={() => setSubscriptionPage((current) => Math.max(1, current - 1))}
                    label="subscriptions"
                    busy={details.isFetching}
                  />
                </div>
              )}
            </section>

            <section className="plan-details-page__section" aria-labelledby="plan-discounts-heading">
              <div className="plan-details-page__section-head">
                <h2 id="plan-discounts-heading" className="plan-details-page__section-title">Discounts</h2>
                <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={plan.meta.has_active_discount} title={plan.meta.has_active_discount ? 'This plan already has an active discount. Deactivate it before creating a new one.' : undefined} onClick={() => setAdding(true)}><Icon name="plus" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Add discount</span></button>
              </div>
              {plan.meta.has_active_discount && <p className="plan-details-page__notice">This plan already has an active discount. Deactivate it before creating or activating another.</p>}
              <div className="plan-details-page__filters" role="search">
                <label className="plan-details-page__filter-field"><span className="plan-details-page__filter-label">Type</span>
                  <select className="plan-details-page__filter-input" value={type} onChange={(event) => setType(event.target.value)}>
                    <option value="all">All types</option>
                    {plan.meta.discount_types.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
                  </select>
                </label>
                <label className="plan-details-page__filter-field"><span className="plan-details-page__filter-label">Status</span>
                  <select className="plan-details-page__filter-input" value={status} onChange={(event) => setStatus(event.target.value)}>
                    <option value="all">All</option><option value="active">Active</option><option value="inactive">Inactive</option>
                  </select>
                </label>
              </div>
              {plan.discounts.length === 0 ? (
                <EmptyState icon={TagIcon} size="compact" title={plan.meta.discount_total === 0 ? 'No discounts yet' : 'No discounts match the current filters'} description={plan.meta.discount_total === 0 ? 'No discounts created for this plan yet.' : 'Try adjusting or clearing your filters.'} />
              ) : (
                <div className="plan-details-page__table-wrap">
                  <table className="plan-details-page__table">
                    <thead><tr><th className="plan-details-page__col-type">Type</th><th className="plan-details-page__col-value">Value</th><th className="plan-details-page__col-status">Status</th><th className="plan-details-page__col-date">Expiry</th><th className="plan-details-page__col-actions">Details</th></tr></thead>
                    <tbody>
                      {plan.discounts.map((row) => (
                        <tr key={row.id}>
                          <td className="plan-details-page__col-type"><span className="plan-details-page__cell-text" title={row.type_label}>{row.type_label}</span></td>
                          <td className="plan-details-page__col-value"><span className="plan-details-page__cell-text" title={row.value}>{row.value}</span></td>
                          <td className="plan-details-page__col-status">
                            <button type="button" className={`plan-details-page__toggle plan-details-page__toggle--${row.is_active ? 'on' : 'off'}`} role="switch" aria-checked={row.is_active} title={row.is_active ? 'Deactivate discount' : 'Activate discount'} onClick={() => setToggle(row)}>
                              <span className="plan-details-page__toggle-track" aria-hidden="true"><span className="plan-details-page__toggle-thumb" /></span>
                              <span className="plan-details-page__toggle-text">{row.is_active ? 'On' : 'Off'}</span>
                            </button>
                          </td>
                          <td className="plan-details-page__col-date"><span className="plan-details-page__cell-text" title={row.expiry_date}>{row.expiry_date}</span></td>
                          <td className="plan-details-page__col-actions"><button type="button" className="pcd-icon-btn pcd-icon-btn--edit" title="View full discount details" aria-label="View full discount details" onClick={() => setDiscount(row)}><Icon name="eye" className="pcd-icon" /></button></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </section>
          </>
        )}

        <EditPlanModal open={editing} planId={planId} initial={plan?.edit} onClose={() => setEditing(false)} onSaved={() => { setEditing(false); refresh(); }} />
        <DiscountModal open={adding} planId={planId} types={plan?.meta.discount_types ?? []} onClose={() => setAdding(false)} onSaved={() => { setAdding(false); refresh(); }} />
        <ViewModal title="Subscription" open={subscription !== null} onClose={() => setSubscription(null)} rows={subscription ? [['Therapist', subscription.therapist_name], ['Email', subscription.therapist_email], ['Plan', subscription.plan_name], ['Total price', subscription.total_price], ['Discount', subscription.discount], ['Created', subscription.created_at], ['Cancelled at', subscription.cancelled_at]] : []} notes={subscription?.notes} />
        <ViewModal title="Discount" open={discount !== null} onClose={() => setDiscount(null)} rows={discount ? [['Type', discount.type_label], ['Value', discount.value], ['Status', discount.status_label], ['Expiry date', discount.expiry_date], ['Billing periods', discount.billing_periods], ['Created', discount.created_at]] : []} />
        <ConfirmModal title="Delete subscription plan?" subtitle={plan ? `Remove ${plan.name} permanently.` : ''} dialogId="delete-subscription-plan" open={deleting} locked={remove.isPending} onClose={() => setDeleting(false)} footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setDeleting(false)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => remove.mutate()}><BusyButton busy={remove.isPending} idleLabel="Delete plan" busyLabel="Deleting…" /></button>
          </>
        }>
          <p className="tm-confirm-text">Are you sure you want to delete <strong className="tm-confirm-name">{plan?.name}</strong>?</p>
          <p className="tm-confirm-hint">You can only delete a plan when no therapist subscriptions reference it. If deletion fails, refresh the page and try again.</p>
        </ConfirmModal>
        <ConfirmModal title="Update discount status" subtitle="Confirm before changing this discount's availability." dialogId="toggle-discount-status" open={toggle !== null} locked={setActive.isPending} onClose={() => setToggle(null)} footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setToggle(null)}>{blocked ? 'Close' : 'Cancel'}</button>
            {!blocked && <button type="button" className="tm-btn tm-btn--primary" disabled={setActive.isPending} onClick={() => toggle && setActive.mutate(toggle)}>{toggle?.is_active ? 'Deactivate' : 'Activate'}</button>}
          </>
        }>
          <p className="tm-confirm-text">{blocked ? 'This discount cannot be activated' : toggle?.is_active ? 'Deactivate the discount' : 'Activate the discount'} <strong className="tm-confirm-name">{toggle?.type_label} · {toggle?.value}</strong>.</p>
          <p className="tm-confirm-hint">{blocked ? blockReason : toggle?.is_active ? 'Subscribers will no longer be able to use it.' : 'It will become available to subscribers immediately.'}</p>
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}

function Info({ label, value }: { label: string; value: string }) {
  return <div className="plan-details-page__info"><p className="plan-details-page__info-label">{label}</p><p className="plan-details-page__info-value">{value}</p></div>;
}

function EditPlanModal({ open, planId, initial, onClose, onSaved }: { open: boolean; planId: string; initial?: PlanEdit; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState<PlanEdit | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => { if (open && initial) { setFields(initial); setErrors({}); } }, [open, initial]);
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/subscription-plans/${encodeURIComponent(planId)}`, fields),
    onSuccess: () => { toast({ title: 'Subscription plan updated successfully', status: 'success' }); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error, 'Could not save the plan')),
  });
  if (!fields) return <FormModal title="Edit plan" dialogId="edit-plan-details" open={false} onClose={onClose}><span /></FormModal>;
  const set = (patch: Partial<PlanEdit>) => setFields((current) => current ? { ...current, ...patch } : current);
  return (
    <FormModal title="Edit plan" dialogId="edit-plan-details" open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; save.mutate(); }}>
        <label className="tm-label" htmlFor="pd-name">Plan name <span className="tm-required">*</span></label>
        <input id="pd-name" className="tm-input" required value={fields.name} onChange={(event) => set({ name: event.target.value })} />
        {errors.name && <span className="tm-error">{errors.name}</span>}
        <label className="tm-label" htmlFor="pd-price">Price <span className="tm-required">*</span></label>
        <input id="pd-price" className="tm-input" required inputMode="decimal" value={fields.price} onChange={(event) => set({ price: event.target.value })} />
        <label className="tm-label" htmlFor="pd-patients">Max patients</label>
        <input id="pd-patients" type="number" min={0} className="tm-input" value={fields.max_patients} onChange={(event) => set({ max_patients: Number(event.target.value) })} />
        <label className="tm-label" htmlFor="pd-storage">Max storage (GB)</label>
        <input id="pd-storage" type="number" min={0} className="tm-input" value={fields.max_storage_gb} onChange={(event) => set({ max_storage_gb: Number(event.target.value) })} />
        <label className="tm-label" htmlFor="pd-desc">Description</label>
        <textarea id="pd-desc" className="tm-input tm-input--textarea" rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
        <label className="tm-checkbox-label"><input type="checkbox" checked={fields.is_active} onChange={(event) => set({ is_active: event.target.checked })} /> Active</label>
        <label className="tm-checkbox-label"><input type="checkbox" checked={fields.has_1_month} onChange={(event) => set({ has_1_month: event.target.checked })} /> 1 month</label>
        <label className="tm-checkbox-label"><input type="checkbox" checked={fields.has_12_month} onChange={(event) => set({ has_12_month: event.target.checked })} /> 12 months</label>
        {errors.has_12_month && <span className="tm-error">{errors.has_12_month}</span>}
        <div className="tm-footer"><button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button><button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save changes" busyLabel="Saving…" /></button></div>
      </form>
    </FormModal>
  );
}

function DiscountModal({ open, planId, types, onClose, onSaved }: { open: boolean; planId: string; types: Array<{ value: string; label: string }>; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(blankDiscount());
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => { if (open) { setFields(blankDiscount()); setErrors({}); } }, [open]);
  const save = useMutation({
    mutationFn: async () => api.post(`/admin/subscription-plans/${encodeURIComponent(planId)}/discounts`, fields),
    onSuccess: () => { toast({ title: 'Discount created successfully', status: 'success' }); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error, 'Could not create the discount')),
  });
  const set = (patch: Partial<ReturnType<typeof blankDiscount>>) => setFields((current) => ({ ...current, ...patch }));
  return (
    <FormModal title="Add discount" dialogId="add-discount" open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; save.mutate(); }}>
        <label className="tm-label" htmlFor="pd-discount-type">Type <span className="tm-required">*</span></label>
        <select id="pd-discount-type" className="tm-input" required value={fields.discount_type} onChange={(event) => set({ discount_type: event.target.value })}>
          {types.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
        </select>
        <label className="tm-label" htmlFor="pd-discount-value">Value <span className="tm-required">*</span></label>
        <input id="pd-discount-value" className="tm-input" required inputMode="decimal" value={fields.discount_value} onChange={(event) => set({ discount_value: event.target.value })} />
        {errors.discount_value && <span className="tm-error">{errors.discount_value}</span>}
        <label className="tm-label" htmlFor="pd-discount-expiry">Expiry date</label>
        <input id="pd-discount-expiry" type="date" className="tm-input" value={fields.expiry_date} onChange={(event) => set({ expiry_date: event.target.value })} />
        {errors.expiry_date && <span className="tm-error">{errors.expiry_date}</span>}
        <label className="tm-checkbox-label"><input type="checkbox" checked={fields.has_1_month} onChange={(event) => set({ has_1_month: event.target.checked })} /> 1 month</label>
        <label className="tm-checkbox-label"><input type="checkbox" checked={fields.has_12_month} onChange={(event) => set({ has_12_month: event.target.checked })} /> 12 months</label>
        {errors.has_1_month && <span className="tm-error">{errors.has_1_month}</span>}
        <div className="tm-footer"><button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button><button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}>Add discount</button></div>
      </form>
    </FormModal>
  );
}

function ViewModal({ title, open, onClose, rows, notes }: { title: string; open: boolean; onClose: () => void; rows: Array<[string, string]>; notes?: string }) {
  return (
    <FormModal title={title} dialogId={`view-${title}`} open={open} onClose={onClose}>
      <div className="plan-details-page__view-body">
        <div className="plan-details-page__view-grid">
          {rows.map(([label, value]) => <div key={label} className="plan-details-page__view-field"><span className="plan-details-page__view-label">{label}</span><span className="plan-details-page__view-value">{value}</span></div>)}
        </div>
        {notes !== undefined && <div className="plan-details-page__view-notes-wrap"><span className="plan-details-page__view-label">Notes</span><p className="plan-details-page__view-notes">{notes}</p></div>}
        <div className="tm-footer"><button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Close</button></div>
      </div>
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

function fieldErrors(error: unknown, title: string): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) {
    toast({ title, status: 'danger' });
    return {};
  }
  const bag = error.response.data?.errors;
  const out: Record<string, string> = {};
  if (bag && typeof bag === 'object') {
    for (const [key, messages] of Object.entries(bag as Record<string, string[]>)) {
      if (typeof messages[0] === 'string') out[key] = messages[0];
    }
  }
  toast({ title: 'Please fix the highlighted fields', body: Object.values(out).slice(0, 4).join('\n'), status: 'danger' });
  return out;
}
