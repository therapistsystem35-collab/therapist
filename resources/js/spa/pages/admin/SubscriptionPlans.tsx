import { useState } from 'react';
import { EyeIcon, FunnelIcon, Icon, LayersIcon, PlusIcon, SparklesIcon, SquarePenIcon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Textarea } from '@/components/common/Textarea';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { PricingCard } from '@/components/common/PricingCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { blankPlan, useSavePlan, useSubscriptionPlans, useUpdateAddon, type Addon, type AddonForm, type PlanCard, type PlanEdit } from '@/lib/api/admin/subscriptionPlans';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

export function SubscriptionPlansPage() {
  usePageMeta({ title: t('admin.subscription_plans.subscription_plans'), breadcrumbs: [{ url: null, label: t('admin.subscription_plans.subscription_plans') }] });
  const [status, setStatus] = useState('all');
  const [billing, setBilling] = useState('all');
  const plan = useFormModal(useSavePlan(), {
    empty: blankPlan,
    variables: (fields, card: PlanCard | null) => ({ ...fields, id: card?.id }),
  });
  const addon = useFormModal(useUpdateAddon(), {
    empty: (): AddonForm => ({ price: '', is_active: true }),
    variables: (fields, item: Addon | null) => ({ ...fields, id: item?.id ?? '' }),
  });

  const list = useSubscriptionPlans({ status, billing });
  const rows = list.data?.data ?? [];
  const hasAny = list.data?.meta.has_any ?? false;
  const loadFailed = list.isError && list.data === undefined;

  return (
    <Page>
      <PageHeader
        title={t('admin.subscription_plans.subscription_plans')}
        subtitle={t('admin.subscription_plans.configure_plans_limits_and_pricing_tiers_for_subscribers')}
        actions={
          <span className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => plan.openWith()}>{t('admin.subscription_plans.add_plan')}</Button>
            <ButtonLink to="/admin-dashboard/subscription-plans/view-mode" variant="secondary" icon={<Icon icon={EyeIcon} />}>{t('admin.subscription_plans.view_mode')}</ButtonLink>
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
                  { value: 'all', label: t('admin.subscription_plans.all_statuses') },
                  { value: 'active', label: t('admin.subscription_plans.active') },
                  { value: 'inactive', label: t('admin.subscription_plans.inactive') },
                ]}
                onChange={setStatus}
              />
              <FilterSelect
                label={t('admin.subscription_plans.billing_period')}
                value={billing}
                options={[
                  { value: 'all', label: t('admin.subscription_plans.all_billing_periods') },
                  { value: '1', label: t('admin.subscription_plans.n1_month') },
                  { value: '12', label: t('admin.subscription_plans.n12_months') },
                ]}
                onChange={setBilling}
              />
            </>
          }
        />
      ) : null}

      {loadFailed ? <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} /> : null}

      {!loadFailed && !hasAny && !list.isLoading ? <EmptyState icon={LayersIcon} title={t('admin.subscription_plans.no_subscription_plans_yet')} description={t('admin.subscription_plans.click_add_plan_to_create_the_first_tier')} /> : null}
      {hasAny && rows.length === 0 && !list.isLoading ? <EmptyState icon={FunnelIcon} title={t('admin.subscription_plans.no_plans_match_this_filter')} description={t('admin.subscription_plans.adjust_the_filters_to_see_matching_plans')} /> : null}

      {rows.length > 0 ? (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
          {rows.map((card) => (
            <PricingCard
              key={card.id}
              current={card.is_active}
              name={(
                <span className="flex flex-wrap items-center gap-2">
                  <span>{card.name}</span>
                  <Badge tone={card.is_active ? 'success' : 'neutral'}>{card.is_active ? t('admin.subscription_plans.active') : t('admin.subscription_plans.inactive')}</Badge>
                </span>
              )}
              price={card.price_label}
              features={[
                card.desc || 'Subscription tier',
                `Storage limit: ${card.storage_label}`,
                `Up to ${card.max_patients.toLocaleString()} patients`,
                `1 month: ${card.has_1_month ? 'Offered' : 'Not offered'}`,
                `12 months: ${card.has_12_month ? 'Offered' : 'Not offered'}`,
              ]}
              action={
                <span className="flex flex-wrap items-center gap-2">
                  <ButtonLink to={`/admin-dashboard/plan-details?plan_id=${encodeURIComponent(card.id)}`} variant="secondary" size="sm" icon={<Icon icon={EyeIcon} />}>{t('admin.subscription_plans.view')}</ButtonLink>
                  <Button type="button" variant="secondary" size="sm" icon={<Icon icon={SquarePenIcon} />} onClick={() => plan.openWith(card.edit, card)}>{t('admin.subscription_plans.edit')}</Button>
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
        {!loadFailed && (list.data?.addons.length ?? 0) === 0 && !list.isLoading ? (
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
                    <Badge tone={item.is_active ? 'success' : 'neutral'}>{item.is_active ? t('admin.subscription_plans.active') : t('admin.subscription_plans.inactive')}</Badge>
                  </span>
                )}
                price={`${item.price_label} / month`}
                features={[
                  'Monthly add-on for the physio AI chat widget.',
                  `Catalog key: ${item.addon_key}`,
                ]}
                action={<Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => addon.openWith({ price: item.price, is_active: item.is_active }, item)}>{t('admin.subscription_plans.edit_pricing')}</Button>}
              />
            ))}
          </div>
        )}
      </div>

      <PlanModal form={plan} />
      <AddonModal form={addon} />
    </Page>
  );
}

function PlanModal({ form }: { form: FormModalState<PlanEdit, PlanCard> }) {
  const { fields, errors, set } = form;
  const prefix = form.target ? 'edit' : 'add';

  return (
    <FormModal
      title={form.target ? t('admin.subscription_plans.edit_plan') : t('admin.subscription_plans.add_plan')}
      dialogId={`${prefix}-plan`}
      busyLabel={t('admin.subscription_plans.saving')}
      submitLabel={t('admin.subscription_plans.save_changes')}
      {...form.modal}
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

function AddonModal({ form }: { form: FormModalState<AddonForm, Addon> }) {
  return (
    <FormModal
      title={t('admin.subscription_plans.edit_add_on_pricing')}
      dialogId="edit-addon"
      busyLabel={t('admin.subscription_plans.saving')}
      submitLabel={t('admin.subscription_plans.save_changes')}
      {...form.modal}
    >
      <div className="flex flex-col gap-3">
        <p>{form.target?.name}</p>
        <Field id="addon-price" label={t('admin.subscription_plans.price')} error={form.errors.price}>
          <Input id="addon-price" required inputMode="decimal" value={form.fields.price} onChange={(event) => form.set({ price: event.target.value })} />
        </Field>
        <Checkbox checked={form.fields.is_active} label={t('admin.subscription_plans.active')} onCheckedChange={(checked) => form.set({ is_active: checked })} />
      </div>
    </FormModal>
  );
}
