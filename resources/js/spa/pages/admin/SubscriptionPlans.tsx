import { useEffect, useState } from 'react';
import { FunnelIcon, RectangleStackIcon, SparklesIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { BusyButton } from '../../components/loading/BusyButton';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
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
type Plan = {
  id: string;
  name: string;
  desc: string;
  price_label: string;
  storage_label: string;
  max_patients: number;
  is_active: boolean;
  has_1_month: boolean;
  has_12_month: boolean;
  edit: PlanEdit;
};
type Addon = { id: string; name: string; addon_key: string; is_active: boolean; price: string; price_label: string };
type List = { data: Plan[]; meta: { has_any: boolean }; addons: Addon[] };

const blankPlan = (): PlanEdit => ({
  name: '', price: '', max_patients: 100, max_storage_gb: 1, desc: '', is_active: true, has_1_month: true, has_12_month: false, duration_days: null, features: {},
});

export function SubscriptionPlansPage() {
  usePageMeta({ title: 'Subscription Plans', breadcrumbs: [{ url: null, label: 'Subscription Plans' }] });
  usePageStyles({ page: ['css/filament/Admin/Pages/subscription-plans.css'], bundles: adminBundleStyles('SubscriptionPlans') });
  const queryClient = useQueryClient();
  const [status, setStatus] = useState('all');
  const [billing, setBilling] = useState('all');
  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<Plan | null>(null);
  const [addon, setAddon] = useState<Addon | null>(null);

  const list = useQuery({
    queryKey: queryKeys.admin.subscriptionPlans(status, billing),
    queryFn: async () => (await api.get<List>('/admin/subscription-plans', { params: { status, billing } })).data,
  });
  const rows = list.data?.data ?? [];
  const hasAny = list.data?.meta.has_any ?? false;
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['admin', 'subscription-plans'] });

  return (
    <PageFrame>
      <div className="subscription-plans-page">
        <AdminPageHeader title="Subscription Plans - react" subtitle="Configure plans, limits, and pricing tiers for subscribers." actions={
          <div className="subscription-plans-page__header-actions admin-page-actions">
            <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => setCreating(true)}><Icon name="plus" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Add plan</span></button>
            <PanelLink to="/admin-dashboard/subscription-plans/view-mode" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"><Icon name="eye" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">View mode</span></PanelLink>
          </div>
        } />

        <section className="subscription-plans-page__grid-section" aria-label="Subscription plan cards">
          {hasAny && (
            <div className="subscription-plans-page__section-head subscription-plans-page__section-head--filters">
              <div className="subscription-plans-page__filters-bar">
                <select id="plan-status-filter" className="subscription-plans-page__select" aria-label="Filter plans by status" value={status} onChange={(event) => setStatus(event.target.value)}>
                  <option value="all">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option>
                </select>
                <select id="plan-billing-filter" className="subscription-plans-page__select" aria-label="Filter plans by billing period" value={billing} onChange={(event) => setBilling(event.target.value)}>
                  <option value="all">All billing periods</option><option value="1">1 month</option><option value="12">12 months</option>
                </select>
              </div>
            </div>
          )}
          {!hasAny && !list.isLoading && <EmptyState icon={RectangleStackIcon} title="No subscription plans yet" description="Click Add plan to create the first tier." />}
          {hasAny && rows.length === 0 && !list.isLoading && <EmptyState icon={FunnelIcon} title="No plans match this filter" description="Adjust the filters to see matching plans." />}
          {rows.length > 0 && (
            <div className="subscription-plans-page__grid">
              {rows.map((plan) => (
                <article key={plan.id} className={`subscription-plans-page__plan subscription-plans-page__plan--${plan.is_active ? 'active' : 'inactive'}`} aria-label={`${plan.name} plan card`}>
                  <div className="subscription-plans-page__plan-top">
                    <div>
                      <h3 className="subscription-plans-page__plan-name">{plan.name}</h3>
                      <div className="subscription-plans-page__plan-subtle">{plan.desc}</div>
                    </div>
                    <span className={`admin-dashboard__badge admin-dashboard__badge--${plan.is_active ? 'success' : 'neutral'}`}>{plan.is_active ? 'Active' : 'Inactive'}</span>
                  </div>
                  <div className="subscription-plans-page__pricing" aria-label="Price"><span className="subscription-plans-page__price-amount">{plan.price_label}</span></div>
                  <div className="subscription-plans-page__meta-grid" aria-label="Plan limits">
                    <div className="subscription-plans-page__meta"><div className="subscription-plans-page__meta-label">Storage limit</div><div className="subscription-plans-page__meta-value">{plan.storage_label}</div></div>
                    <div className="subscription-plans-page__meta"><div className="subscription-plans-page__meta-label">Max patients</div><div className="subscription-plans-page__meta-value">Up to {plan.max_patients.toLocaleString()}</div></div>
                  </div>
                  <div className="subscription-plans-page__billing-periods" aria-label="Billing periods">
                    <div className="subscription-plans-page__features-head">Billing periods</div>
                    <div className="subscription-plans-page__period-grid">
                      <Period on={plan.has_1_month} label="1 month" />
                      <Period on={plan.has_12_month} label="12 months" />
                    </div>
                  </div>
                  <div className="subscription-plans-page__features" aria-label="Included limits">
                    <div className="subscription-plans-page__features-head">Included limits</div>
                    <ul className="subscription-plans-page__feature-list">
                      <li className="subscription-plans-page__feature"><span className="subscription-plans-page__feature-text">Up to {plan.max_patients.toLocaleString()} patients</span></li>
                      <li className="subscription-plans-page__feature"><span className="subscription-plans-page__feature-text">{plan.storage_label} total storage</span></li>
                    </ul>
                  </div>
                  <div className="subscription-plans-page__plan-actions">
                    <PanelLink to={`/admin-dashboard/plan-details?plan_id=${encodeURIComponent(plan.id)}`} className="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"><Icon name="eye" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">View</span></PanelLink>
                    <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact" onClick={() => setEditing(plan)}><Icon name="pencil" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Edit</span></button>
                  </div>
                </article>
              ))}
            </div>
          )}
        </section>

        <section className="subscription-plans-page__grid-section subscription-plans-page__addons-section" aria-labelledby="subscription-plans-addons-heading">
          <div className="subscription-plans-page__section-head">
            <div className="subscription-plans-page__section-copy">
              <h2 id="subscription-plans-addons-heading" className="subscription-plans-page__section-title">Add-ons</h2>
              <p className="subscription-plans-page__section-subtitle">Optional products billed separately from subscription plans.</p>
            </div>
          </div>
          {(list.data?.addons.length ?? 0) === 0 && !list.isLoading ? <EmptyState icon={SparklesIcon} title="No add-ons configured" description="Seed the add-on catalog to manage pricing here." /> : (
            <div className="subscription-plans-page__grid subscription-plans-page__addons-grid">
              {(list.data?.addons ?? []).map((item) => (
                <article key={item.id} className={`subscription-plans-page__plan subscription-plans-page__plan--addon subscription-plans-page__plan--${item.is_active ? 'active' : 'inactive'}`} aria-label={`${item.name} add-on card`}>
                  <div className="subscription-plans-page__plan-top">
                    <div><h3 className="subscription-plans-page__plan-name">{item.name}</h3><p className="subscription-plans-page__plan-subtle">Monthly add-on for the physio AI chat widget.</p></div>
                    <span className={`admin-dashboard__badge admin-dashboard__badge--${item.is_active ? 'success' : 'neutral'}`}>{item.is_active ? 'Active' : 'Inactive'}</span>
                  </div>
                  <div className="subscription-plans-page__pricing subscription-plans-page__pricing--addon"><span className="subscription-plans-page__price-amount">{item.price_label}</span><span className="subscription-plans-page__price-period">/ month</span></div>
                  <div className="subscription-plans-page__addon-meta"><span className="subscription-plans-page__meta-label">Catalog key</span><span className="subscription-plans-page__meta-value">{item.addon_key}</span></div>
                  <div className="subscription-plans-page__plan-actions"><button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact" onClick={() => setAddon(item)}><Icon name="pencil" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Edit pricing</span></button></div>
                </article>
              ))}
            </div>
          )}
        </section>

        <PlanModal open={creating} title="Add plan" initial={blankPlan()} onClose={() => setCreating(false)} onSaved={() => { setCreating(false); refresh(); }} />
        <PlanModal open={editing !== null} title="Edit plan" planId={editing?.id} initial={editing?.edit ?? blankPlan()} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />
        <AddonModal addon={addon} onClose={() => setAddon(null)} onSaved={refresh} />
      </div>
    </PageFrame>
  );
}

