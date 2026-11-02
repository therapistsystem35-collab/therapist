import { useState } from 'react';
import { RectangleStackIcon, TagIcon } from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import { Badge } from '../../components/ui/Badge';
import { EmptyState } from '../../components/ui/EmptyState';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { PricingCard } from '../../components/ui/PricingCard';
import { SegmentedControl } from '../../components/ui/SegmentedControl';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';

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
      <PageHeader title="View mode" subtitle="How active plans look for a selected billing period." />
      <SegmentedControl
        label="Billing period"
        value={String(months)}
        options={periods.map((value) => ({ value: String(value), label: value === 1 ? '1 mo' : `${value} mo` }))}
        onChange={(value) => setMonths(Number(value))}
      />
      {plans.length === 0 && !preview.isLoading ? (
        <EmptyState icon={RectangleStackIcon} title="No active plans to preview" description="Activate a subscription plan in management mode to see it here." />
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
                    <Badge tone="success">Active</Badge>
                  </span>
                )}
                price={(
                  <span className="flex flex-col gap-1">
                    {period?.available && period.has_discount ? <span>{period.base_total_label}</span> : null}
                    <span>{price}</span>
                    {period?.available ? (
                      <>
                        <span>for {periodLabel}</span>
                        <span>{plan.monthly_price_label} / month</span>
                      </>
                    ) : (
                      <span>This plan is not available for {periodLabel}.</span>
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
                    <TagIcon width={16} height={16} aria-hidden="true" />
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
