import type { ReactNode } from 'react';
import { StatCard, type StatTone } from '@/components/common/StatCard';

type AdminStatCardBase = {
  label: ReactNode;
  value: ReactNode;
  /** One helper line under the value ("All therapists on the platform"). */
  helper?: ReactNode;
  tone?: StatTone;
  icon?: ReactNode;
  loading?: boolean;
  /** A muted line in place of the value when there is no number yet. */
  emptyText?: ReactNode;
  /** A sparkline or chart, under the numbers. */
  sparkline?: ReactNode;
};

/** A delta is only meaningful against a period, so the type requires both or neither: "+12%" "vs last month". */
export type AdminStatCardProps = AdminStatCardBase & ({ delta?: undefined; deltaPeriod?: undefined } | { delta: ReactNode; deltaPeriod: ReactNode });

/**
 * The admin stat card, on StatCard `variant="compact"`: label, value, optional helper, optional delta with its
 * comparison period, optional icon, optional sparkline. Put them in `<StatGrid columns="auto">`: the grid picks the
 * columns from the card count and every card fills its cell, so a row is one height.
 * It takes the item shape of SummaryStrip (`label`, `value`), so a strip's items map straight to cards.
 */
export function AdminStatCard({ label, value, helper, tone, icon, loading, emptyText, sparkline, delta, deltaPeriod }: AdminStatCardProps) {
  return (
    <StatCard
      variant="compact"
      label={label}
      value={value}
      hint={helper}
      tone={tone}
      icon={icon}
      loading={loading}
      emptyText={emptyText}
      delta={delta === undefined ? undefined : <>{delta} <span className="font-normal text-muted-foreground">{deltaPeriod}</span></>}
    >
      {sparkline}
    </StatCard>
  );
}