function Period({ on, label }: { on: boolean; label: string }) {
  return <span className={`subscription-plans-page__period-pill ${on ? 'subscription-plans-page__period-pill--on' : 'subscription-plans-page__period-pill--off'}`} title={on ? 'Offered' : 'Not offered'}><span className="subscription-plans-page__period-label">{label}</span></span>;
}

function PlanModal({ open, title, planId, initial, onClose, onSaved }: { open: boolean; title: string; planId?: string; initial: PlanEdit; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const prefix = planId ? 'edit' : 'add';
  useEffect(() => {
    if (open) { setFields(initial); setErrors({}); }
    // Reset only when the dialog opens or the edited row changes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, planId]);
  const save = useMutation({
    mutationFn: async () => planId ? api.put(`/admin/subscription-plans/${encodeURIComponent(planId)}`, fields) : api.post('/admin/subscription-plans', fields),
    onSuccess: () => { toast({ title: planId ? 'Subscription plan updated successfully' : 'Subscription plan created successfully', status: 'success' }); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error)),
  });
  const set = (patch: Partial<PlanEdit>) => setFields((current) => ({ ...current, ...patch }));

  return (
    <FormModal title={title} dialogId={`${prefix}-plan`} open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; save.mutate(); }}>
        <label className="tm-label" htmlFor={`${prefix}-plan-name`}>Plan name <span className="tm-required">*</span></label>
        <input id={`${prefix}-plan-name`} className="tm-input" required value={fields.name} onChange={(event) => set({ name: event.target.value })} />
        {errors.name && <span className="tm-error">{errors.name}</span>}
        <label className="tm-label" htmlFor={`${prefix}-plan-price`}>Price <span className="tm-required">*</span></label>
        <input id={`${prefix}-plan-price`} className="tm-input" required inputMode="decimal" value={fields.price} onChange={(event) => set({ price: event.target.value })} />
        {errors.price && <span className="tm-error">{errors.price}</span>}
        <label className="tm-label" htmlFor={`${prefix}-plan-patients`}>Max patients</label>
        <input id={`${prefix}-plan-patients`} type="number" min={0} className="tm-input" value={fields.max_patients} onChange={(event) => set({ max_patients: Number(event.target.value) })} />
        <label className="tm-label" htmlFor={`${prefix}-plan-storage`}>Max storage (GB)</label>
        <input id={`${prefix}-plan-storage`} type="number" min={0} className="tm-input" value={fields.max_storage_gb} onChange={(event) => set({ max_storage_gb: Number(event.target.value) })} />
        <label className="tm-label" htmlFor={`${prefix}-plan-desc`}>Description</label>
        <textarea id={`${prefix}-plan-desc`} className="tm-input tm-input--textarea" rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
        <label className="tm-checkbox-label"><input type="checkbox" checked={fields.is_active} onChange={(event) => set({ is_active: event.target.checked })} /> Active</label>
        <label className="tm-checkbox-label"><input type="checkbox" checked={fields.has_1_month} onChange={(event) => set({ has_1_month: event.target.checked })} /> 1 month</label>
        <label className="tm-checkbox-label"><input type="checkbox" checked={fields.has_12_month} onChange={(event) => set({ has_12_month: event.target.checked })} /> 12 months</label>
        {errors.has_12_month && <span className="tm-error">{errors.has_12_month}</span>}
        <label className="tm-label" htmlFor={`${prefix}-plan-days`}>Duration in days</label>
        <input id={`${prefix}-plan-days`} type="number" min={1} className="tm-input" value={fields.duration_days ?? ''} onChange={(event) => set({ duration_days: event.target.value === '' ? null : Number(event.target.value) })} />
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save changes" busyLabel="Saving…" /></button>
        </div>
      </form>
    </FormModal>
  );
}

