import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { DownloadIcon, Icon, SquarePenIcon } from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { Switch } from '@/components/common/Switch';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { Meter } from '@/components/common/Meter';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { EntityHeader } from '@/components/common/layout/EntityHeader';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { Page } from '@/components/common/layout/Page';
import { Tabs } from '@/components/common/Tabs';
import {
  useResendTherapistActivation,
  useSetTherapistActive,
  useStartTherapistExport,
  useTherapist,
  useUpdateTherapist,
  type ExportStatus,
  type UpdateTherapistFields,
} from '../../lib/api/admin/therapists';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { ActivityPanel } from './therapistDetails/ActivityPanel';
import { EditModal } from './therapistDetails/EditModal';
import { ProfilePanel } from './therapistDetails/ProfilePanel';
import { QuotaPanel } from './therapistDetails/QuotaPanel';
import { SubscriptionPanel } from './therapistDetails/SubscriptionPanel';
import { subTone } from './therapistDetails/shared';

type Tab = 'profile' | 'subscription' | 'quota' | 'activity';


const blankEdit = (): UpdateTherapistFields => ({
  first_name: '',
  middle_name: '',
  last_name: '',
  email: '',
  phone: '',
  date_of_birth: '',
  type: '',
  license_nb: '',
  clinic_address: '',
  password: '',
  password_confirmation: '',
});

/** "Queued — waiting to start…" while pending; the percent, step, patient count and ETA while generating. All values come from the export status. */
function ExportProgress({ status }: { status: ExportStatus }) {
  if (status.status === 'pending') {
    return (
      <Card title={t('admin.therapist_details.export_progress')}>
        <Text>{t('admin.therapist_details.queued_waiting_to_start')}</Text>
        <Meter value={0} label={t('admin.therapist_details.export_progress')} />
      </Card>
    );
  }

  const percent = status.progress_percent ?? 0;
  const eta = status.eta_seconds === null ? null : Math.max(1, Math.ceil(status.eta_seconds / 60));
  const parts = [
    status.current_step ? t('admin.therapist_details.export_step', { step: status.current_step }) : '',
    status.patients_processed !== null && status.total_patients ? t('admin.therapist_details.export_patients_done', { done: status.patients_processed, total: status.total_patients }) : '',
    eta !== null ? t('admin.therapist_details.export_minutes_remaining', { minutes: eta }) : t('admin.therapist_details.export_estimating'),
  ].filter((part) => part !== '');

  return (
    <Card title={t('admin.therapist_details.export_progress')}>
      <Text>
        <strong>{percent}%</strong> {parts.join(' ')}
      </Text>
      <Meter value={percent} label={t('admin.therapist_details.export_progress')} valueText={`${percent}%`} />
    </Card>
  );
}

