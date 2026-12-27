import { useTableView } from './useTableView';
import { TherapistPreview } from './PersonPreview';
import { copyAdminValue } from '@/lib/admin/copy';
import { useListState } from '@/lib/admin/listState';
import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { useT } from '@/lib/i18n/I18nProvider';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { BanIcon, CheckIcon, CircleCheckIcon, ClipboardIcon, ClockIcon, EyeIcon, Icon, PlusIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FilterSelect } from '@/components/common/FilterSelect';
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
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { StatGrid } from '@/components/common/StatCard';
import { NoneText, StatusBadge } from '@/components/common/admin/StatusBadge';
import { Tooltip } from '@/components/common/Tooltip';
import { useDeleteTherapist, useSetTherapistActive, useTherapists, type TherapistFilters, type TherapistRow } from '../../lib/api/admin/therapists';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { TherapistCreateModal, useTherapistCreateForm } from './TherapistCreateModal';
import { t } from '@/lib/i18n/t';
import { formatCount } from '@/lib/admin/format';
import { isNoneValue, resolveStatus, statusTone } from '@/lib/admin/statusTone';
import { Ltr } from '@/components/common/Ltr';


/** The subscription cell: no subscription is muted text; a known status (Free trial, Expired) has the one map colour; a plan name keeps the server's tone. */
function SubscriptionPill({ subscription }: { subscription: TherapistRow['subscription'] }) {
  if (isNoneValue(subscription.label)) {
    return <NoneText />;
  }

  return resolveStatus(subscription.label) !== null ? <StatusBadge status={subscription.label} /> : <Badge tone={statusTone(subscription.variant)}>{subscription.label}</Badge>;
}

const PLAN_STATES = ['active', 'expiring', 'grace', 'read_only', 'cancelled'] as const;

const PLAN_STATE_TONE = { active: 'success', expiring: 'warning', grace: 'warning', read_only: 'danger', cancelled: 'neutral' } as const;

/** Where the plan stands and the time left, beside the plan name. */
function PlanState({ planState }: { planState: TherapistRow['plan_state'] }) {
  const t = useT().t;

  if (!planState || planState.state === 'none') {
    return null;
  }

  const time = planState.state === 'grace' ? 'grace_days_left' : planState.state === 'read_only' ? 'days_since_end' : 'days_left';

  return (
    <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
      <Badge tone={PLAN_STATE_TONE[planState.state]}>{t(`admin.therapists.state_${planState.state}`)}</Badge>
      <Text as="span" tone="muted" size="label">{t(`admin.therapists.${time}`, { count: planState.days ?? 0 })}</Text>
    </span>
  );
}

const accountStatus = (row: TherapistRow) => (row.is_active ? 'active' : 'suspended');

/** How long "Copied" shows after the copy button is pressed. */
const COPIED_MS = 2000;

const EMPTY: TherapistFilters = { search: '', status: 'all', planId: '', ending: 'all', page: 1, planState: 'all' };

