import { useState, useSyncExternalStore } from 'react';
import {
  BanknoteIcon,
  ChevronRightIcon,
  CircleCheckIcon,
  ClipboardListIcon,
  ClockIcon,
  FileTextIcon,
  HeartIcon,
  Icon,
  type IconComponent,
  MessagesSquareIcon,
  ServerIcon,
  SettingsIcon,
  SignalIcon,
  TriangleAlertIcon,
  UsersIcon,
  UsersRoundIcon,
} from '@/components/common/icons';
import { useQuery } from '@tanstack/react-query';
import { Page } from '@/components/common/layout/Page';
import { Button } from '@/components/common/Button';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DataTable } from '@/components/common/DataTable';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { List, ListRow } from '@/components/common/List';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

type Stats = { total: number; active: number; expiring_soon: number };
type PatientStats = { total: number; active: number; disabled: number };
type SubscriptionStats = { active_count: number; expiring_seven_days: number };
type Revenue = {
  current_label: string;
  prior_label: string;
  has_prior_data: boolean;
  change_label: string | null;
  change_positive: boolean;
};
type Attention = {
  expired_subscriptions: number;
  payment_alerts: number;
  high_storage_users: number;
  pending_activations: number;
};
type Whatsapp = { activation: number; reminders: number; total: number };
type Activity = { text: string; meta: string; time: string; badge_label: string; badge_variant: string };
type DashboardPayload = {
  therapist_stats: Stats;
  patient_stats: PatientStats;
  subscription_stats: SubscriptionStats;
  monthly_revenue: Revenue;
  attention_stats: Attention;
  whatsapp_stats: Whatsapp;
  recent_activity: Activity[];
  storage_labels: { total: string; average: string };
  storage_therapist_count: number;
};
type OnlineAccount = { name: string; role: string; is_you: boolean; nb: number };
type Presence = {
  total: number;
  therapists: number;
  patients: number;
  admins: number;
  therapistIds: number[];
  adminIds: number[];
};

const BADGES = new Set(['success', 'danger', 'warning', 'neutral']);

function formatNumber(value: number): string {
  return new Intl.NumberFormat('en-US').format(value);
}

function badgeTone(variant: string): BadgeTone {
  return BADGES.has(variant) ? (variant as BadgeTone) : 'neutral';
}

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

/**
 * Admin portal home. Kit components own the look.
 */
export function AdminDashboard() {
  usePageMeta({ title: t('admin.dashboard.admin_dashboard'), breadcrumbs: [{ url: null, label: t('admin.dashboard.dashboard') }] });

  const dashboard = useQuery({
    queryKey: queryKeys.admin.dashboard,
    queryFn: async () => (await api.get<{ data: DashboardPayload }>('/admin/dashboard')).data.data,
  });

  const presence = usePresence();
  const connected = presence !== null;
  const online = presence ?? { total: 0, therapists: 0, patients: 0, admins: 0, therapistIds: [], adminIds: [] };

  const [sheetOpen, setSheetOpen] = useState(false);

  const accounts = useQuery({
    queryKey: queryKeys.admin.onlineAccounts(online.adminIds, online.therapistIds),
    enabled: sheetOpen,
    queryFn: async () =>
      (
        await api.post<{ data: OnlineAccount[] }>('/admin/dashboard/online-accounts', {
          ids: [...online.adminIds, ...online.therapistIds],
        })
      ).data.data,
  });

  const data = dashboard.data;
  const loading = dashboard.isPending;
  const accountRows: OnlineAccount[] = (accounts.data ?? []).map((row, index) => ({ ...row, nb: index + 1 }));
  const accountsFailed = accounts.isError && accounts.data === undefined;

  const header = (
    <PageHeader
      title={t('admin.dashboard.admin_dashboard')}
      subtitle={t('admin.dashboard.central_control_center_for_therapists_patients_billing_storage')}
    />
  );

  if (dashboard.isError && dashboard.data === undefined) {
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

      <div className="min-w-0 w-full">
        <SectionOverlay show={loading} message={t('admin.dashboard.loading_dashboard')} />
        {data ? (
          <div className="flex flex-col gap-6">
            <Metrics data={data} online={online} connected={connected} onViewOnline={() => setSheetOpen(true)} />
            <AttentionBlock stats={data.attention_stats} />
            <Lower activity={data.recent_activity} />
          </div>
        ) : null}
      </div>

      <Drawer open={sheetOpen} title={t('admin.dashboard.online_accounts')} onClose={() => setSheetOpen(false)}>
        <div className="flex flex-col gap-3">
          <p>{t('admin.dashboard.admins_and_therapists_connected_now')}</p>
          {accounts.isFetching && !accountsFailed ? <p>{t('admin.dashboard.loading')}</p> : null}
          {accountsFailed ? <ErrorState size="compact" onRetry={() => void accounts.refetch()} retrying={accounts.isFetching} /> : null}
          {!accounts.isFetching && !accountsFailed && accountRows.length === 0 ? (
            <EmptyState title={t('admin.dashboard.no_admins_or_therapists_connected')} icon={UsersIcon} size="compact" />
          ) : null}
          {!accounts.isFetching && accountRows.length > 0 ? (
            <DataTable
              columns={[
                { key: 'nb', header: t('admin.dashboard.nb') },
                {
                  key: 'name',
                  header: t('admin.dashboard.name'),
                  render: (row) => (
                    <span className="flex flex-wrap items-center gap-2">
                      <span>{row.name}</span>
                      {row.is_you ? <Badge tone="success">{t('admin.dashboard.you')}</Badge> : null}
                    </span>
                  ),
                },
                {
                  key: 'role',
                  header: t('admin.dashboard.role'),
                  render: (row) => (row.role === 'admin' ? 'Admin' : 'Therapist'),
                },
              ]}
              rows={accountRows}
              rowKey={(row, index) => `${row.name}-${index}`}
            />
          ) : null}
        </div>
      </Drawer>
    </Page>
  );
}

