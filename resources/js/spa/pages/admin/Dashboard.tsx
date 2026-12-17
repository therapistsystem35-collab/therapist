import { Link } from 'react-router-dom';
import { useState, useSyncExternalStore } from 'react';
import {
  BanknoteIcon,
  ChevronRightIcon,
  RefreshCwIcon,
  CircleCheckIcon,
  ClipboardListIcon,
  ClockIcon,
  FileTextIcon,
  HeartIcon,
  Icon,
  type IconComponent,
  MessagesSquareIcon,
  ReceiptTextIcon,
  ServerIcon,
  SettingsIcon,
  SignalIcon,
  TriangleAlertIcon,
  UserPlusIcon,
  UsersIcon,
  UsersRoundIcon,
} from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { Button, ButtonLink } from '@/components/common/Button';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DataTable } from '@/components/common/DataTable';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatGrid, type StatTone } from '@/components/common/StatCard';
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { Text } from '@/components/common/Text';
import { ActivityFeed } from '@/components/common/ActivityFeed';
import { Inline, OrderedSection } from '@/components/common/layout/layout';
import { PulseDot } from '@/components/common/StatusDot';
import {
  useAdminDashboard,
  useOnlineAccounts,
  type AdminDashboard as DashboardPayload,
  type DashboardActivity as Activity,
  type DashboardAttention as Attention,
  type OnlineAccount,
} from '../../lib/api/admin/dashboard';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { statusTone, type AdminStatusKey } from '../../lib/admin/statusTone';
import { formatCount } from '../../lib/admin/format';

type AccountRow = OnlineAccount & { nb: number };
type Presence = {
  total: number;
  therapists: number;
  patients: number;
  admins: number;
  therapistIds: number[];
  adminIds: number[];
};

function subscribePresence(onChange: () => void): () => void {
  window.addEventListener('theralink:presence-online', onChange);
  return () => window.removeEventListener('theralink:presence-online', onChange);
}

function readPresence(): Presence | null {
  return window.__theralinkPresenceOnline ?? null;
}

function usePresence(): Presence | null {
  return useSyncExternalStore(subscribePresence, readPresence, () => null);
}

function SectionTitle({ id, children }: { id: string; children: string }) {
  return (
    <Text as="h2" id={id} size="base" weight="semibold">
      {children}
    </Text>
  );
}

/**
 * Admin portal home. Kit components own the look.
 */
