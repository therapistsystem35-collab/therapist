import { useT } from '@/lib/i18n/I18nProvider';

/** Billing labels used by the homepage pricing controls. */
export function HomeI18n({ plans }: { plans: boolean }) {
  const { t } = useT();
  const strings: Record<string, string> = {};

  if (plans) {
    Object.assign(strings, {
      billingOneMonth: t('marketing.features.billing_one_month'),
      billingMonths: t('marketing.features.billing_months'),
      contactUs: t('marketing.features.contact_us'),
      notOffered: t('marketing.features.not_offered'),
      planNotAvailable: t('marketing.features.plan_not_available', { period: ':period' }),
      pricePerMonth: t('marketing.features.price_per_month'),
      activeDiscount: t('marketing.features.active_discount_aria_label'),
    });
  }

  return <script type="application/json" id="tl-i18n" dangerouslySetInnerHTML={{ __html: JSON.stringify(strings).replace(/</g, '\\u003c') }} />;
}
