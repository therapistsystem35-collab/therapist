import { StatCard } from '@/components/common/StatCard';

/** Placeholder for one summary card: StatCard's own loading state, so the frame matches the loaded tile. */
export function StatCardSkeleton() {
  return (
    <div aria-hidden="true">
      <StatCard label="" value="" icon={<span />} loading />
    </div>
  );
}