export function TherapistsPage() {
  usePageMeta({ title: t('admin.therapists.therapists'), breadcrumbs: [{ url: null, label: t('admin.therapists.therapists') }] });

  // Every filter applies at once, and a new filter starts again at page one.
  const [params] = useSearchParams();
  const ending = params.get('ending') ?? '';
  const [applied, setApplied] = useListState<TherapistFilters>('applied', {
    ...EMPTY,
    planState: params.get('plan_state') === 'active' ? 'active' : 'all',
    ending: ['week', 'reminder', 'expired', 'current'].includes(ending) ? ending : 'all',
    status: params.get('status') === 'pending' ? 'pending' : 'all',
  });
  const change = (patch: Partial<TherapistFilters>) => setApplied((current) => ({ ...current, ...patch, page: 1 }));
  const navigate = useNavigate();
  const [copied, setCopied] = useState('');
  const [pendingDelete, setPendingDelete] = useState<{ id: string; name: string } | null>(null);
  const [pendingAccount, setPendingAccount] = useState<{ id: string; name: string; suspend: boolean } | null>(null);
  const activeCount = [applied.search.trim() !== '', applied.status !== 'all', applied.planId !== '', applied.ending !== 'all', (applied.planState ?? 'all') !== 'all'].filter(Boolean).length;
  const filtered = activeCount > 0;

  const list = useTherapists({ ...applied, search: applied.search.trim() });
  const create = useTherapistCreateForm(() => setApplied((current) => ({ ...current, page: 1 })));

  const toggle = useSetTherapistActive();

  const remove = useDeleteTherapist();

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const stats = list.data?.stats;

  const copyEmail = async (email: string) => {
    if (await copyAdminValue(email)) {
      setCopied(email);
      window.setTimeout(() => setCopied((current) => (current === email ? '' : current)), COPIED_MS);
    } else {
      setCopied('');
    }
  };

  const viewUrl = (row: TherapistRow) => `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}`;

  const [preview, setPreview] = useState<TherapistRow | null>(null);
  const actionsFor = (row: TherapistRow) => (
    <RowActions
      appearance="admin"
      label={row.name}
      primary={{ label: t('admin.therapists.view'), icon: <Icon icon={EyeIcon} />, to: viewUrl(row) }}
      items={[
        { label: t('admin.ui.quick_preview'), icon: <Icon icon={EyeIcon} />, onSelect: () => setPreview(row) },
        row.is_active
          ? { label: t('admin.therapists.suspend_account'), icon: <Icon icon={BanIcon} />, tone: 'danger', disabled: toggle.isPending, onSelect: () => setPendingAccount({ id: row.id, name: row.name, suspend: true }) }
          : { label: t('admin.therapists.activate_account'), icon: <Icon icon={CircleCheckIcon} />, disabled: toggle.isPending, onSelect: () => setPendingAccount({ id: row.id, name: row.name, suspend: false }) },
        { label: t('admin.therapists.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setPendingDelete({ id: row.id, name: row.name }) },
      ]}
    />
  );

  const columns: DataTableColumn<TherapistRow>[] = [
    {
      key: 'name',
      primary: true,
      header: t('admin.therapists.therapist_name'),
      render: (row) => <IdentityCell name={row.name} subtitle={row.type} initials={row.initials} to={viewUrl(row)} />,
    },
    { key: 'phone_display', header: t('admin.therapists.phone_number'), render: (row) => <Ltr>{row.phone_display}</Ltr> },
    {
      key: 'email',
      header: t('admin.therapists.email'),
      render: (row) => (
        <span className="flex min-w-0 items-center gap-2">
          <Text as="span" tone="inherit" size="inherit" truncate title={row.email}><Ltr>{row.email}</Ltr></Text>
          <Tooltip label={copied === row.email ? t('admin.therapists.copied') : t('admin.therapists.copy_email')}>
            <Button
              type="button"
              variant="ghost"
              size="md"
              iconOnly
              hitArea="md"
              icon={copied === row.email ? <Icon icon={CheckIcon} /> : <Icon icon={ClipboardIcon} />}
              onClick={() => void copyEmail(row.email)}
            >
              {copied === row.email ? t('admin.therapists.copied_email', { email: row.email }) : t('admin.therapists.copy_email_2', { email: row.email })}
            </Button>
          </Tooltip>
        </span>
      ),
    },
    {
      key: 'subscription',
      header: t('admin.therapists.subscription'),
      render: (row) => (
        <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
          <SubscriptionPill subscription={row.subscription} />
          <PlanState planState={row.plan_state} />
        </span>
      ),
    },
    {
      key: 'is_active',
      header: t('admin.therapists.account'),
      render: (row) => <StatusBadge status={accountStatus(row)} />,
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.therapists.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('Therapists', columns, 'xl');

  const activating = pendingAccount?.suspend === false;
  const accountVariant = activating ? 'confirm' : 'danger';

  return (
    <Page fill>
      <PageHeader
        title={t('admin.therapists.therapists')}
        subtitle={t('admin.therapists.manage_therapist_accounts_subscriptions_and_platform_access')}
        actions={<>{tableView.control}<Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{t('admin.therapists.add_therapist')}</Button></>}
      />

      <StatGrid columns="auto">
        <AdminStatCard
          pressed={activeCount === 0}
          onClick={() => setApplied(EMPTY)}
          actionLabel={t('admin.therapists.total_therapists')}
          tone="primary" loading={list.isPending} label={t('admin.therapists.total_therapists')} value={formatCount(stats?.total ?? 0)} helper={t('admin.therapists.all_therapists_on_the_platform')} icon={<Icon icon={UsersIcon} />} />
        <AdminStatCard
          pressed={applied.status === 'active'}
          onClick={() => change({ status: applied.status === 'active' ? 'all' : 'active' })}
          actionLabel={t('admin.therapists.active_therapists')}
          tone="success" loading={list.isPending} label={t('admin.therapists.active_therapists')} value={formatCount(stats?.active ?? 0)} helper={t('admin.therapists.accounts_currently_active')} icon={<Icon icon={CircleCheckIcon} />} />
        <AdminStatCard
          pressed={applied.ending === 'next30' && applied.status === 'active'}
          onClick={() => change(applied.ending === 'next30' && applied.status === 'active' ? { ending: 'all', status: 'all' } : { ending: 'next30', status: 'active' })}
          actionLabel={t('admin.therapists.expiring_soon')}
          tone="warning" loading={list.isPending} label={t('admin.therapists.expiring_soon')} value={formatCount(stats?.expiring_soon ?? 0)} helper={t('admin.therapists.subscriptions_expiring_within_30_days')} icon={<Icon icon={ClockIcon} />} />
      </StatGrid>

      <FilterBar
        stretch
        appearance="admin"
        activeCount={activeCount}
        search={{ value: applied.search, onChange: (value) => change({ search: value }), placeholder: t('admin.therapists.search_by_name_or_email'), debounceMs: 300 }}
        filters={
          <>
            <FilterSelect
              grow
              label={t('admin.therapists.filter_status')}
              defaultValue="all"
              value={applied.status}
              options={[
                { value: 'all', label: t('admin.therapists.all_account_statuses') },
                { value: 'active', label: t('admin.therapists.active') },
                { value: 'pending', label: t('admin.dashboard.pending_activations') },
                { value: 'suspended', label: t('admin.therapists.suspended') },
              ]}
              onChange={(value) => change({ status: value })}
            />
            <FilterSelect
              grow
              label={t('admin.therapists.filter_plan')}
              defaultValue=""
              value={applied.planId}
              options={[{ value: '', label: t('admin.therapists.all_plans') }, ...(list.data?.plans ?? []).map((plan) => ({ value: plan.id, label: plan.name }))]}
              onChange={(value) => change({ planId: value })}
            />
            <FilterSelect
              grow
              label={t('admin.therapists.filter_ending')}
              defaultValue="all"
              value={applied.ending}
              options={[
                { value: 'all', label: t('admin.therapists.any_time') },
                { value: 'expired', label: t('admin.dashboard.expired_subscriptions') },
                { value: 'current', label: t('admin.dashboard.active_subscriptions') },
                { value: 'reminder', label: t('admin.dashboard.expires_in_2_7_days') },
                { value: 'next30', label: t('admin.therapists.next_30_days') },
                { value: 'today', label: t('admin.therapists.ends_today') },
                { value: 'week', label: t('admin.therapists.ends_this_week') },
                { value: 'month', label: t('admin.therapists.ends_this_month') },
              ]}
              onChange={(value) => change({ ending: value })}
            />
            <FilterSelect
              grow
              label={t('admin.therapists.filter_plan_state')}
              defaultValue="all"
              value={applied.planState ?? 'all'}
              options={[
                { value: 'all', label: t('admin.therapists.all_plan_states') },
                ...PLAN_STATES.map((state) => ({ value: state, label: `${t(`admin.therapists.state_${state}`)} (${formatCount(list.data?.stats.states?.[state] ?? 0)})` })),
              ]}
              onChange={(value) => change({ planState: value })}
            />
          </>
        }
        active={filtered}
        onClear={() => setApplied(EMPTY)}
        busy={list.isFetching}
      />

      <DataTable
        appearance="admin"
        columns={tableView.columns} density={tableView.density}
        rows={rows}
        rowKey={(row) => row.id}
        onRowClick={(row) => navigate(viewUrl(row))}
        loading={list.isPending}
        refetching={(list.isFetching && !list.isPending) || toggle.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobileBelow="xl"
        mobile={(row) => (
          <ListRow
            title={row.name}
            meta={(
              <span className="flex min-w-0 flex-col gap-0.5">
                <span className="flex flex-wrap items-center gap-x-2 gap-y-1">{row.type}<SubscriptionPill subscription={row.subscription} /><PlanState planState={row.plan_state} /></span>
                <Text as="span" tone="inherit" truncate><Ltr>{row.email}</Ltr></Text>
                <Text as="span" tone="inherit"><Ltr>{row.phone_display}</Ltr></Text>
              </span>
            )}
            status={<StatusBadge status={accountStatus(row)} />}
            actions={actionsFor(row)}
            onClick={() => navigate(viewUrl(row))}
          />
        )}
        pagination={meta && meta.last_page > 1 ? { page: meta.current_page, lastPage: meta.last_page, total: meta.total, perPage: meta.per_page, onPage: (page) => setApplied((current) => ({ ...current, page })) } : undefined}
        empty={<EmptyState size="compact" icon={UsersIcon} title={t('admin.therapists.no_therapists_found')} description={t('admin.therapists.try_adjusting_your_filters_or_add_a_new')} />}
      />

      {preview?.id ? <TherapistPreview id={preview.id} name={preview.name} to={viewUrl(preview)} onClose={() => setPreview(null)} /> : null}

      <TherapistCreateModal form={create} countries={list.data?.phone_countries ?? []} />

      <ConfirmModal
        title={activating ? t('admin.therapists.activate_account') : t('admin.therapists.suspend_account')}
        dialogId={activating ? 'activate-therapist' : 'suspend-therapist'}
        variant={accountVariant}
        open={pendingAccount !== null}
        locked={toggle.isPending}
        onClose={() => {
          if (!toggle.isPending) setPendingAccount(null);
        }}
        onConfirm={() => {
          if (pendingAccount) {
            toggle.mutate({ id: pendingAccount.id, active: !pendingAccount.suspend }, { onSettled: () => setPendingAccount(null) });
          }
        }}
        confirmLabel={pendingAccount?.suspend === false ? t('admin.therapists.activate_account') : t('admin.therapists.suspend_account')}
        busy={toggle.isPending}
        busyLabel={pendingAccount?.suspend === false ? t('admin.therapists.activating') : t('admin.therapists.suspending')}
        confirmDisabled={toggle.isPending}
        impact={pendingAccount?.suspend === false ? t('admin.therapists.activate_impact') : t('admin.therapists.suspend_impact')}
      >
        <Text>{pendingAccount?.suspend === false ? t('admin.therapists.activate_question', { name: pendingAccount.name }) : t('admin.therapists.suspend_question', { name: pendingAccount?.name ?? '' })}</Text>
      </ConfirmModal>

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
