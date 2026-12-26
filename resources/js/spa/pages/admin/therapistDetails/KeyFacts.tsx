import { BanknoteIcon, CalendarIcon, DatabaseIcon, Icon, UsersIcon } from '@/components/common/icons';
import { Badge } from '@/components/common/Badge';
import { Meter } from '@/components/common/Meter';
import { PeopleFact, PeopleSummary } from '@/components/common/admin/PeopleSummary';
import type { TherapistDetail } from '../../../lib/api/admin/therapists';
import { formatCount } from '@/lib/admin/format';
import { t } from '@/lib/i18n/t';
import { dayOf, endsBadgeLabel, endsTone, isBlank, subTone } from './shared';
import { AdminMutedValue } from '@/components/common/admin/AdminLayout';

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
      <PeopleSummary columns={4}>
        <PeopleFact tone="primary" icon={<Icon icon={UsersIcon} />} label={t('admin.therapist_details.total_patients')} value={formatCount(therapist.total_patients)} hint={limit} />
        <PeopleFact
          tone="primary"
          icon={<Icon icon={BanknoteIcon} />}
          label={t('admin.therapist_details.current_plan')}
          value={hasPlan ? therapist.subscription_plan : <AdminMutedValue>{t('admin.therapist_details.no_plan')}</AdminMutedValue>}
          hint={hasStatus ? <Badge tone={subTone(therapist.subscription_status)}>{therapist.subscription_status}</Badge> : undefined}
        />
        <PeopleFact
          tone={ends === 'none' ? 'neutral' : endsTone(ends)}
          icon={<Icon icon={CalendarIcon} />}
          label={t('admin.therapist_details.subscription_ends')}
          value={ends === 'none' ? <AdminMutedValue>{t('admin.therapist_details.no_active_subscription')}</AdminMutedValue> : dayOf(therapist.renewal_date)}
          hint={showEndsBadge ? <Badge tone={endsTone(ends)}>{endsLabel}</Badge> : undefined}
        />
        <PeopleFact
          tone={statTone(storage.status)}
          icon={<Icon icon={DatabaseIcon} />}
          label={t('admin.therapist_details.storage_used')}
          value={`${storage.used_percent}%`}
          hint={storage.used_label}
        >
          <Meter size="sm" value={storage.used_percent} tone={statTone(storage.status)} label={t('admin.therapist_details.storage_used')} valueText={storage.used_label} />
        </PeopleFact>
      </PeopleSummary>
    </section>
  );
}