function AddonModal({ addon, onClose, onSaved }: { addon: Addon | null; onClose: () => void; onSaved: () => void }) {
  const [price, setPrice] = useState('');
  const [active, setActive] = useState(true);
  useEffect(() => { if (addon) { setPrice(addon.price); setActive(addon.is_active); } }, [addon]);
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/subscription-plans/addons/${encodeURIComponent(addon!.id)}`, { price, is_active: active }),
    onSuccess: () => { toast({ title: 'Add-on updated successfully', status: 'success' }); onClose(); onSaved(); },
    onError: (error) => toast({ title: 'Could not update the add-on', body: messageOf(error), status: 'danger' }),
  });
  return (
    <FormModal title="Edit add-on pricing" dialogId="edit-addon" open={addon !== null} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; save.mutate(); }}>
        <p className="tm-hint">{addon?.name}</p>
        <label className="tm-label" htmlFor="addon-price">Price</label>
        <input id="addon-price" className="tm-input" required inputMode="decimal" value={price} onChange={(event) => setPrice(event.target.value)} />
        <label className="tm-checkbox-label"><input type="checkbox" checked={active} onChange={(event) => setActive(event.target.checked)} /> Active</label>
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}>Save changes</button>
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

function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) {
    toast({ title: 'Could not save the plan', status: 'danger' });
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
