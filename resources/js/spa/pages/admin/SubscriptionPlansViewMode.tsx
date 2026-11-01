import { useState } from 'react';
import { CheckIcon, RectangleStackIcon, TagIcon } from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';

type Period = { available: boolean; has_discount: boolean; base_total_label: string; discounted_total_label: string; discount?: { label: string; expiry_label: string } | null };
type Plan = { id: string; name: string; desc: string; monthly_price_label: string; max_patients: number; max_storage_label: string; periods: Record<string, Period> };

export function SubscriptionPlansViewModePage() {
  usePageMeta({
    title: 'View mode',
    breadcrumbs: [{ url: '/admin-dashboard/subscription-plans', label: 'Subscription Plans' }, { url: null, label: 'View mode' }],
  });
  usePageStyles({ page: ['css/filament/Admin/Pages/subscription-plans-view-mode.css'], bundles: adminBundleStyles('SubscriptionPlansViewMode') });
  const [months, setMonths] = useState(1);
  const preview = useQuery({
    queryKey: queryKeys.admin.subscriptionPlanPreview,
    queryFn: async () => (await api.get<{ data: { periods: number[]; plans: Plan[] } }>('/admin/subscription-plans/preview')).data.data,
  });
  const periods = preview.data?.periods ?? [1, 12];
  const plans = preview.data?.plans ?? [];
  const periodLabel = months === 1 ? '1 month' : `${months} months`;

  return (
    <PageFrame>
      <div className="plans-view-mode">
        <AdminPageHeader title="View mode - react" subtitle="How active plans look for a selected billing period." />
        <div className="plans-view-mode__shell">
          <div className="plans-view-mode__billing-bar" aria-label="Billing period">
            <span className="plans-view-mode__billing-label">Billing period</span>
            <div className="plans-view-mode__billing-toggle" role="tablist" aria-label="Select billing months">
              {periods.map((value) => (
                <button key={value} type="button" role="tab" aria-selected={months === value} className={`plans-view-mode__billing-toggle-btn${months === value ? ' plans-view-mode__billing-toggle-btn--active' : ''}`} onClick={() => setMonths(value)}>
                  {value === 1 ? '1 mo' : `${value} mo`}
                </button>
              ))}
            </div>
          </div>
          {plans.length === 0 && !preview.isLoading ? (
            <EmptyState icon={RectangleStackIcon} title="No active plans to preview" description="Activate a subscription plan in management mode to see it here." />
          ) : (
            <div className="plans-view-mode__grid" aria-live="polite">
              {plans.map((plan) => {
                const period = plan.periods[String(months)];
                return (
                  <article key={plan.id} className={`plans-view-mode__card${period?.available ? '' : ' plans-view-mode__card--unavailable'}`} aria-label={`${plan.name} plan card`}>
                    <div className="plans-view-mode__card-top">
                      <div>
                        <h3 className="plans-view-mode__card-name">{plan.name}</h3>
                        <p className="plans-view-mode__card-desc">{plan.desc !== '' ? plan.desc : 'Subscription tier'}</p>
                      </div>
                      <span className="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                    </div>
                    <div className="plans-view-mode__pricing" aria-label="Price for selected period">
                      {period?.available ? (
                        <div className="plans-view-mode__pricing-inner">
                          {period.has_discount ? (
                            <div className="plans-view-mode__price-stack">
                              <span className="plans-view-mode__price-original">{period.base_total_label}</span>
                              <span className="plans-view-mode__price-amount">{period.discounted_total_label}</span>
                            </div>
                          ) : <span className="plans-view-mode__price-amount">{period.base_total_label}</span>}
                          <p className="plans-view-mode__price-period">for {periodLabel}</p>
                          <p className="plans-view-mode__price-monthly">{plan.monthly_price_label} / month</p>
                        </div>
                      ) : (
                        <div className="plans-view-mode__pricing-unavailable">
                          <p className="plans-view-mode__pricing-unavailable-title">Not offered</p>
                          <p className="plans-view-mode__pricing-unavailable-copy">This plan is not available for {periodLabel}.</p>
                        </div>
                      )}
                    </div>
                    {period?.available && period.has_discount && period.discount && (
                      <div className="plans-view-mode__discount-badge" aria-label="Active discount">
                        <TagIcon className="plans-view-mode__discount-icon" />
                        <div className="plans-view-mode__discount-copy">
                          <span className="plans-view-mode__discount-label">{period.discount.label}</span>
                          <span className="plans-view-mode__discount-expiry">{period.discount.expiry_label}</span>
                        </div>
                      </div>
                    )}
                    <div className="plans-view-mode__meta" aria-label="Plan limits">
                      <div className="plans-view-mode__meta-item"><span className="plans-view-mode__meta-label">Max patients</span><span className="plans-view-mode__meta-value">Up to {plan.max_patients.toLocaleString()}</span></div>
                      <div className="plans-view-mode__meta-item"><span className="plans-view-mode__meta-label">Storage</span><span className="plans-view-mode__meta-value">{plan.max_storage_label}</span></div>
                    </div>
                    <ul className="plans-view-mode__features" aria-label="Included features">
                      <li className="plans-view-mode__feature"><CheckIcon className="plans-view-mode__check-icon" /><span>Up to {plan.max_patients.toLocaleString()} patients</span></li>
                      <li className="plans-view-mode__feature"><CheckIcon className="plans-view-mode__check-icon" /><span>{plan.max_storage_label} total storage</span></li>
                    </ul>
                  </article>
                );
              })}
            </div>
          )}
        </div>
      </div>
    </PageFrame>
  );
}
