import { useState } from 'react';
import { Text } from '@/components/common/Text';
import {
  BanIcon,
  CircleCheckIcon,
  DownloadIcon,
  Icon,
  SendIcon,
  SquarePenIcon,
} from '@/components/common/icons';
import { useSearchParams } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { FillOnPhone } from '@/components/common/layout/layout';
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
} from '../../lib/api/admin/therapists';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { ActivityPanel } from './therapistDetails/ActivityPanel';
import { EditModal } from './therapistDetails/EditModal';
import { HeaderFacts } from './therapistDetails/HeaderFacts';
import { ExportProgress } from './therapistDetails/ExportProgress';
import { KeyFacts } from './therapistDetails/KeyFacts';
import { ProfilePanel } from './therapistDetails/ProfilePanel';
import { QuotaPanel } from './therapistDetails/QuotaPanel';
import { SubscriptionPanel } from './therapistDetails/SubscriptionPanel';
import { blankEdit } from './therapistDetails/shared';

const TABS = ['profile', 'subscription', 'quota', 'activity'] as const;
type Tab = (typeof TABS)[number];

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
      <Page fill>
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
    <Page fill>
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
                    <FillOnPhone>
                      <Button type="button" variant="secondary" touch icon={<Icon icon={SquarePenIcon} />} onClick={() => edit.openWith({ ...therapist.edit, password: '', password_confirmation: '' })}>{t('admin.therapist_details.edit_therapist')}</Button>
                    </FillOnPhone>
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
                appearance="record"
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