function Metrics({
  data,
  online,
  connected,
  onViewOnline,
}: {
  data: DashboardPayload;
  online: Presence;
  connected: boolean;
  onViewOnline: () => void;
}) {
  return (
    <section className="flex flex-col gap-3" aria-labelledby="ops-dash-stats-heading">
      <h2 id="ops-dash-stats-heading">{t('admin.dashboard.key_metrics')}</h2>
      <StatGrid>
        <StatCard
          label={t('admin.dashboard.total_therapists')}
          value={formatNumber(data.therapist_stats.total)}
          delta={t('admin.dashboard.across_all_clinics')}
          icon={<Icon icon={UsersIcon} size="md" />}
        />
        <StatCard
          label={t('admin.dashboard.total_patients')}
          value={formatNumber(data.patient_stats.total)}
          delta={t('admin.dashboard.value_active_value_2_disabled', { value: formatNumber(data.patient_stats.active), value_2: formatNumber(data.patient_stats.disabled) })}
          icon={<Icon icon={HeartIcon} size="md" />}
        />
        <StatCard
          label={t('admin.dashboard.users_online')}
          value={formatNumber(online.total)}
          delta={
            <span className="flex flex-col gap-2">
              <span>
                {connected ? t('admin.dashboard.live') : t('admin.dashboard.connecting')} · {formatNumber(online.therapists)}{t('admin.dashboard.therapists')}{' '}
                {formatNumber(online.patients)}{t('admin.dashboard.patients')}{formatNumber(online.admins)}{t('admin.dashboard.admins')}</span>
              <Button type="button" variant="secondary" size="sm" onClick={onViewOnline} aria-label={t('admin.dashboard.view_online_accounts')}>{t('admin.dashboard.view')}</Button>
            </span>
          }
          icon={<Icon icon={SignalIcon} size="md" />}
        />
        <StatCard
          label={t('admin.dashboard.active_subscriptions')}
          value={formatNumber(data.subscription_stats.active_count)}
          icon={<Icon icon={CircleCheckIcon} size="md" />}
        />
        <StatCard
          label={t('admin.dashboard.monthly_revenue')}
          value={data.monthly_revenue.current_label}
          delta={
            data.monthly_revenue.has_prior_data ? (
              <span className="flex flex-wrap items-center gap-2">
                <span>{t('admin.dashboard.vs')}{data.monthly_revenue.prior_label}{t('admin.dashboard.prior_month')}</span>
                <Badge tone={data.monthly_revenue.change_positive ? 'success' : 'danger'}>{data.monthly_revenue.change_label}</Badge>
              </span>
            ) : (
              t('admin.dashboard.no_prior_month_data_yet')
            )
          }
          icon={<Icon icon={BanknoteIcon} size="md" />}
        />
        <StatCard
          label={t('admin.dashboard.total_storage_used')}
          value={data.storage_labels.total}
          delta={t('admin.dashboard.average_avg_across_value_therapists', { average: data.storage_labels.average, value: formatNumber(data.storage_therapist_count) })}
          icon={<Icon icon={ServerIcon} size="md" />}
        />
        <StatCard
          label={t('admin.dashboard.subscriptions_expiring_in_7_days')}
          value={formatNumber(data.subscription_stats.expiring_seven_days)}
          delta={
            <span className="flex flex-wrap items-center gap-2">
              <span>{t('admin.dashboard.expires_in_2_7_days')}</span>
              <Badge tone="warning">{t('admin.dashboard.action')}</Badge>
            </span>
          }
          icon={<Icon icon={ClockIcon} size="md" />}
        />
        <StatCard
          label={t('admin.dashboard.whatsapp_messages_24h')}
          value={formatNumber(data.whatsapp_stats.total)}
          delta={t('admin.dashboard.value_activation_value_2_reminders', { value: formatNumber(data.whatsapp_stats.activation), value_2: formatNumber(data.whatsapp_stats.reminders) })}
          icon={<Icon icon={MessagesSquareIcon} size="md" />}
        />
      </StatGrid>
      {data.therapist_stats.total === 0 ? (
        <EmptyState title={t('admin.dashboard.no_therapists_yet')} description={t('admin.dashboard.add_your_first_from_therapist_management')} icon={UsersIcon} size="compact" />
      ) : null}
      {data.patient_stats.total === 0 ? (
        <EmptyState title={t('admin.dashboard.no_patients_yet')} description={t('admin.dashboard.they_will_appear_here_once_therapists_add')} icon={HeartIcon} size="compact" />
      ) : null}
      {connected && online.total === 0 ? <EmptyState title={t('admin.dashboard.no_one_connected')} icon={SignalIcon} size="compact" /> : null}
    </section>
  );
}

