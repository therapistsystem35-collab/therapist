import type { ReactNode } from 'react';
import { DescriptionList, type DescriptionItem } from './DescriptionList';
import { Meter } from './Meter';
import { Text } from './Text';

const BANNER_SRC = '/Images/subscription-plan-banner.jpg';

/**
 * Current-plan hero for Manage Subscription. Art sits on the right; plan data
 * sits on the left over a theme wash so light and dark portals stay readable.
 */
export function PlanBanner({
  title,
  subtitle,
  status,
  price,
  priceNote,
  details,
  meterValue,
  meterLabel,
  alert,
  actions,
}: {
  title: ReactNode;
  subtitle?: ReactNode;
  status?: ReactNode;
  price?: ReactNode;
  priceNote?: ReactNode;
  details?: DescriptionItem[];
  meterValue?: number;
  meterLabel?: string;
  alert?: ReactNode;
  actions?: ReactNode;
}) {
  const hasDetails = details !== undefined && details.length > 0;
  const showMeter = meterValue !== undefined && meterLabel !== undefined && meterLabel !== '';

  return (
    <article className="relative isolate overflow-hidden rounded-xl border border-border bg-card shadow-card">
      <img
        src={BANNER_SRC}
        alt=""
        decoding="async"
        className="pointer-events-none absolute inset-0 -z-20 h-full w-full object-cover object-right opacity-95 dark:opacity-45"
      />
      <div
        className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-r from-card from-40% via-card/90 to-transparent dark:from-card dark:from-45% dark:via-card/90 dark:to-card/40"
        aria-hidden="true"
      />
      <div className="relative grid min-h-40 gap-4 p-5 md:max-w-md md:py-6 lg:max-w-lg">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="grid min-w-0 gap-1">
            <h2 className="text-section-title leading-snug">{title}</h2>
            {subtitle !== undefined && subtitle !== null && subtitle !== '' ? (
              <Text tone="muted" size="sm">
                {subtitle}
              </Text>
            ) : null}
          </div>
          {actions !== undefined && actions !== null ? <div className="shrink-0">{actions}</div> : null}
        </div>

        {(status !== undefined && status !== null) || price !== undefined ? (
          <div className="flex flex-wrap items-center gap-3">
            {status !== undefined && status !== null ? status : null}
            {price !== undefined && price !== null ? (
              <Text weight="semibold">
                {price}
                {priceNote !== undefined && priceNote !== null && priceNote !== '' ? (
                  <>
                    {' '}
                    <Text as="span" tone="muted" weight="regular">
                      {priceNote}
                    </Text>
                  </>
                ) : null}
              </Text>
            ) : null}
          </div>
        ) : null}

        {hasDetails ? <DescriptionList columns={2} items={details} /> : null}
        {showMeter ? <Meter value={meterValue} label={meterLabel} /> : null}
        {alert !== undefined && alert !== null ? alert : null}
      </div>
    </article>
  );
}
