import type { ReactNode } from 'react';
import { DescriptionList, type DescriptionItem } from './DescriptionList';
import { Meter } from './Meter';
import { Text } from './Text';

const BANNER_SRC = '/Images/subscription-plan-banner.jpg';

/**
 * Current-plan hero for Manage Subscription. From lg the art gets its own box on the inline end (it moves sides in
 * RTL, the picture itself is never flipped; it always crops to its right half, where the subject is) and the plan
 * data sits on the inline start over a theme wash. Below lg the art sits behind the text, faded.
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
        aria-hidden="true"
        width={1280}
        height={720}
        decoding="async"
        className="pointer-events-none absolute inset-0 -z-20 h-full w-full object-cover object-right opacity-40 lg:inset-auto lg:inset-y-0 lg:end-0 lg:w-3/5 lg:opacity-95 dark:opacity-25 dark:lg:opacity-45"
      />
      <div
        className="pointer-events-none absolute inset-0 -z-10 bg-card/85 lg:bg-transparent lg:bg-linear-to-r lg:from-card lg:from-40% lg:via-card/90 lg:to-transparent rtl:lg:bg-linear-to-l dark:bg-card/80 dark:lg:bg-transparent dark:lg:from-45% dark:lg:to-card/40"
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
