import { useEffect, useState } from 'react';
import { EyeIcon, FunnelIcon, Icon, LayersIcon, PlusIcon, SparklesIcon, SquarePenIcon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Textarea } from '@/components/common/Textarea';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { PricingCard } from '@/components/common/PricingCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { useSavePlan, useSubscriptionPlans, useUpdateAddon, type Addon, type PlanCard, type PlanEdit } from '@/lib/api/admin/subscriptionPlans';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

const blankPlan = (): PlanEdit => ({
  name: '', price: '', max_patients: 100, max_storage_gb: 1, desc: '', is_active: true, has_1_month: true, has_12_month: false, duration_days: null, features: {},
});

export function SubscriptionPlansPage() {
  usePageMeta({ title: 'Subscription Plans', breadcrumbs: [{ url: null, label: 'Subscription Plans' }] });
  const [status, setStatus] = useState('all');
  const [billing, setBilling] = useState('all');
  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<PlanCard | null>(null);
  const [addon, setAddon] = useState<Addon | null>(null);

  const list = useSubscriptionPlans({ status, billing });
  const rows = list.data?.data ?? [];
  const hasAny = list.data?.meta.has_any ?? false;

  return (
    <Page>
      <PageHeader
        title={t('admin.subscription_plans.subscription_plans')}
        subtitle="Configure plans, limits, and pricing tiers for subscribers."
        actions={
          <span className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => setCreating(true)}>{t('admin.subscription_plans.add_plan')}</Button>
            <PanelLink to="/admin-dashboard/subscription-plans/view-mode">
              <Button type="button" variant="secondary" icon={<Icon icon={EyeIcon} />}>{t('admin.subscription_plans.view_mode')}</Button>
            </PanelLink>
          </span>
        }
      />

      {hasAny ? (
        <Toolbar
          filters={
            <>
              <FilterSelect
                label={t('admin.subscription_plans.status')}
                value={status}
                options={[
                  { value: 'all', label: 'All statuses' },
                  { value: 'active', label: 'Active' },
                  { value: 'inactive', label: 'Inactive' },
                ]}
                onChange={setStatus}
              />
              <FilterSelect
                label={t('admin.subscription_plans.billing_period')}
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

      {!hasAny && !list.isLoading ? <EmptyState icon={LayersIcon} title={t('admin.subscription_plans.no_subscription_plans_yet')} description={t('admin.subscription_plans.click_add_plan_to_create_the_first_tier')} /> : null}
      {hasAny && rows.length === 0 && !list.isLoading ? <EmptyState icon={FunnelIcon} title={t('admin.subscription_plans.no_plans_match_this_filter')} description={t('admin.subscription_plans.adjust_the_filters_to_see_matching_plans')} /> : null}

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
                    <Button type="button" variant="secondary" size="sm" icon={<Icon icon={EyeIcon} />}>{t('admin.subscription_plans.view')}</Button>
                  </PanelLink>
                  <Button type="button" variant="secondary" size="sm" icon={<Icon icon={SquarePenIcon} />} onClick={() => setEditing(plan)}>{t('admin.subscription_plans.edit')}</Button>
                </span>
              }
            />
          ))}
        </div>
      ) : null}

      <div className="flex flex-col gap-4">
        <div>
          <h2>{t('admin.subscription_plans.add_ons')}</h2>
          <p>{t('admin.subscription_plans.optional_products_billed_separately_from')}</p>
        </div>
        {(list.data?.addons.length ?? 0) === 0 && !list.isLoading ? (
          <EmptyState icon={SparklesIcon} title={t('admin.subscription_plans.no_add_ons_configured')} description={t('admin.subscription_plans.seed_the_add_on_catalog_to_manage_pricing')} />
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
                action={<Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => setAddon(item)}>{t('admin.subscription_plans.edit_pricing')}</Button>}
              />
            ))}
          </div>
        )}
      </div>

      <PlanModal open={creating} title={t('admin.subscription_plans.add_plan')} initial={blankPlan()} onClose={() => setCreating(false)} />
      <PlanModal open={editing !== null} title={t('admin.subscription_plans.edit_plan')} planId={editing?.id} initial={editing?.edit ?? blankPlan()} onClose={() => setEditing(null)} />
      <AddonModal addon={addon} onClose={() => setAddon(null)} />
    </Page>
  );
}

