import { Icon, DownloadIcon } from '@/components/common/icons';
import { Card } from '@/components/common/Card';
import { Inline, Spread } from '@/components/common/layout/layout';
import { Meter } from '@/components/common/Meter';
import { Text } from '@/components/common/Text';
import type { ExportStatus } from '../../../lib/api/admin/therapists';
import { t } from '@/lib/i18n/t';

/** Export progress: always three lines, so the 3s poll never shifts the layout. Queued while pending; the percent, patients and ETA while generating. */
export function ExportProgress({ status }: { status: ExportStatus }) {
  const pending = status.status === 'pending';
  const percent = pending ? 0 : status.progress_percent ?? 0;
  const eta = status.eta_seconds === null ? null : Math.max(1, Math.ceil(status.eta_seconds / 60));
  const parts = pending
    ? [t('admin.therapist_details.queued_waiting_to_start')]
    : [
        status.current_step ?? '',
        status.patients_processed !== null && status.total_patients ? t('admin.therapist_details.export_patients_progress', { done: status.patients_processed, total: status.total_patients }) : '',
        eta !== null ? t('admin.therapist_details.export_eta', { minutes: eta }) : t('admin.therapist_details.export_estimating_time'),
      ].filter((part) => part !== '');

  return (
    <Card tone="primary">
      <div className="flex flex-col gap-2">
        <Spread>
          <Inline gap="2"><Icon icon={DownloadIcon} />{t('admin.therapist_details.export_progress')}</Inline>
          <Text as="span" size="inherit" tone="inherit" tabular>{percent}%</Text>
        </Spread>
        <Meter value={percent} label={t('admin.therapist_details.export_progress')} valueText={`${percent}%`} />
        <Text size="caption" tone="muted">{parts.join(' · ')}</Text>
      </div>
    </Card>
  );
}
