import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { Icon, LayersIcon, TagIcon } from '@/components/common/icons';
import { Badge } from '@/components/common/Badge';
import { EmptyState } from '@/components/common/EmptyState';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { BackLink } from '@/components/common/layout/EntityHeader';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { PricingCard } from '@/components/common/PricingCard';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { useSubscriptionPlanPreview } from '@/lib/api/admin/subscriptionPlans';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { formatCount } from './analyticsFormat';

export function SubscriptionPlansViewModePage() {
  usePageMeta({
    title: t('admin.subscription_plans_view_mode.view_mode'),
    breadcrumbs: [{ url: '/admin-dashboard/subscription-plans', label: t('admin.subscription_plans_view_mode.subscription_plans') }, { url: null, label: t('admin.subscription_plans_view_mode.view_mode') }],
  });
  const [months, setMonths] = useState(1);
  const preview = useSubscriptionPlanPreview();
  const periodLabel = months === 1 ? t('admin.subscription_plans_view_mode.period_one') : t('admin.subscription_plans_view_mode.period_many', { count: months });

  const header = <PageHeader title={t('admin.subscription_plans_view_mode.view_mode')} subtitle={t('admin.subscription_plans_view_mode.how_active_plans_look_for_a_selected_billing')} />;

  return (
    <Page>
      <BackLink to="/admin-dashboard/subscription-plans" label={t('admin.plan_details.back_to_plans')} />
      {header}
      <QueryBoundary query={preview} variant="list">
        {(data) => {
          const periods = data.periods;
          const plans = data.plans;
          return (
            <>
              <SegmentedControl
                label={t('admin.subscription_plans_view_mode.billing_period')}
                value={String(months)}
                options={periods.map((value) => ({ value: String(value), label: t('admin.subscription_plans_view_mode.n_mo', { count: value }) }))}
                onChange={(value) => setMonths(Number(value))}
              />
              {plans.length === 0 ? (
        <EmptyState icon={LayersIcon} title={t('admin.subscription_plans_view_mode.no_active_plans_to_preview')} description={t('admin.subscription_plans_view_mode.activate_a_subscription_plan_in_management')} />
      ) : (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" aria-live="polite">
          {plans.map((plan) => {
            const period = plan.periods[String(months)];
            const price = !period?.available
              ? t('admin.subscription_plans_view_mode.not_offered')
              : period.has_discount
                ? period.discounted_total_label
                : period.base_total_label;
            return (
              <PricingCard
                key={plan.id}
                name={(
                  <span className="flex flex-wrap items-center gap-2">
                    <Text as="span" tone="inherit">{plan.name}</Text>
                    <Badge tone="success">{t('admin.subscription_plans_view_mode.active')}</Badge>
                  </span>
                )}
                priceNote={plan.desc !== '' ? plan.desc : t('admin.subscription_plans_view_mode.subscription_tier')}
                price={(
                  <span className="flex flex-col gap-1">
                    {period?.available && period.has_discount ? <Text as="span" tone="muted" weight="regular" strike>{period.base_total_label}</Text> : null}
                    <Text as="span" tone="inherit">{price}</Text>
                    {period?.available ? (
                      <>
                        <Text as="span" tone="inherit">{t('admin.subscription_plans_view_mode.for')}{periodLabel}</Text>
                        <Text as="span" tone="inherit">{plan.monthly_price_label}{t('admin.subscription_plans_view_mode.month')}</Text>
                      </>
                    ) : (
                      <Text as="span" tone="inherit">{t('admin.subscription_plans_view_mode.this_plan_is_not_available_for')}{periodLabel}.</Text>
                    )}
                  </span>
                )}
                features={[
                  ...(period?.available && period.has_discount && period.discount
                    ? [`${period.discount.label} · ${period.discount.expiry_label}`]
                    : []),
                  `${t('admin.subscription_plans_view_mode.max_patients')}: ${t('admin.subscription_plans_view_mode.up_to', { count: formatCount(plan.max_patients) })}`,
                  `${t('admin.subscription_plans_view_mode.storage')}: ${plan.max_storage_label}`,
                  t('admin.subscription_plans_view_mode.up_to_patients', { count: formatCount(plan.max_patients) }),
                  t('admin.subscription_plans_view_mode.total_storage', { size: plan.max_storage_label }),
                ]}
                action={period?.available && period.has_discount && period.discount ? (
                  <span className="flex items-center gap-2">
                    <Icon icon={TagIcon} />
                    <Text as="span" tone="inherit">{period.discount.label}</Text>
                  </span>
                ) : undefined}
              />
            );
          })}
        </div>
      )}
            </>
          );
        }}
      </QueryBoundary>
    </Page>
  );
}
