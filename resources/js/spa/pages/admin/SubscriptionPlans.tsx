import { useState } from 'react';
import { Stack } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
import { EyeIcon, FunnelIcon, Icon, LayersIcon, PlusIcon, SparklesIcon, SquarePenIcon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { ComparisonTable } from '@/components/common/ComparisonTable';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { PricingCard } from '@/components/common/PricingCard';
import { blankPlan, useSavePlan, useSubscriptionPlans, useUpdateAddon, type Addon, type AddonForm, type PlanCard, type PlanEdit, type PlanFeatureCatalog } from '@/lib/api/admin/subscriptionPlans';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { PlanFormFields } from './PlanFormFields';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { formatCount } from './analyticsFormat';

export function SubscriptionPlansPage() {
  usePageMeta({ title: t('admin.subscription_plans.subscription_plans'), breadcrumbs: [{ url: null, label: t('admin.subscription_plans.subscription_plans') }] });
  const [status, setStatus] = useState('all');
  const [billing, setBilling] = useState('all');
  const list = useSubscriptionPlans({ status, billing });
  const plan = useFormModal(useSavePlan(), {
    empty: () => blankPlan(list.data?.meta.feature_catalog.defaults),
    variables: (fields, card: PlanCard | null) => ({ ...fields, id: card?.id }),
  });
  const addon = useFormModal(useUpdateAddon(), {
    empty: (): AddonForm => ({ price: '', is_active: true }),
    variables: (fields, item: Addon | null) => ({ ...fields, id: item?.id ?? '' }),
  });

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

      <QueryBoundary query={list} variant="list">
        {(data) => {
          const rows = data.data;
          const hasAny = data.meta.has_any;
          return (
            <>
              {hasAny ? (
                <FilterBar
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
                  active={status !== 'all' || billing !== 'all'}
                  onClear={() => { setStatus('all'); setBilling('all'); }}
                  busy={list.isFetching}
                />
              ) : null}

              {!hasAny ? <EmptyState icon={LayersIcon} title={t('admin.subscription_plans.no_subscription_plans_yet')} description={t('admin.subscription_plans.click_add_plan_to_create_the_first_tier')} /> : null}
              {hasAny && rows.length === 0 ? <EmptyState icon={FunnelIcon} title={t('admin.subscription_plans.no_plans_match_this_filter')} description={t('admin.subscription_plans.adjust_the_filters_to_see_matching_plans')} /> : null}

              {rows.length > 0 ? (
                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                  {rows.map((card) => (
                    <PricingCard
                      key={card.id}
                      current={card.is_active}
                      name={(
                        <span className="flex flex-wrap items-center gap-2">
                          <Text as="span" tone="inherit">{card.name}</Text>
                          <Badge tone={card.is_active ? 'success' : 'neutral'}>{card.is_active ? t('admin.subscription_plans.active') : t('admin.subscription_plans.inactive')}</Badge>
                        </span>
                      )}
                      price={card.price_label}
                      priceNote={card.desc}
                      features={[
                        { label: <span title={card.has_1_month ? t('admin.subscription_plans.offered') : t('admin.subscription_plans.not_offered')}>{t('admin.subscription_plans.n1_month')}</span>, included: card.has_1_month },
                        { label: <span title={card.has_12_month ? t('admin.subscription_plans.offered') : t('admin.subscription_plans.not_offered')}>{t('admin.subscription_plans.n12_months')}</span>, included: card.has_12_month },
                        t('admin.subscription_plans.up_to_patients', { count: formatCount(card.max_patients) }),
                        t('admin.subscription_plans.total_storage', { size: card.storage_label }),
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
                <Stack gap="2">
                  <h2>{t('admin.subscription_plans.add_ons')}</h2>
                  <Text>{t('admin.subscription_plans.optional_products_billed_separately_from')}</Text>
                </Stack>
                {data.addons.length === 0 ? (
                  <EmptyState icon={SparklesIcon} title={t('admin.subscription_plans.no_add_ons_configured')} description={t('admin.subscription_plans.seed_the_add_on_catalog_to_manage_pricing')} />
                ) : (
                  <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {data.addons.map((item) => (
                      <PricingCard
                        key={item.id}
                        current={item.is_active}
                        name={(
                          <span className="flex flex-wrap items-center gap-2">
                            <Text as="span" tone="inherit">{item.name}</Text>
                            <Badge tone={item.is_active ? 'success' : 'neutral'}>{item.is_active ? t('admin.subscription_plans.active') : t('admin.subscription_plans.inactive')}</Badge>
                          </span>
                        )}
                        price={t('admin.subscription_plans.price_per_month', { price: item.price_label })}
                        features={[
                          t('admin.subscription_plans.addon_description'),
                          t('admin.subscription_plans.catalog_key', { key: item.addon_key }),
                        ]}
                        action={<Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => addon.openWith({ price: item.price, is_active: item.is_active }, item)}>{t('admin.subscription_plans.edit_pricing')}</Button>}
                      />
                    ))}
                  </div>
                )}
              </div>

              {rows.length > 0 ? (
                <div className="flex flex-col gap-4">
                  <Stack gap="2">
                    <h2>{t('admin.subscription_plans.comparison')}</h2>
                    <Text>{t('admin.subscription_plans.comparison_subtitle')}</Text>
                  </Stack>
                  <ComparisonTable
                    caption={t('admin.subscription_plans.comparison_caption')}
                    rowHeader={t('admin.subscription_plans.comparison_feature')}
                    columns={rows.map((card) => ({ key: card.id, header: card.name, highlight: card.id === rows.find((row) => row.is_active)?.id }))}
                    rows={[
                      { key: 'status', label: t('admin.subscription_plans.row_status'), values: Object.fromEntries(rows.map((card) => [card.id, card.is_active ? t('admin.subscription_plans.active') : t('admin.subscription_plans.inactive')])) },
                      { key: 'price', label: t('admin.subscription_plans.row_price'), values: Object.fromEntries(rows.map((card) => [card.id, card.price_label])) },
                      { key: 'storage', label: t('admin.subscription_plans.row_storage'), values: Object.fromEntries(rows.map((card) => [card.id, card.storage_label])) },
                      { key: 'patients', label: t('admin.subscription_plans.row_max_patients'), values: Object.fromEntries(rows.map((card) => [card.id, t('admin.subscription_plans.up_to', { count: formatCount(card.max_patients) })])) },
                      { key: 'one_month', label: t('admin.subscription_plans.n1_month'), values: Object.fromEntries(rows.map((card) => [card.id, card.has_1_month])) },
                      { key: 'twelve_months', label: t('admin.subscription_plans.n12_months'), values: Object.fromEntries(rows.map((card) => [card.id, card.has_12_month])) },
                    ]}
                  />
                </div>
              ) : null}
            </>
          );
        }}
      </QueryBoundary>

      <PlanModal form={plan} catalog={list.data?.meta.feature_catalog} />
      <AddonModal form={addon} />
    </Page>
  );
}

function PlanModal({ form, catalog }: { form: FormModalState<PlanEdit, PlanCard>; catalog: PlanFeatureCatalog | undefined }) {
  const prefix = form.target ? 'edit' : 'add';

  return (
    <FormModal
      title={form.target ? t('admin.subscription_plans.edit_plan') : t('admin.subscription_plans.add_plan_title')}
      subtitle={form.target ? t('admin.subscription_plans.edit_plan_subtitle') : t('admin.subscription_plans.add_plan_subtitle')}
      dialogId={`${prefix}-plan`}
      busyLabel={form.target ? t('admin.subscription_plans.saving') : t('admin.subscription_plans.creating')}
      submitLabel={form.target ? t('admin.subscription_plans.save_changes') : t('admin.subscription_plans.create_plan')}
      {...form.modal}
    >
      {catalog ? <PlanFormFields prefix={`sp-${prefix}`} fields={form.fields} errors={form.errors} set={form.set} catalog={catalog} /> : null}
    </FormModal>
  );
}

function AddonModal({ form }: { form: FormModalState<AddonForm, Addon> }) {
  return (
    <FormModal
      title={t('admin.subscription_plans.edit_add_on')}
      subtitle={t('admin.subscription_plans.edit_add_on_subtitle')}
      dialogId="edit-addon"
      busyLabel={t('admin.subscription_plans.saving')}
      submitLabel={t('admin.subscription_plans.save_changes')}
      {...form.modal}
    >
      <div className="flex flex-col gap-3">
        <Field id="addon-name" label={t('admin.subscription_plans.add_on_name')}>
          <Input id="addon-name" readOnly disabled value={form.target?.name ?? ''} />
        </Field>
        <Field id="addon-price" label={t('admin.subscription_plans.monthly_price_usd')} required error={form.errors.price}>
          <Input id="addon-price" required type="number" step="0.01" min={0} value={form.fields.price} onChange={(event) => form.set({ price: event.target.value })} />
        </Field>
        <Checkbox checked={form.fields.is_active} label={t('admin.subscription_plans.addon_active_label')} onCheckedChange={(checked) => form.set({ is_active: checked })} />
      </div>
    </FormModal>
  );
}
