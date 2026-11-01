import { CheckIcon } from '@heroicons/react/24/outline';
import type { ReactNode } from 'react';

/** One plan. Props: name, price, features, current, action. */
export function PricingCard({
  name,
  price,
  features,
  current = false,
  action,
}: {
  name: ReactNode;
  price: ReactNode;
  features: ReactNode[];
  current?: boolean;
  action?: ReactNode;
}) {
  return (
    <article
      className={
        current
          ? 'flex h-full flex-col gap-4 rounded-card border border-primary bg-surface p-5 shadow-card ring-2 ring-primary'
          : 'flex h-full flex-col gap-4 rounded-card border border-border bg-surface p-5 shadow-card'
      }
    >
      <div className="grid gap-1">
        <div className="flex items-center justify-between gap-2">
          <h3 className="text-base font-semibold">{name}</h3>
          {current ? <span className="rounded-full bg-primary/10 px-2 py-0.5 text-label font-medium text-primary">Current</span> : null}
        </div>
        <p className="text-2xl font-semibold">{price}</p>
      </div>
      <ul className="grid flex-1 gap-2">
        {features.map((feature, index) => (
          <li key={index} className="flex gap-2 text-sm">
            <CheckIcon className="mt-0.5 size-4 shrink-0 text-success" aria-hidden="true" />
            <span>{feature}</span>
          </li>
        ))}
      </ul>
      {action !== undefined && action !== null ? <div>{action}</div> : null}
    </article>
  );
}
