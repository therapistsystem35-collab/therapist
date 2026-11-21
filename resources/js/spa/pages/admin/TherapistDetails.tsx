import { useState } from 'react';
import { Text } from '@/components/common/Text';
import {
  BanIcon,
  BanknoteIcon,
  CalendarIcon,
  CircleCheckIcon,
  DatabaseIcon,
  DownloadIcon,
  Icon,
  SendIcon,
  SquarePenIcon,
  UsersIcon,
} from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { Meter } from '@/components/common/Meter';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { MoreActionsMenu } from '@/components/common/admin/MoreActionsMenu';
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
  type TherapistDetail,
  type UpdateTherapistFields,
} from '../../lib/api/admin/therapists';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { formatCount } from '@/lib/admin/format';
import { ActivityPanel } from './therapistDetails/ActivityPanel';
import { EditModal } from './therapistDetails/EditModal';
import { HeaderFacts } from './therapistDetails/HeaderFacts';
import { ProfilePanel } from './therapistDetails/ProfilePanel';
import { QuotaPanel } from './therapistDetails/QuotaPanel';
import { SubscriptionPanel } from './therapistDetails/SubscriptionPanel';
import { dayOf, endsBadgeLabel, endsTone, isBlank, subTone } from './therapistDetails/shared';

const TABS = ['profile', 'subscription', 'quota', 'activity'] as const;
type Tab = (typeof TABS)[number];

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

/** Export progress: always three lines, so the 3s poll never shifts the layout. Queued while pending; the percent, patients and ETA while generating. */
function ExportProgress({ status }: { status: ExportStatus }) {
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
        <div className="flex items-center justify-between gap-3 text-sm font-semibold">
          <span className="inline-flex items-center gap-2"><Icon icon={DownloadIcon} />{t('admin.therapist_details.export_progress')}</span>
          <span className="tabular-nums">{percent}%</span>
        </div>
        <Meter value={percent} label={t('admin.therapist_details.export_progress')} valueText={`${percent}%`} />
        <Text size="caption" tone="muted">{parts.join(' · ')}</Text>
      </div>
    </Card>
  );
}

const statTone = (status: string) => (status === 'full' ? 'danger' : status === 'warning' ? 'warning' : 'success');

/** Four tiles from the detail payload, on every tab. */
function KeyFacts({ therapist }: { therapist: TherapistDetail }) {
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

export function TherapistDetailsPage() {
  const [params, setParams] = useSearchParams();
  const id = params.get('therapist_id') ?? '';
  const requestedTab = params.get('tab');
  const tab: Tab = TABS.find((item) => item === requestedTab) ?? 'profile';
  const openTab = (next: string) => {
    setParams((current) => {
      const copy = new URLSearchParams(current);
      if (next === 'profile') copy.delete('tab');
      else copy.set('tab', next);
      return copy;
    }, { replace: true });
  };
  const [exportOpen, setExportOpen] = useState(false);
  // The dialog keeps the action it was opened for, so it does not flip when the refetch changes `is_active`.
  const [account, setAccount] = useState<{ open: boolean; suspend: boolean }>({ open: false, suspend: true });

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
    return (
      <Page>
        <EmptyState
          size="compact"
          title={t('admin.therapist_details.therapist_not_found')}
          description={t('admin.therapist_details.therapist_not_found_description')}
          action={<ButtonLink to="/admin-dashboard/therapists" variant="secondary">{t('admin.therapist_details.back_to_therapists_list')}</ButtonLink>}
        />
      </Page>
    );
  }

  const suspending = account.suspend;

  return (
    <Page>
      <QueryBoundary query={detail} variant="detail">
        {(therapist) => {
          const exportStatus = therapist.export.status ?? null;
          const exportBusy = exportStatus === 'pending' || exportStatus === 'generating';
          return (
            <>
              <EntityHeader
                layout="identity"
                avatar={<Avatar size="md" alt={therapist.name} fallback={therapist.initials} tone="auto" />}
                title={therapist.name}
                badges={<Badge dot tone={therapist.is_active ? 'success' : 'danger'}>{therapist.is_active ? t('admin.therapist_details.active') : t('admin.therapist_details.suspended')}</Badge>}
                meta={<HeaderFacts therapist={therapist} />}
                actions={(
                  <>
                    <span className="flex min-w-0 flex-1 *:w-full lg:flex-none lg:*:w-auto">
                      <Button type="button" variant="secondary" touch icon={<Icon icon={SquarePenIcon} />} onClick={() => edit.openWith({ ...therapist.edit, password: '', password_confirmation: '' })}>{t('admin.therapist_details.edit_therapist')}</Button>
                    </span>
                    <MoreActionsMenu
                      label={t('admin.therapist_details.more_actions')}
                      items={[
                        ...(therapist.can_resend_activation
                          ? [{ label: resend.isPending ? t('admin.therapist_details.sending') : t('admin.therapist_details.resend_activation_link'), icon: <Icon icon={SendIcon} />, disabled: resend.isPending, onSelect: () => resend.mutate() }]
                          : []),
                        { label: exportBusy ? t('admin.therapist_details.export_in_progress') : t('admin.therapist_details.export_data'), icon: <Icon icon={DownloadIcon} />, disabled: exportBusy, onSelect: () => setExportOpen(true) },
                        therapist.is_active
                          ? { label: t('admin.therapist_details.suspend_account'), icon: <Icon icon={BanIcon} />, tone: 'danger' as const, disabled: toggle.isPending, onSelect: () => setAccount({ open: true, suspend: true }) }
                          : { label: t('admin.therapist_details.activate_account'), icon: <Icon icon={CircleCheckIcon} />, disabled: toggle.isPending, onSelect: () => setAccount({ open: true, suspend: false }) },
                      ]}
                    />
                  </>
                )}
              />

              {exportBusy ? <ExportProgress status={therapist.export} /> : null}

              <KeyFacts therapist={therapist} />

              <Tabs
                label={t('admin.therapist_details.therapist_detail_sections')}
                value={tab}
                onChange={openTab}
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
        title={suspending ? t('admin.therapist_details.suspend_account') : t('admin.therapist_details.activate_account')}
        dialogId={suspending ? 'suspend-therapist' : 'activate-therapist'}
        variant={suspending ? 'danger' : 'confirm'}
        open={account.open}
        locked={toggle.isPending}
        onClose={() => { if (!toggle.isPending) setAccount((current) => ({ ...current, open: false })); }}
        onConfirm={() => toggle.mutate({ id, active: !suspending }, { onSettled: () => setAccount((current) => ({ ...current, open: false })) })}
        confirmLabel={suspending ? t('admin.therapist_details.suspend_account') : t('admin.therapist_details.activate_account')}
        busy={toggle.isPending}
        busyLabel={suspending ? t('admin.therapist_details.suspending') : t('admin.therapist_details.activating')}
        confirmDisabled={toggle.isPending}
      >
        <Text>{suspending ? t('admin.therapist_details.suspend_account_question', { name: row?.name ?? '' }) : t('admin.therapist_details.activate_account_question', { name: row?.name ?? '' })}</Text>
        <Text>{suspending ? t('admin.therapist_details.suspend_account_effect') : t('admin.therapist_details.activate_account_effect')}</Text>
      </ConfirmModal>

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