export function AdminDashboard() {
  usePageMeta({ title: t('admin.dashboard.admin_dashboard'), breadcrumbs: [{ url: null, label: t('admin.dashboard.dashboard') }] });

  const dashboard = useAdminDashboard();

  const presence = usePresence();
  const connected = presence !== null;
  const online = presence ?? { total: 0, therapists: 0, patients: 0, admins: 0, therapistIds: [], adminIds: [] };

  const [sheetOpen, setSheetOpen] = useState(false);

  const accounts = useOnlineAccounts(online.adminIds, online.therapistIds, sheetOpen);

  const data = dashboard.data;
  const loading = dashboard.isPending;
  const accountRows: AccountRow[] = (accounts.data ?? []).map((row, index) => ({ ...row, nb: index + 1 }));
  const accountsFailed = accounts.isError && accounts.data === undefined;

  const header = (
    <PageHeader
      layout="admin"
      title={t('admin.dashboard.admin_dashboard')}
      actions={
        <>
          <ButtonLink to="/admin-dashboard/settings" variant="secondary" icon={<Icon icon={SettingsIcon} />}>{t('admin.dashboard.open_settings')}</ButtonLink>
          <Button type="button" variant="secondary" icon={<Icon icon={RefreshCwIcon} />} busy={dashboard.isFetching} onClick={() => void dashboard.refetch()}>
            {t('admin.ui.refresh_dashboard')}
          </Button>
        </>
      }
      subtitle={t('admin.dashboard.central_control_center_for_therapists_patients_billing_storage')}
    />
  );

  if (dashboard.isError && data === undefined) {
    return (
      <Page>
        {header}
        <ErrorState onRetry={() => void dashboard.refetch()} retrying={dashboard.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      {header}

      <Metrics data={data} loading={loading} online={online} connected={connected} onViewOnline={() => setSheetOpen(true)} />
      <div className="contents xl:grid xl:grid-cols-[minmax(0,1fr)_minmax(0,1.12fr)] xl:items-start xl:gap-4">
        <AttentionBlock stats={data?.attention_stats} loading={loading} />
        <div className="contents xl:grid xl:gap-4">
          <QuickActions />
          <RecentActivity items={data?.recent_activity} loading={loading} />
        </div>
      </div>

      <Drawer open={sheetOpen} title={t('admin.dashboard.online_accounts')} subtitle={t('admin.dashboard.admins_and_therapists_connected_now')} onClose={() => setSheetOpen(false)}>
        <DataTable
          appearance="admin"
          columns={[
            { key: 'nb', header: t('admin.dashboard.nb') },
            {
              key: 'name',
              primary: true,
              header: t('admin.dashboard.name'),
              render: (row) => (
                <span className="flex flex-wrap items-center gap-2">
                  <Text as="span" tone="inherit">{row.name}</Text>
                  {row.is_you ? <Badge tone="success">{t('admin.dashboard.you')}</Badge> : null}
                </span>
              ),
            },
            {
              key: 'role',
              header: t('admin.dashboard.role'),
              render: (row) => (row.role === 'admin' ? t('admin.dashboard.role_admin') : t('admin.dashboard.role_therapist')),
            },
          ]}
          rows={accountRows}
          rowKey={(row, index) => `${row.name}-${index}`}
          loading={accounts.isPending}
          refetching={accounts.isFetching && !accounts.isPending}
          error={accountsFailed}
          onRetry={() => void accounts.refetch()}
          empty={<EmptyState title={t('admin.dashboard.no_admins_or_therapists_connected')} icon={UsersIcon} size="compact" />}
        />
      </Drawer>
    </Page>
  );
}

/** Phones read what needs attention first; from 768px up the order is metrics, attention, quick actions, activity. Order only. */

function Metrics({
  data,
  loading,
  online,
  connected,
  onViewOnline,
}: {
  data: DashboardPayload | undefined;
  loading: boolean;
  online: Presence;
  connected: boolean;
  onViewOnline: () => void;
}) {
  const revenue = data?.monthly_revenue;
  const expiring = data?.subscription_stats.expiring_seven_days ?? 0;
  const hasPrior = revenue?.has_prior_data === true;

  return (
    <OrderedSection phoneOrder={2} stack labelledBy="ops-dash-stats-heading">
      <SectionTitle id="ops-dash-stats-heading">{t('admin.dashboard.key_metrics')}</SectionTitle>
      <StatGrid columns="auto">
        <AdminStatCard
          loading={loading}
          tone="primary"
          label={t('admin.dashboard.total_therapists')}
          to="/admin-dashboard/therapists"
          actionLabel={t('admin.dashboard.total_therapists')}
          value={formatCount(data?.therapist_stats.total ?? 0)}
          helper={t('admin.dashboard.across_all_clinics')}
          icon={<Icon icon={UsersIcon} size="md" />}
        />
        <AdminStatCard
          loading={loading}
          tone="primary"
          label={t('admin.dashboard.total_patients')}
          to="/admin-dashboard/patients"
          actionLabel={t('admin.dashboard.total_patients')}
          value={formatCount(data?.patient_stats.total ?? 0)}
          helper={t('admin.dashboard.value_active_value_2_disabled', { value: formatCount(data?.patient_stats.active ?? 0), value_2: formatCount(data?.patient_stats.disabled ?? 0) })}
          icon={<Icon icon={HeartIcon} size="md" />}
        />
        <AdminStatCard
          label={t('admin.dashboard.users_online')}
          onClick={onViewOnline}
          actionLabel={t('admin.dashboard.view_online_accounts')}
          value={connected ? formatCount(online.total) : ''}
          emptyText={
            connected ? undefined : (
              <Inline gap="2">
                <PulseDot />
                {t('admin.dashboard.connecting')}
              </Inline>
            )
          }
          helper={
            connected ? (
              <span className="flex flex-wrap items-center justify-between gap-x-2">
                <Text as="span" tone="inherit" size="inherit">
                  {t('admin.dashboard.live')} · {formatCount(online.therapists)}{t('admin.dashboard.therapists')}{' '}
                  {formatCount(online.patients)}{t('admin.dashboard.patients')}{formatCount(online.admins)}{t('admin.dashboard.admins')}
                </Text>
                <Text as="span" tone="inherit" size="inherit" weight="medium" aria-hidden="true">{t('admin.dashboard.view')}</Text>
              </span>
            ) : (
              t('admin.dashboard.waiting_for_live_updates')
            )
          }
          icon={<Icon icon={SignalIcon} size="md" />}
        />
        <AdminStatCard
          loading={loading}
          tone="success"
          label={t('admin.dashboard.active_subscriptions')}
          to="/admin-dashboard/therapists?ending=current"
          actionLabel={t('admin.dashboard.active_subscriptions')}
          value={formatCount(data?.subscription_stats.active_count ?? 0)}
          icon={<Icon icon={CircleCheckIcon} size="md" />}
        />
        {hasPrior && revenue.change_label !== null ? (
          <AdminStatCard
            loading={loading}
            label={t('admin.dashboard.monthly_revenue')}
            to="/admin-dashboard/billing"
            actionLabel={t('admin.dashboard.monthly_revenue')}
            value={revenue.current_label}
            helper={t('admin.dashboard.revenue_period')}
            delta={revenue.change_label}
            deltaPeriod={`${t('admin.dashboard.vs')}${revenue.prior_label}${t('admin.dashboard.prior_month')}`}
            tone={revenue.change_positive ? 'success' : 'danger'}
            icon={<Icon icon={BanknoteIcon} size="md" />}
          />
        ) : (
          <AdminStatCard
            loading={loading}
            label={t('admin.dashboard.monthly_revenue')}
            to="/admin-dashboard/billing"
            actionLabel={t('admin.dashboard.monthly_revenue')}
            value={revenue?.current_label ?? ''}
            helper={t('admin.dashboard.revenue_period_no_prior')}
            icon={<Icon icon={BanknoteIcon} size="md" />}
          />
        )}
        <AdminStatCard
          loading={loading}
          tone="primary"
          label={t('admin.dashboard.total_storage_used')}
          to="/admin-dashboard/storage"
          actionLabel={t('admin.dashboard.total_storage_used')}
          value={data?.storage_labels.total ?? ''}
          helper={t('admin.dashboard.average_avg_across_value_therapists', { average: data?.storage_labels.average ?? '', value: formatCount(data?.storage_therapist_count ?? 0) })}
          icon={<Icon icon={ServerIcon} size="md" />}
        />
        <AdminStatCard
          loading={loading}
          label={t('admin.dashboard.subscriptions_expiring_in_7_days')}
          to="/admin-dashboard/therapists?ending=reminder"
          actionLabel={t('admin.dashboard.subscriptions_expiring_in_7_days')}
          value={formatCount(expiring)}
          helper={
            <span className="flex flex-wrap items-center gap-2">
              <Text as="span" tone="inherit" size="inherit">{t('admin.dashboard.expires_in_2_7_days')}</Text>
              <StatusBadge status="expiring" />
            </span>
          }
          tone="warning"
          icon={<Icon icon={ClockIcon} size="md" />}
        />
        <AdminStatCard
          loading={loading}
          label={t('admin.dashboard.whatsapp_messages_24h')}
          value={formatCount(data?.whatsapp_stats.total ?? 0)}
          helper={t('admin.dashboard.value_activation_value_2_reminders', { value: formatCount(data?.whatsapp_stats.activation ?? 0), value_2: formatCount(data?.whatsapp_stats.reminders ?? 0) })}
          icon={<Icon icon={MessagesSquareIcon} size="md" />}
        />
      </StatGrid>
      {data?.therapist_stats.total === 0 ? (
        <EmptyState appearance="admin" title={t('admin.dashboard.no_therapists_yet')} description={t('admin.dashboard.add_your_first_from_therapist_management')} icon={UsersIcon} size="compact" />
      ) : null}
      {data?.patient_stats.total === 0 ? (
        <EmptyState appearance="admin" title={t('admin.dashboard.no_patients_yet')} description={t('admin.dashboard.they_will_appear_here_once_therapists_add')} icon={HeartIcon} size="compact" />
      ) : null}
      {connected && online.total === 0 ? <EmptyState appearance="admin" title={t('admin.dashboard.no_one_connected')} icon={SignalIcon} size="compact" /> : null}
    </OrderedSection>
  );
}

type AttentionCard = { key: keyof Attention; title: string; hint: string; status: AdminStatusKey; tone: StatTone; icon: IconComponent };

const attentionPages: Record<keyof Attention, string> = {
  expired_subscriptions: 'therapists?ending=expired',
  payment_alerts: 'billing',
  high_storage_users: 'storage',
  pending_activations: 'therapists?status=pending',
};

function AttentionBlock({ stats, loading }: { stats: Attention | undefined; loading: boolean }) {
  const cards: AttentionCard[] = [
    { key: 'expired_subscriptions', title: t('admin.dashboard.expired_subscriptions'), hint: t('admin.dashboard.expired_subscriptions_hint'), status: 'expired', tone: 'danger', icon: TriangleAlertIcon },
    { key: 'payment_alerts', title: t('admin.dashboard.payment_alerts'), hint: t('admin.dashboard.payment_alerts_hint'), status: 'overdue', tone: 'warning', icon: ReceiptTextIcon },
    { key: 'high_storage_users', title: t('admin.dashboard.high_storage_users'), hint: t('admin.dashboard.high_storage_users_hint'), status: 'storage_near_limit', tone: 'warning', icon: ServerIcon },
    { key: 'pending_activations', title: t('admin.dashboard.pending_activations'), hint: t('admin.dashboard.pending_activations_hint'), status: 'pending_activation', tone: 'warning', icon: UserPlusIcon },
  ];

  return (
    <OrderedSection phoneOrder={1} stack labelledBy="ops-dash-insights-heading">
      <Card title={<span id="ops-dash-insights-heading">{t('admin.dashboard.needs_attention')}</span>}>
        <div className="-my-3 divide-y">
          {cards.sort((a, b) => Number(!!stats?.[b.key]) - Number(!!stats?.[a.key])).map(card => {
            const count = stats?.[card.key] ?? 0;
            const raised = count > 0;
            const content = (
              <>
                <span aria-hidden="true" className={`hidden size-9 shrink-0 items-center justify-center rounded-lg sm:flex ${!raised ? 'bg-muted text-muted-foreground' : card.tone === 'danger' ? 'bg-destructive/10 text-destructive' : 'bg-warning/10 text-warning'}`}>
                  <Icon icon={card.icon} size="md" />
                </span>
                <span className="grid min-w-0 flex-1 gap-1">
                  <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold">
                    {card.title}{raised && <StatusBadge status={card.status} />}
                    <strong className="ms-auto text-lg font-bold tabular-nums">{loading ? '…' : formatCount(count)}</strong>
                  </span>
                  <span className="text-label text-muted-foreground"><bdi>{card.hint}</bdi></span>
                </span>
                {raised && <span className="text-muted-foreground group-hover:text-primary rtl:rotate-180"><Icon icon={ChevronRightIcon} /></span>}
              </>
            );
            const row = 'group -mx-4 flex items-center gap-3 px-4 py-3';
            return raised ? (
              <Link key={card.key} className={row + ' hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary'}
                to={`/admin-dashboard/${attentionPages[card.key]}`}>{content}</Link>
            ) : <div key={card.key} className={row} aria-busy={loading}>{content}</div>;
          })}
        </div>
      </Card>
    </OrderedSection>
  );
}

function RecentActivity({ items, loading }: { items: Activity[] | undefined; loading: boolean }) {
  return (
    <OrderedSection phoneOrder={3} labelledBy="ops-dash-activity-heading">
      <Card title={<span id="ops-dash-activity-heading">{t('admin.dashboard.recent_activity')}</span>}>
        {loading ? null : items === undefined || items.length === 0 ? (
          <EmptyState
            appearance="admin"
            title={t('admin.dashboard.no_activity_yet')}
            description={t('admin.dashboard.audit_events_will_appear_here_as_admins_and')}
            icon={ClipboardListIcon}
            size="compact"
          />
        ) : (
          <ActivityFeed
            items={items.map((item) => ({
              badge: <Badge tone={statusTone(item.badge_variant)}>{item.badge_label}</Badge>,
              text: item.text,
              meta: item.meta,
              time: item.time,
            }))}
          />
        )}
      </Card>
    </OrderedSection>
  );
}

function QuickActions() {
  const links: Array<{ to: string; label: string; icon: IconComponent }> = [
    { to: '/admin-dashboard/therapists', label: t('admin.dashboard.review_therapists'), icon: UsersRoundIcon },
    { to: '/admin-dashboard/billing', label: t('admin.dashboard.view_billing'), icon: BanknoteIcon },
    { to: '/admin-dashboard/system-errors', label: t('admin.dashboard.system_errors'), icon: TriangleAlertIcon },
    { to: '/admin-dashboard/system-activity', label: t('admin.dashboard.system_activity'), icon: FileTextIcon },
  ];

  return (
    <OrderedSection phoneOrder={1} stack labelledBy="ops-dash-quick-heading">
      <h2 id="ops-dash-quick-heading" className="sr-only">{t('admin.dashboard.quick_actions')}</h2>
      <div className="grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-2 2xl:grid-cols-4">
        {links.map((link) => (
          <ButtonLink key={link.to} to={link.to} variant="secondary" size="sm" icon={<Icon icon={link.icon} />}>
            {link.label}
          </ButtonLink>
        ))}
      </div>
    </OrderedSection>
  );
}
