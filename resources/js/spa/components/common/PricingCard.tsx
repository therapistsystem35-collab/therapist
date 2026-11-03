import { CheckIcon, XIcon } from './icons';
import { isValidElement, type ReactNode } from 'react';
import { Badge } from './Badge';
import { useT } from '@/lib/i18n/I18nProvider';

/** A feature line: plain content (included), or `{ label, included: false }` for a feature the plan lacks. */
export type PricingFeature = ReactNode | { label: ReactNode; included?: boolean };

function isFeatureObject(feature: PricingFeature): feature is { label: ReactNode; included?: boolean } {
  return typeof feature === 'object' && feature !== null && !isValidElement(feature) && 'label' in feature;
}

/** One plan. Props: name, price, priceNote, features, current, badge, action. */
export function PricingCard({
  name,
  price,
  priceNote,
  features,
  current = false,
  badge,
  action,
}: {
  name: ReactNode;
  price: ReactNode;
  /** Smaller lines under the price (billing period, discount). */
  priceNote?: ReactNode;
  features: PricingFeature[];
  current?: boolean;
  /** Shown beside the name when the plan is not the current one (for example "Recommended"). */
  badge?: ReactNode;
  action?: ReactNode;
}) {
  const { t } = useT();
  return (
    <article
      className={
        current
          ? 'flex h-full flex-col gap-4 rounded-lg border border-primary bg-card p-5 shadow-card ring-2 ring-primary'
          : 'flex h-full flex-col gap-4 rounded-lg border border-border bg-card p-5 shadow-card'
      }
    >
      <div className="grid gap-1">
        <div className="flex items-center justify-between gap-2">
          <h3 className="text-base font-semibold">{name}</h3>
          {current ? <Badge tone="success">{t('kit.current')}</Badge> : badge !== undefined && badge !== null ? <Badge>{badge}</Badge> : null}
        </div>
        <p className="text-2xl font-semibold">{price}</p>
        {priceNote !== undefined && priceNote !== null ? <div className="grid gap-0.5 text-sm text-muted-foreground">{priceNote}</div> : null}
      </div>
      <ul className="grid flex-1 gap-2">
        {features.map((feature, index) => {
          const included = isFeatureObject(feature) ? feature.included !== false : true;
          const label = isFeatureObject(feature) ? feature.label : feature;
          return (
            <li key={index} className={included ? 'flex gap-2 text-sm' : 'flex gap-2 text-sm text-muted-foreground'}>
              {included ? (
                <CheckIcon className="mt-0.5 size-4 shrink-0 text-success" aria-hidden="true" />
              ) : (
                <XIcon className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
              )}
              <span>
                {label}
                {included ? null : <span className="sr-only"> {t('kit.not_included')}</span>}
              </span>
            </li>
          );
        })}
      </ul>
      {action !== undefined && action !== null ? <div>{action}</div> : null}
    </article>
  );
}
