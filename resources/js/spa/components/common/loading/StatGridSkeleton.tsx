import { StatGrid } from '@/components/common/StatCard';
import { StatCardSkeleton } from './StatCardSkeleton';
import { useT } from '@/lib/i18n/I18nProvider';

/** A row of summary-card placeholders, in the same StatGrid the loaded cards use. */
export function StatGridSkeleton({ count = 4 }: { count?: number }) {
  const { t } = useT();
  return (
    <div role="status" aria-live="polite">
      <StatGrid>
        {Array.from({ length: Math.max(0, Math.trunc(count)) }, (_, index) => (
          <StatCardSkeleton key={index} />
        ))}
      </StatGrid>
      <span className="sr-only">{t('kit.loading_summary')}</span>
    </div>
  );
}
