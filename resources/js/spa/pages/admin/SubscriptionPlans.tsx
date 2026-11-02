import { useEffect, useState } from 'react';
import { EyeIcon, FunnelIcon, PencilSquareIcon, PlusIcon, RectangleStackIcon, SparklesIcon } from '../../components/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { Checkbox } from '../../components/form/Checkbox';
import { Field } from '../../components/form/Field';
import { FilterSelect } from '../../components/form/FilterSelect';
import { Input } from '../../components/form/Input';
import { Textarea } from '../../components/form/Textarea';
import { FormModal } from '../../components/modal/FormModal';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { EmptyState } from '../../components/ui/EmptyState';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { PricingCard } from '../../components/ui/PricingCard';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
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
    <Page>
      <PageHeader
        title="Subscription Plans"
        subtitle="Configure plans, limits, and pricing tiers for subscribers."
        actions={
          <span className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="primary" icon={<PlusIcon className="size-4 shrink-0" />} onClick={() => setCreating(true)}>Add plan</Button>
            <PanelLink to="/admin-dashboard/subscription-plans/view-mode">
              <Button type="button" variant="secondary" icon={<EyeIcon className="size-4 shrink-0" />}>View mode</Button>
            </PanelLink>
          </span>
        }
      />

      {hasAny ? (
        <Toolbar
          filters={
            <>
              <FilterSelect
                label="Status"
                value={status}
                options={[
                  { value: 'all', label: 'All statuses' },
                  { value: 'active', label: 'Active' },
                  { value: 'inactive', label: 'Inactive' },
                ]}
                onChange={setStatus}
              />
              <FilterSelect
                label="Billing period"
                value={billing}
                options={[
                  { value: 'all', label: 'All billing periods' },
                  { value: '1', label: '1 month' },
                  { value: '12', label: '12 months' },
                ]}
                onChange={setBilling}
              />
            </>
          }
        />
      ) : null}

      {!hasAny && !list.isLoading ? <EmptyState icon={RectangleStackIcon} title="No subscription plans yet" description="Click Add plan to create the first tier." /> : null}
      {hasAny && rows.length === 0 && !list.isLoading ? <EmptyState icon={FunnelIcon} title="No plans match this filter" description="Adjust the filters to see matching plans." /> : null}

      {rows.length > 0 ? (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
          {rows.map((plan) => (
            <PricingCard
              key={plan.id}
              current={plan.is_active}
              name={(
                <span className="flex flex-wrap items-center gap-2">
                  <span>{plan.name}</span>
                  <Badge tone={plan.is_active ? 'success' : 'neutral'}>{plan.is_active ? 'Active' : 'Inactive'}</Badge>
                </span>
              )}
              price={plan.price_label}
              features={[
                plan.desc || 'Subscription tier',
                `Storage limit: ${plan.storage_label}`,
                `Up to ${plan.max_patients.toLocaleString()} patients`,
                `1 month: ${plan.has_1_month ? 'Offered' : 'Not offered'}`,
                `12 months: ${plan.has_12_month ? 'Offered' : 'Not offered'}`,
              ]}
              action={
                <span className="flex flex-wrap items-center gap-2">
                  <PanelLink to={`/admin-dashboard/plan-details?plan_id=${encodeURIComponent(plan.id)}`}>
                    <Button type="button" variant="secondary" size="sm" icon={<EyeIcon className="size-4 shrink-0" />}>View</Button>
                  </PanelLink>
                  <Button type="button" variant="secondary" size="sm" icon={<PencilSquareIcon className="size-4 shrink-0" />} onClick={() => setEditing(plan)}>Edit</Button>
                </span>
              }
            />
          ))}
        </div>
      ) : null}

      <div className="flex flex-col gap-4">
        <div>
          <h2>Add-ons</h2>
          <p>Optional products billed separately from subscription plans.</p>
        </div>
        {(list.data?.addons.length ?? 0) === 0 && !list.isLoading ? (
          <EmptyState icon={SparklesIcon} title="No add-ons configured" description="Seed the add-on catalog to manage pricing here." />
        ) : (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {(list.data?.addons ?? []).map((item) => (
              <PricingCard
                key={item.id}
                current={item.is_active}
                name={(
                  <span className="flex flex-wrap items-center gap-2">
                    <span>{item.name}</span>
                    <Badge tone={item.is_active ? 'success' : 'neutral'}>{item.is_active ? 'Active' : 'Inactive'}</Badge>
                  </span>
                )}
                price={`${item.price_label} / month`}
                features={[
                  'Monthly add-on for the physio AI chat widget.',
                  `Catalog key: ${item.addon_key}`,
                ]}
                action={<Button type="button" variant="secondary" icon={<PencilSquareIcon className="size-4 shrink-0" />} onClick={() => setAddon(item)}>Edit pricing</Button>}
              />
            ))}
          </div>
        )}
      </div>

      <PlanModal open={creating} title="Add plan" initial={blankPlan()} onClose={() => setCreating(false)} onSaved={() => { setCreating(false); refresh(); }} />
      <PlanModal open={editing !== null} title="Edit plan" planId={editing?.id} initial={editing?.edit ?? blankPlan()} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />
      <AddonModal addon={addon} onClose={() => setAddon(null)} onSaved={refresh} />
    </Page>
  );
}

