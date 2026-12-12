import { BanknoteIcon, CalendarIcon, DatabaseIcon, Icon, UsersIcon } from '@/components/common/icons';
import { Badge } from '@/components/common/Badge';
import { Meter } from '@/components/common/Meter';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import type { TherapistDetail } from '../../../lib/api/admin/therapists';
import { formatCount } from '@/lib/admin/format';
import { t } from '@/lib/i18n/t';
import { dayOf, endsBadgeLabel, endsTone, isBlank, subTone } from './shared';

const statTone = (status: string) => (status === 'full' ? 'danger' : status === 'warning' ? 'warning' : 'success');

/** Four tiles from the detail payload, on every tab. */
export function KeyFacts({ therapist }: { therapist: TherapistDetail }) {
  const hasPlan = !isBlank(therapist.subscription_plan);
  const hasStatus = !isBlank(therapist.subscription_status);
  const ends = therapist.subscription_ends_state;
  const endsLabel = endsBadgeLabel(ends, therapist.subscription_days_remaining);
  const showEndsBadge = ends !== 'none' && endsLabel !== '';
  const storage = therapist.storage;
  const limit = isBlank(therapist.patient_limit_breakdown) ? '' : t('admin.therapist_details.patient_limit_hint', { limit: therapist.patient_limit_breakdown });

  return (
    <section aria-label={t('admin.therapist_details.key_facts')}>
      <StatGrid columns={4}>
        <StatCard variant="compact" tone="primary" icon={<Icon icon={UsersIcon} />} label={t('admin.therapist_details.total_patients')} value={formatCount(therapist.total_patients)} hint={limit} />
        <StatCard
          variant="compact"
          tone="primary"
          icon={<Icon icon={BanknoteIcon} />}
          label={t('admin.therapist_details.current_plan')}
          value={hasPlan ? therapist.subscription_plan : ''}
          emptyText={hasPlan ? undefined : t('admin.therapist_details.no_plan')}
          hint={hasStatus ? <Badge tone={subTone(therapist.subscription_status)}>{therapist.subscription_status}</Badge> : undefined}
        />
        <StatCard
          variant="compact"
          tone={ends === 'none' ? 'neutral' : endsTone(ends)}
          icon={<Icon icon={CalendarIcon} />}
          label={t('admin.therapist_details.subscription_ends')}
          value={ends === 'none' ? '' : dayOf(therapist.renewal_date)}
          emptyText={ends === 'none' ? t('admin.therapist_details.no_active_subscription') : undefined}
          hint={showEndsBadge ? <Badge tone={endsTone(ends)}>{endsLabel}</Badge> : undefined}
        />
        <StatCard
          variant="compact"
          tone={statTone(storage.status)}
          icon={<Icon icon={DatabaseIcon} />}
          label={t('admin.therapist_details.storage_used')}
          value={`${storage.used_percent}%`}
          hint={storage.used_label}
        >
          <Meter size="sm" value={storage.used_percent} tone={statTone(storage.status)} label={t('admin.therapist_details.storage_used')} valueText={storage.used_label} />
        </StatCard>
      </StatGrid>
    </section>
  );
}