function AttentionBlock({ stats }: { stats: Attention }) {
  const cards = [
    ['Expired subscriptions', 'danger', 'Urgent', stats.expired_subscriptions, 'Accounts past renewal date — follow up to avoid access loss.'],
    ['Payment alerts', 'warning', 'Review', stats.payment_alerts, 'Failed or overdue charges recorded in the last 48 hours.'],
    ['High storage users', 'neutral', 'Monitor', stats.high_storage_users, 'Therapists at 80% or more of their allocated quota.'],
    ['Pending activations', 'success', 'New', stats.pending_activations, 'Therapists who have not completed their first login yet.'],
  ] as const;

  return (
    <section className="flex flex-col gap-3" aria-labelledby="ops-dash-insights-heading">
      <h2 id="ops-dash-insights-heading">{t('admin.dashboard.needs_attention')}</h2>
      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
        {cards.map(([title, tone, badge, value, hint]) => (
          <Card
            key={title}
            title={
              <span className="flex flex-wrap items-center justify-between gap-2">
                <span>{title}</span>
                <Badge tone={tone}>{badge}</Badge>
              </span>
            }
            subtitle={hint}
          >
            <p>{formatNumber(value)}</p>
          </Card>
        ))}
      </div>
    </section>
  );
}

const QUICK: Array<{ to: string; label: string; icon: IconComponent }> = [
  { to: '/admin-dashboard/therapists', get label() { return t('admin.dashboard.review_therapists'); }, icon: UsersRoundIcon },
  { to: '/admin-dashboard/billing', get label() { return t('admin.dashboard.view_billing'); }, icon: BanknoteIcon },
  { to: '/admin-dashboard/system-errors', get label() { return t('admin.dashboard.system_errors'); }, icon: TriangleAlertIcon },
  { to: '/admin-dashboard/system-activity', get label() { return t('admin.dashboard.system_activity'); }, icon: FileTextIcon },
  { to: '/admin-dashboard/settings', get label() { return t('admin.dashboard.open_settings'); }, icon: SettingsIcon },
];

function Lower({ activity }: { activity: Activity[] }) {
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card title={t('admin.dashboard.recent_activity')}>
        {activity.length === 0 ? (
          <EmptyState
            title={t('admin.dashboard.no_activity_yet')}
            description={t('admin.dashboard.audit_events_will_appear_here_as_admins_and')}
            icon={ClipboardListIcon}
            size="compact"
          />
        ) : (
          <List label={t('admin.dashboard.recent_activity')}>
            {activity.map((item, index) => (
              <ListRow
                key={`${item.time}-${index}`}
                title={item.text}
                meta={item.meta}
                trailing={
                  <span className="flex flex-col items-end gap-1">
                    <span>{item.time}</span>
                    <Badge tone={badgeTone(item.badge_variant)}>{item.badge_label}</Badge>
                  </span>
                }
              />
            ))}
          </List>
        )}
      </Card>

      <Card title={t('admin.dashboard.quick_actions')}>
        <div className="flex flex-col gap-2">
          {QUICK.map((link) => (
            <PanelLink key={link.to} to={link.to}>
              <span className="flex w-full items-center gap-3">
                <link.icon width={20} height={20} aria-hidden="true" />
                <span className="min-w-0 w-full">{link.label}</span>
                <Icon icon={ChevronRightIcon} />
              </span>
            </PanelLink>
          ))}
        </div>
      </Card>
    </div>
  );
}
