import { useState, type ReactNode } from 'react';
import { ButtonLink } from '@/components/common/Button';
import { ComparisonTable, type ComparisonRow } from '@/components/common/ComparisonTable';
import { ArrowRightIcon, Icon, TagIcon } from '@/components/common/icons';
import { PricingCard, type PricingFeature } from '@/components/common/PricingCard';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';

/** One billing period of a plan, labels formatted by Laravel (PlansPreview). */
export interface PlanPeriod {
  available: boolean;
  price: string;
  /** The undiscounted price, struck through when a discount applies. */
  originalPrice?: string | null;
  supporting?: string | null;
  discount?: { label: string; expiry: string } | null;
}

export interface PlanPreview {
  id: number;
  name: string;
  recommended?: boolean;
  /** A zero-price plan reads "Contact us" instead of a price. */
  contactOnly?: boolean;
  /** Keyed by months ("1", "12"). */
  periods: Record<string, PlanPeriod>;
  features: PricingFeature[];
}

/**
 * The public plans block (partials/public-subscription-plans): billing-period switch, one
 * PricingCard per plan plus the custom clinic card, and an optional feature comparison.
 * Copy is `marketing.features.*`; the page loads the `marketing` group.
 */
export function PlanComparison({
  periods,
  plans,
  contactUrl,
  comparison,
  showCustomCard = true,
}: {
  periods: number[];
  plans: PlanPreview[];
  contactUrl: string;
  comparison?: ComparisonRow[];
  showCustomCard?: boolean;
}) {
  const { t } = useT();
  const { locale } = useLocale();
  const [months, setMonths] = useState(String(periods[0] ?? 1));

  const periodLabel = (count: number): string => {
    if (count === 1) {
      return t('marketing.features.billing_one_month');
    }

    return locale === 'ar' ? t('marketing.features.billing_months', { n: count }) : `${count} ${t('marketing.features.billing_months')}`;
  };

  const price = (plan: PlanPreview): ReactNode => {
    if (plan.contactOnly) {
      return t('marketing.features.contact_us');
    }

    const period = plan.periods[months];
    if (period === undefined || !period.available) {
      return t('marketing.features.not_offered');
    }

    return (
      <>
        {period.originalPrice ? <span className="me-2 text-base font-normal text-muted-foreground line-through">{period.originalPrice}</span> : null}
        <span>{period.price}</span>
        <span className="ms-1 text-control font-normal text-muted-foreground">{t('marketing.features.price_per_month')}</span>
      </>
    );
  };

  const priceNote = (plan: PlanPreview): ReactNode => {
    const period = plan.periods[months];
    if (plan.contactOnly || period === undefined) {
      return undefined;
    }
    if (!period.available) {
      return <p>{t('marketing.features.plan_not_available', { period: periodLabel(Number(months)) })}</p>;
    }

    return (
      <>
        {period.supporting ? <p>{period.supporting}</p> : null}
        {period.discount ? (
          <p className="flex items-center gap-1.5 text-success" aria-label={t('marketing.features.active_discount_aria_label')}>
            <Icon icon={TagIcon} />
            <span>{period.discount.label}</span>
            <span className="text-muted-foreground">{period.discount.expiry}</span>
          </p>
        ) : null}
      </>
    );
  };

  return (
    <div className="grid gap-8">
      {periods.length > 1 ? (
        <div className="flex flex-wrap items-center justify-center gap-3" aria-label={t('marketing.features.billing_period_aria_label')}>
          <span className="text-label font-medium text-muted-foreground">{t('marketing.features.billing_period_label')}</span>
          <SegmentedControl
            label={t('marketing.features.billing_months_aria_label')}
            value={months}
            onChange={setMonths}
            options={periods.map((count) => ({
              value: String(count),
              label: count === 1 ? t('marketing.features.billing_one_month_short') : t('marketing.features.billing_months_short', { months: count }),
            }))}
          />
        </div>
      ) : null}

      <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
        {plans.map((plan) => (
          <PricingCard
            key={plan.id}
            name={plan.name}
            badge={plan.recommended ? t('marketing.features.plan_recommended') : undefined}
            price={price(plan)}
            priceNote={priceNote(plan)}
            features={plan.features}
            action={(
              <ButtonLink to={contactUrl} aria-label={t('marketing.features.discuss_plan_aria_label', { name: plan.name })}>
                <span>{t('marketing.features.discuss_plan')}</span>
                <Icon icon={ArrowRightIcon} />
              </ButtonLink>
            )}
          />
        ))}

        {showCustomCard ? (
          <PricingCard
            name={t('marketing.features.custom_plan_name')}
            badge={t('marketing.features.for_clinics')}
            price={t('marketing.features.contact_us')}
            priceNote={<p>{t('marketing.features.custom_lede')}</p>}
            features={[
              t('marketing.features.custom_feature_workflows'),
              t('marketing.features.custom_feature_integrations'),
              t('marketing.features.custom_feature_setup'),
              t('marketing.features.custom_feature_support'),
            ]}
            action={(
              <ButtonLink to={contactUrl} variant="secondary" aria-label={t('marketing.features.custom_contact_aria_label')}>
                <span>{t('marketing.features.custom_contact')}</span>
                <Icon icon={ArrowRightIcon} />
              </ButtonLink>
            )}
          />
        ) : null}
      </div>

      {comparison !== undefined && comparison.length > 0 ? (
        <ComparisonTable
          caption={t('marketing.features.plans_heading')}
          columns={plans.map((plan) => ({ key: String(plan.id), header: plan.name, highlight: plan.recommended }))}
          rows={comparison}
        />
      ) : null}
    </div>
  );
}
