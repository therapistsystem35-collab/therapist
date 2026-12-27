import { useState } from 'react';
import { BellRingIcon, Icon, SendIcon, ShieldCheckIcon } from '@/components/common/icons';
import { Text } from '@/components/common/Text';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { ErrorState } from '@/components/common/ErrorState';
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { StatGrid } from '@/components/common/StatCard';
import { useTherapistActivity, type TherapistDetail } from '../../../lib/api/admin/therapists';
import { DateRangeFilter } from '@/components/common/DateRangeFilter';
import { t } from '@/lib/i18n/t';
import { formatCount } from '@/lib/admin/format';
import { valueOrDash } from './shared';
import { SplitPanels } from '@/components/common/layout/layout';

export function ActivityPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [period, setPeriod] = useState('monthly');
  const [applied, setApplied] = useState({ from: '', to: '' });
  const query = useTherapistActivity(id, period, applied);

  const periodValue = applied.from !== '' && applied.to !== '' ? 'custom' : period;

  const failed = query.isError && query.data === undefined;

  return (
    <SplitPanels ratio="wide-narrow">
      <Card title={t('admin.therapist_details.whatsapp_usage')} subtitle={t('admin.therapist_details.patient_facing_activation_links_and_appointment_reminders_sent')}>
        <div className="flex flex-col gap-4">
          <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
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
            <Text as="span" tone="muted">{query.data?.period_label ?? t('admin.therapist_details.this_month')}</Text>
          </div>
          {failed ? (
            <ErrorState size="compact" onRetry={() => void query.refetch()} retrying={query.isFetching} />
          ) : (
            <StatGrid columns="auto">
              <AdminStatCard tone="primary" icon={<Icon icon={SendIcon} />} loading={query.isPending} label={t('admin.therapist_details.total')} value={formatCount(query.data?.total ?? 0)} />
              <AdminStatCard tone="primary" icon={<Icon icon={ShieldCheckIcon} />} loading={query.isPending} label={t('admin.therapist_details.activation')} value={formatCount(query.data?.activation ?? 0)} />
              <AdminStatCard tone="primary" icon={<Icon icon={BellRingIcon} />} loading={query.isPending} label={t('admin.therapist_details.reminders')} value={formatCount(query.data?.reminders ?? 0)} />
            </StatGrid>
          )}
        </div>
      </Card>

      <Card title={t('admin.therapist_details.reminder_settings')} subtitle={t('admin.therapist_details.reminder_settings_description')}>
        <DescriptionList
          items={[
            { label: t('admin.therapist_details.reminder_timing'), value: valueOrDash(row.reminder_mode_label) },
            ...(row.reminder_mode === 'fixed_time' ? [{ label: t('admin.therapist_details.reminder_time'), value: valueOrDash(row.reminder_time_label) }] : []),
          ]}
        />
      </Card>
    </SplitPanels>
  );
}