function PlanModal({ open, title, planId, initial, onClose, onSaved }: { open: boolean; title: string; planId?: string; initial: PlanEdit; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const prefix = planId ? 'edit' : 'add';
  useEffect(() => {
    if (open) { setFields(initial); setErrors({}); }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, planId]);
  const save = useMutation({
    mutationFn: async () => planId ? api.put(`/admin/subscription-plans/${encodeURIComponent(planId)}`, fields) : api.post('/admin/subscription-plans', fields),
    onSuccess: () => { toast({ title: planId ? 'Subscription plan updated successfully' : 'Subscription plan created successfully', status: 'success' }); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error)),
  });
  const set = (patch: Partial<PlanEdit>) => setFields((current) => ({ ...current, ...patch }));

  return (
    <FormModal
      title={title}
      dialogId={`${prefix}-plan`}
      open={open}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel="Saving…"
      submitLabel="Save changes"
      onClose={onClose}
      onSubmit={() => save.mutate()}
    >
      <div className="grid gap-3 md:grid-cols-2">
        <Field id={`${prefix}-tier-name`} label="Plan name" required error={errors.name}>
          <Input id={`${prefix}-tier-name`} required value={fields.name} onChange={(event) => set({ name: event.target.value })} />
        </Field>
        <Field id={`${prefix}-tier-price`} label="Price" required error={errors.price}>
          <Input id={`${prefix}-tier-price`} required inputMode="decimal" value={fields.price} onChange={(event) => set({ price: event.target.value })} />
        </Field>
        <Field id={`${prefix}-tier-patients`} label="Max patients">
          <Input id={`${prefix}-tier-patients`} type="number" min={0} value={fields.max_patients} onChange={(event) => set({ max_patients: Number(event.target.value) })} />
        </Field>
        <Field id={`${prefix}-tier-storage`} label="Max storage (GB)">
          <Input id={`${prefix}-tier-storage`} type="number" min={0} value={fields.max_storage_gb} onChange={(event) => set({ max_storage_gb: Number(event.target.value) })} />
        </Field>
        <Field id={`${prefix}-tier-desc`} label="Description">
          <Textarea id={`${prefix}-tier-desc`} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
        </Field>
        <Field id={`${prefix}-tier-days`} label="Duration in days">
          <Input id={`${prefix}-tier-days`} type="number" min={1} value={fields.duration_days ?? ''} onChange={(event) => set({ duration_days: event.target.value === '' ? null : Number(event.target.value) })} />
        </Field>
        <Checkbox checked={fields.is_active} label="Active" onChange={(event) => set({ is_active: event.target.checked })} />
        <Checkbox checked={fields.has_1_month} label="1 month" onChange={(event) => set({ has_1_month: event.target.checked })} />
        <Checkbox checked={fields.has_12_month} label="12 months" onChange={(event) => set({ has_12_month: event.target.checked })} />
        {errors.has_12_month ? <p>{errors.has_12_month}</p> : null}
      </div>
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
    onError: (error) => toast({ title: 'Could not update the add-on', body: axiosMessage(error), status: 'danger' }),
  });
  return (
    <FormModal
      title="Edit add-on pricing"
      dialogId="edit-addon"
      open={addon !== null}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel="Saving…"
      submitLabel="Save changes"
      onClose={onClose}
      onSubmit={() => save.mutate()}
    >
      <div className="flex flex-col gap-3">
        <p>{addon?.name}</p>
        <Field id="addon-price" label="Price">
          <Input id="addon-price" required inputMode="decimal" value={price} onChange={(event) => setPrice(event.target.value)} />
        </Field>
        <Checkbox checked={active} label="Active" onChange={(event) => setActive(event.target.checked)} />
      </div>
    </FormModal>
  );
}

function fieldErrors(error: unknown): Record<string, string> {
  const out = axiosFieldErrors(error);
  if (!isAxiosError(error) || error.response?.status !== 422) {
    toast({ title: 'Could not save the plan', status: 'danger' });
    return {};
  }
  toast({ title: 'Please fix the highlighted fields', body: Object.values(out).slice(0, 4).join('\n'), status: 'danger' });
  return out;
}
