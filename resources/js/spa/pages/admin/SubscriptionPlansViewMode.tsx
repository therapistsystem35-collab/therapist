import { useState } from 'react';
import { Icon, LayersIcon, TagIcon } from '@/components/common/icons';
import { useQuery } from '@tanstack/react-query';
import { Badge } from '@/components/common/Badge';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { PricingCard } from '@/components/common/PricingCard';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

type Period = { available: boolean; has_discount: boolean; base_total_label: string; discounted_total_label: string; discount?: { label: string; expiry_label: string } | null };
type Plan = { id: string; name: string; desc: string; monthly_price_label: string; max_patients: number; max_storage_label: string; periods: Record<string, Period> };

export function SubscriptionPlansViewModePage() {
  usePageMeta({
    title: 'View mode',
    breadcrumbs: [{ url: '/admin-dashboard/subscription-plans', label: 'Subscription Plans' }, { url: null, label: 'View mode' }],
  });
  const [months, setMonths] = useState(1);
  const preview = useQuery({
    queryKey: queryKeys.admin.subscriptionPlanPreview,
    queryFn: async () => (await api.get<{ data: { periods: number[]; plans: Plan[] } }>('/admin/subscription-plans/preview')).data.data,
  });
  const periods = preview.data?.periods ?? [1, 12];
  const plans = preview.data?.plans ?? [];
  const periodLabel = months === 1 ? '1 month' : `${months} months`;

  return (
    <Page>
      <PageHeader title={t('admin.subscription_plans_view_mode.view_mode')} subtitle="How active plans look for a selected billing period." />
      <SegmentedControl
        label={t('admin.subscription_plans_view_mode.billing_period')}
        value={String(months)}
        options={periods.map((value) => ({ value: String(value), label: value === 1 ? '1 mo' : `${value} mo` }))}
        onChange={(value) => setMonths(Number(value))}
      />
      {plans.length === 0 && !preview.isLoading ? (
        <EmptyState icon={LayersIcon} title={t('admin.subscription_plans_view_mode.no_active_plans_to_preview')} description={t('admin.subscription_plans_view_mode.activate_a_subscription_plan_in_management')} />
      ) : (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" aria-live="polite">
          {plans.map((plan) => {
            const period = plan.periods[String(months)];
            const price = !period?.available
              ? 'Not offered'
              : period.has_discount
                ? period.discounted_total_label
                : period.base_total_label;
            return (
              <PricingCard
                key={plan.id}
                name={(
                  <span className="flex flex-wrap items-center gap-2">
                    <span>{plan.name}</span>
                    <Badge tone="success">{t('admin.subscription_plans_view_mode.active')}</Badge>
                  </span>
                )}
                price={(
                  <span className="flex flex-col gap-1">
                    {period?.available && period.has_discount ? <span>{period.base_total_label}</span> : null}
                    <span>{price}</span>
                    {period?.available ? (
                      <>
                        <span>{t('admin.subscription_plans_view_mode.for')}{periodLabel}</span>
                        <span>{plan.monthly_price_label}{t('admin.subscription_plans_view_mode.month')}</span>
                      </>
                    ) : (
                      <span>{t('admin.subscription_plans_view_mode.this_plan_is_not_available_for')}{periodLabel}.</span>
                    )}
                  </span>
                )}
                features={[
                  ...(period?.available && period.has_discount && period.discount
                    ? [`${period.discount.label} · ${period.discount.expiry_label}`]
                    : []),
                  `Up to ${plan.max_patients.toLocaleString()} patients`,
                  `${plan.max_storage_label} total storage`,
                ]}
                action={period?.available && period.has_discount && period.discount ? (
                  <span className="flex items-center gap-2">
                    <Icon icon={TagIcon} />
                    <span>{period.discount.label}</span>
                  </span>
                ) : undefined}
              />
            );
          })}
        </div>
      )}
    </Page>
  );
}
