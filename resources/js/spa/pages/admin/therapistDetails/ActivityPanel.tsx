import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { ErrorState } from '@/components/common/ErrorState';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { useTherapistActivity, type TherapistDetail } from '../../../lib/api/admin/therapists';
import { DateRangeFilter } from '@/components/common/DateRangeFilter';
import { t } from '@/lib/i18n/t';

export function ActivityPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [period, setPeriod] = useState('monthly');
  const [applied, setApplied] = useState({ from: '', to: '' });
  const query = useTherapistActivity(id, period, applied);

  const periodValue = applied.from !== '' && applied.to !== '' ? 'custom' : period;

  return (
    <Card title={t('admin.therapist_details.whatsapp_usage')} subtitle={t('admin.therapist_details.patient_facing_activation_links_and_appointment_reminders_sent')}>
      <div className="flex flex-col gap-4">
        <Text>{query.data?.period_label ?? t('admin.therapist_details.this_month')}</Text>
        <DescriptionList
          items={[
            { label: t('admin.therapist_details.reminder_timing'), value: row.reminder_mode_label },
            ...(row.reminder_mode === 'fixed_time' ? [{ label: t('admin.therapist_details.reminder_time'), value: row.reminder_time_label || '—' }] : []),
          ]}
        />
        <DateRangeFilter
          value={periodValue}
          onChange={(next) => {
            if (next === 'custom') {
              setPeriod('custom');
              return;
            }
            setPeriod(next);
            setApplied({ from: '', to: '' });
          }}
          options={[
            { value: 'daily', label: t('admin.therapist_details.day') },
            { value: 'weekly', label: t('admin.therapist_details.week') },
            { value: 'monthly', label: t('admin.therapist_details.month') },
            { value: 'yearly', label: t('admin.therapist_details.year') },
          ]}
          range={applied}
          onRange={(range) => setApplied(range)}
          onClear={() => { setPeriod('monthly'); setApplied({ from: '', to: '' }); }}
        />
        {query.isError && query.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void query.refetch()} retrying={query.isFetching} />
        ) : (
          <StatGrid>
            <StatCard loading={query.isPending} label={t('admin.therapist_details.total')} value={query.data?.total ?? 0} />
            <StatCard loading={query.isPending} label={t('admin.therapist_details.activation')} value={query.data?.activation ?? 0} />
            <StatCard loading={query.isPending} label={t('admin.therapist_details.reminders')} value={query.data?.reminders ?? 0} />
          </StatGrid>
        )}
      </div>
    </Card>
  );
}