export function TherapistDetailsPage() {
  const [params] = useSearchParams();
  const id = params.get('therapist_id') ?? '';
  const [tab, setTab] = useState<Tab>('profile');
  const [exportOpen, setExportOpen] = useState(false);

  const detail = useTherapist(id);
  const edit = useFormModal(useUpdateTherapist(id), { empty: blankEdit, variables: (fields) => fields });

  const row = detail.data;
  usePageMeta({
    title: row?.name || t('admin.therapist_details.therapist_details'),
    breadcrumbs: [
      { url: '/admin-dashboard/therapists', label: t('admin.therapist_details.therapists') },
      { url: null, label: row?.name || t('admin.therapist_details.therapist') },
    ],
  });

  const toggle = useSetTherapistActive();

  const resend = useResendTherapistActivation(id);

  const startExport = useStartTherapistExport(id);

  if (id === '') {
    return <Page><Text>{t('admin.therapist_details.therapist_not_found')}</Text></Page>;
  }

  return (
    <Page>
      <QueryBoundary query={detail} variant="detail">
        {(therapist) => {
          const exportStatus = therapist.export.status ?? null;
          const exportBusy = exportStatus === 'pending' || exportStatus === 'generating';
          return (
            <>
              <EntityHeader
                inline
                avatar={<Avatar alt={therapist.name} fallback={therapist.initials} tone="auto" />}
                title={therapist.name}
                meta={therapist.email}
                badges={(
                  <>
                    <Badge tone={therapist.is_active ? 'success' : 'danger'}>{therapist.account_status}</Badge>
                    {therapist.subscription_plan !== '' && therapist.subscription_status !== '' ? (
                      <Badge tone={subTone(therapist.subscription_status)}>{therapist.subscription_plan} · {therapist.subscription_status}</Badge>
                    ) : null}
                  </>
                )}
                actions={(
                  <span className="flex flex-wrap items-center gap-2">
                    <Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => edit.openWith({ ...therapist.edit, password: '', password_confirmation: '' })}>{t('admin.therapist_details.edit_therapist')}</Button>
                    {therapist.can_resend_activation ? (
                      <Button variant="secondary" disabled={resend.isPending} busy={resend.isPending} busyLabel={t('admin.therapist_details.sending')} onClick={() => resend.mutate()}>{t('admin.therapist_details.resend_activation_link')}</Button>
                    ) : null}
                    <Button type="button" variant="secondary" disabled={exportBusy} icon={<Icon icon={DownloadIcon} />} onClick={() => setExportOpen(true)}>
                      {exportBusy ? t('admin.therapist_details.export_in_progress') : t('admin.therapist_details.export_data')}
                    </Button>
                    <Switch checked={therapist.is_active} disabled={toggle.isPending} label={therapist.is_active ? t('admin.therapist_details.active') : t('admin.therapist_details.inactive')} onChange={(checked) => toggle.mutate({ id, active: checked })} />
                  </span>
                )}
              />

              {exportBusy ? <ExportProgress status={therapist.export} /> : null}

              <StatGrid>
                <StatCard label={t('admin.therapist_details.total_patients')} value={therapist.total_patients.toLocaleString()} />
                <StatCard label={t('admin.therapist_details.current_plan')} value={therapist.subscription_plan || '—'} />
              </StatGrid>

              <Tabs
                label={t('admin.therapist_details.therapist_detail_sections')}
                value={tab}
                onChange={(next) => setTab(next as Tab)}
                tabs={[
                  { id: 'profile', label: t('admin.therapist_details.profile') },
                  { id: 'subscription', label: t('admin.therapist_details.subscription') },
                  { id: 'quota', label: t('admin.therapist_details.quota') },
                  { id: 'activity', label: t('admin.therapist_details.activity') },
                ]}
              >
                {tab === 'profile' ? <ProfilePanel row={therapist} /> : null}
                {tab === 'subscription' ? <SubscriptionPanel id={id} row={therapist} /> : null}
                {tab === 'quota' ? <QuotaPanel id={id} row={therapist} /> : null}
                {tab === 'activity' ? <ActivityPanel id={id} row={therapist} /> : null}
              </Tabs>
            </>
          );
        }}
      </QueryBoundary>

      <EditModal form={edit} />

      <ConfirmModal
        title={t('admin.therapist_details.export_therapist_data')}
        subtitle={t('admin.therapist_details.generates_a_downloadable_archive_of_this_therapist_s')}
        dialogId="export-clinician-data"
        open={exportOpen}
        locked={startExport.isPending}
        onClose={() => { if (!startExport.isPending) setExportOpen(false); }}
        onConfirm={() => startExport.mutate(undefined, { onError: () => void detail.refetch(), onSettled: () => setExportOpen(false) })}
        confirmLabel={t('admin.therapist_details.start_export')}
        busy={startExport.isPending}
        busyLabel={t('admin.therapist_details.starting')}
        confirmDisabled={startExport.isPending}
      >
        <Text>{t('admin.therapist_details.start_a_full_data_export_for', { name: row?.name ?? '' })}</Text>
        <Text>{t('admin.therapist_details.this_runs_in_the_background_and_may_take_a')}</Text>
      </ConfirmModal>
    </Page>
  );
}