function PlanModal({ open, title, planId, initial, onClose }: { open: boolean; title: string; planId?: string; initial: PlanEdit; onClose: () => void }) {
  const [fields, setFields] = useState(initial);
  const save = useSavePlan(planId);
  const errors = save.fieldErrors;
  const close = () => { save.reset(); onClose(); };
  const prefix = planId ? 'edit' : 'add';
  useEffect(() => {
    if (open) setFields(initial);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, planId]);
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
      onClose={close}
      onSubmit={() => save.mutate(fields, { onSuccess: close })}
    >
      <div className="grid gap-3 md:grid-cols-2">
        <Field id={`${prefix}-tier-name`} label={t('admin.subscription_plans.plan_name')} required error={errors.name}>
          <Input id={`${prefix}-tier-name`} required value={fields.name} onChange={(event) => set({ name: event.target.value })} />
        </Field>
        <Field id={`${prefix}-tier-price`} label={t('admin.subscription_plans.price')} required error={errors.price}>
          <Input id={`${prefix}-tier-price`} required inputMode="decimal" value={fields.price} onChange={(event) => set({ price: event.target.value })} />
        </Field>
        <Field id={`${prefix}-tier-patients`} label={t('admin.subscription_plans.max_patients')}>
          <Input id={`${prefix}-tier-patients`} type="number" min={0} value={fields.max_patients} onChange={(event) => set({ max_patients: Number(event.target.value) })} />
        </Field>
        <Field id={`${prefix}-tier-storage`} label={t('admin.subscription_plans.max_storage_gb')}>
          <Input id={`${prefix}-tier-storage`} type="number" min={0} value={fields.max_storage_gb} onChange={(event) => set({ max_storage_gb: Number(event.target.value) })} />
        </Field>
        <Field id={`${prefix}-tier-desc`} label={t('admin.subscription_plans.description')}>
          <Textarea id={`${prefix}-tier-desc`} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
        </Field>
        <Field id={`${prefix}-tier-days`} label={t('admin.subscription_plans.duration_in_days')}>
          <Input id={`${prefix}-tier-days`} type="number" min={1} value={fields.duration_days ?? ''} onChange={(event) => set({ duration_days: event.target.value === '' ? null : Number(event.target.value) })} />
        </Field>
        <Checkbox checked={fields.is_active} label={t('admin.subscription_plans.active')} onCheckedChange={(checked) => set({ is_active: checked })} />
        <Checkbox checked={fields.has_1_month} label={t('admin.subscription_plans.n1_month')} onCheckedChange={(checked) => set({ has_1_month: checked })} />
        <Checkbox checked={fields.has_12_month} label={t('admin.subscription_plans.n12_months')} onCheckedChange={(checked) => set({ has_12_month: checked })} />
        {errors.has_12_month ? <p>{errors.has_12_month}</p> : null}
      </div>
    </FormModal>
  );
}

function AddonModal({ addon, onClose }: { addon: Addon | null; onClose: () => void }) {
  const [price, setPrice] = useState('');
  const [active, setActive] = useState(true);
  const [shownAddon, setShownAddon] = useState<Addon | null>(null);
  if (addon !== shownAddon) {
    setShownAddon(addon);
    if (addon) { setPrice(addon.price); setActive(addon.is_active); }
  }
  const save = useUpdateAddon();
  return (
    <FormModal
      title={t('admin.subscription_plans.edit_add_on_pricing')}
      dialogId="edit-addon"
      open={addon !== null}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel="Saving…"
      submitLabel="Save changes"
      onClose={onClose}
      onSubmit={() => addon && save.mutate({ id: addon.id, price, is_active: active }, { onSuccess: onClose })}
    >
      <div className="flex flex-col gap-3">
        <p>{addon?.name}</p>
        <Field id="addon-price" label={t('admin.subscription_plans.price')}>
          <Input id="addon-price" required inputMode="decimal" value={price} onChange={(event) => setPrice(event.target.value)} />
        </Field>
        <Checkbox checked={active} label={t('admin.subscription_plans.active')} onCheckedChange={(checked) => setActive(checked)} />
      </div>
    </FormModal>
  );
}
