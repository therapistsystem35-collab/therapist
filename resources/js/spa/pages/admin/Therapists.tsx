import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { useNavigate } from 'react-router-dom';
import { CheckIcon, CircleCheckIcon, ClipboardIcon, ClockIcon, EyeIcon, Icon, PlusIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Switch } from '@/components/common/Switch';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FilterBar } from '@/components/common/FilterBar';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { useDeleteTherapist, useSetTherapistActive, useTherapists, type TherapistFilters, type TherapistRow } from '../../lib/api/admin/therapists';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { TherapistCreateModal, useTherapistCreateForm } from './TherapistCreateModal';
import { t } from '@/lib/i18n/t';
import { formatCount } from './analyticsFormat';
import { Ltr } from '@/components/common/Ltr';


const EMPTY: TherapistFilters = { search: '', status: 'all', planId: '', ending: 'all', page: 1 };

export function TherapistsPage() {
  usePageMeta({ title: t('admin.therapists.therapists'), breadcrumbs: [{ url: null, label: t('admin.therapists.therapists') }] });

  // Every filter applies at once, and a new filter starts again at page one.
  const [applied, setApplied] = useState(EMPTY);
  const change = (patch: Partial<TherapistFilters>) => setApplied((current) => ({ ...current, ...patch, page: 1 }));
  const navigate = useNavigate();
  const [copied, setCopied] = useState('');
  const [pendingDelete, setPendingDelete] = useState<{ id: string; name: string } | null>(null);
  const filtered = applied.search.trim() !== '' || applied.status !== 'all' || applied.planId !== '' || applied.ending !== 'all';

  const list = useTherapists({ ...applied, search: applied.search.trim() });
  const create = useTherapistCreateForm(() => setApplied((current) => ({ ...current, page: 1 })));

  const toggle = useSetTherapistActive();

  const remove = useDeleteTherapist();

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const stats = list.data?.stats;

  const copyEmail = async (email: string) => {
    try {
      await navigator.clipboard.writeText(email);
      setCopied(email);
      window.setTimeout(() => setCopied((current) => (current === email ? '' : current)), 1600);
    } catch {
      setCopied('');
    }
  };

  const viewUrl = (row: TherapistRow) => `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}`;

  const actionsFor = (row: TherapistRow) => (
    <RowActions
      label={row.name}
      primary={{ label: t('admin.therapists.view'), icon: <Icon icon={EyeIcon} />, to: viewUrl(row) }}
      items={[{ label: t('admin.therapists.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setPendingDelete({ id: row.id, name: row.name }) }]}
    />
  );

  const columns: DataTableColumn<TherapistRow>[] = [
    {
      key: 'name',
      header: t('admin.therapists.therapist_name'),
      render: (row) => <IdentityCell name={row.name} subtitle={row.type} initials={row.initials} to={viewUrl(row)} />,
    },
    { key: 'phone_display', header: t('admin.therapists.phone_number'), render: (row) => <Ltr>{row.phone_display}</Ltr> },
    {
      key: 'email',
      header: t('admin.therapists.email'),
      render: (row) => (
        <span className="flex items-center gap-2">
          <span title={row.email}><Ltr>{row.email}</Ltr></span>
          <Button
            type="button"
            variant="ghost"
            size="sm"
            iconOnly
            title={copied === row.email ? t('admin.therapists.copied') : t('admin.therapists.copy_email')}
            aria-label={copied === row.email ? t('admin.therapists.copied_email', { email: row.email }) : t('admin.therapists.copy_email_2', { email: row.email })}
            icon={copied === row.email ? <Icon icon={CheckIcon} /> : <Icon icon={ClipboardIcon} />}
            onClick={() => void copyEmail(row.email)}
          />
        </span>
      ),
    },
    {
      key: 'subscription',
      header: t('admin.therapists.subscription'),
      render: (row) => <Badge tone={row.subscription.variant}>{row.subscription.label}</Badge>,
    },
    {
      key: 'is_active',
      header: t('admin.therapists.active'),
      render: (row) => (
        <Switch checked={row.is_active} disabled={toggle.isPending} label={row.is_active ? t('admin.therapists.on') : t('admin.therapists.off')} onChange={() => toggle.mutate({ id: row.id, active: !row.is_active })} />
      ),
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.therapists.actions')}</span>,
      align: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.therapists.therapists')} subtitle={t('admin.therapists.manage_therapist_accounts_subscriptions_and_platform_access')} />

      <StatGrid>
        <StatCard accent tone="primary" loading={list.isPending} label={t('admin.therapists.total_therapists')} value={formatCount(stats?.total ?? 0)} hint={t('admin.therapists.all_therapists_on_the_platform')} icon={<Icon icon={UsersIcon} />} />
        <StatCard accent tone="success" loading={list.isPending} label={t('admin.therapists.active_therapists')} value={formatCount(stats?.active ?? 0)} hint={t('admin.therapists.accounts_currently_active')} icon={<Icon icon={CircleCheckIcon} />} />
        <StatCard accent tone="warning" loading={list.isPending} label={t('admin.therapists.expiring_soon')} value={formatCount(stats?.expiring_soon ?? 0)} hint={t('admin.therapists.subscriptions_expiring_within_30_days')} icon={<Icon icon={ClockIcon} />} />
      </StatGrid>

      <FilterBar
        search={{ value: applied.search, onChange: (value) => change({ search: value }), placeholder: t('admin.therapists.search_by_name_or_email'), debounceMs: 300 }}
        filters={
          <>
            <FilterSelect
              label={t('admin.therapists.filter_status')}
              value={applied.status}
              options={[
                { value: 'all', label: t('admin.therapists.all_account_statuses') },
                { value: 'active', label: t('admin.therapists.active') },
                { value: 'suspended', label: t('admin.therapists.suspended') },
              ]}
              onChange={(value) => change({ status: value })}
            />
            <FilterSelect
              label={t('admin.therapists.filter_plan')}
              value={applied.planId}
              options={[{ value: '', label: t('admin.therapists.all_plans') }, ...(list.data?.plans ?? []).map((plan) => ({ value: plan.id, label: plan.name }))]}
              onChange={(value) => change({ planId: value })}
            />
            <FilterSelect
              label={t('admin.therapists.filter_ending')}
              value={applied.ending}
              options={[
                { value: 'all', label: t('admin.therapists.any_time') },
                { value: 'today', label: t('admin.therapists.ends_today') },
                { value: 'week', label: t('admin.therapists.ends_this_week') },
                { value: 'month', label: t('admin.therapists.ends_this_month') },
              ]}
              onChange={(value) => change({ ending: value })}
            />
          </>
        }
        active={filtered}
        onClear={() => setApplied(EMPTY)}
        busy={list.isFetching}
        actions={<Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{t('admin.therapists.add_therapist')}</Button>}
      />

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        onRowClick={(row) => navigate(viewUrl(row))}
        loading={list.isPending}
        refetching={(list.isFetching && !list.isPending) || toggle.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobile={(row) => <ListRow title={row.name} meta={`${row.type} · ${row.subscription.label}`} actions={actionsFor(row)} onClick={() => navigate(viewUrl(row))} />}
        pagination={meta && meta.last_page > 1 ? { page: meta.current_page, lastPage: meta.last_page, onPage: (page) => setApplied((current) => ({ ...current, page })) } : undefined}
        empty={<EmptyState size="compact" icon={UsersIcon} title={t('admin.therapists.no_therapists_found')} description={t('admin.therapists.try_adjusting_your_filters_or_add_a_new')} />}
      />

      <TherapistCreateModal form={create} countries={list.data?.phone_countries ?? []} />

      <ConfirmModal
        title={t('admin.therapists.delete_therapist')}
        subtitle={t('admin.therapists.this_cannot_be_undone')}
        dialogId="delete-therapist"
        open={pendingDelete !== null}
        locked={remove.isPending}
        onClose={() => {
          if (!remove.isPending) setPendingDelete(null);
        }}
        onConfirm={() => {
          if (pendingDelete) {
            remove.mutate(pendingDelete.id, {
              onSuccess: () => setApplied((current) => ({ ...current, page: 1 })),
              onSettled: () => setPendingDelete(null),
            });
          }
        }}
        confirmLabel={t('admin.therapists.delete_therapist_2')}
        busy={remove.isPending}
        busyLabel={t('admin.therapists.deleting')}
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <Text>{t('admin.therapists.are_you_sure_you_want_to_delete', { name: pendingDelete?.name ?? '' })}</Text>
        <Text>{t('admin.therapists.the_therapist_profile_subscriptions_and_all_related_records')}</Text>
      </ConfirmModal>
    </Page>
  );
}
