import { useState, useSyncExternalStore } from 'react';
import {
  BanknoteIcon,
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
  UserPlusIcon,
  UsersIcon,
  UsersRoundIcon,
} from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { Stack } from '@/components/common/layout/layout';
import { Button } from '@/components/common/Button';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DataTable } from '@/components/common/DataTable';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { List, ListRow } from '@/components/common/List';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Skeleton } from '@/components/common/Skeleton';
import { StatCard, StatGrid, type StatTone } from '@/components/common/StatCard';
import { Text } from '@/components/common/Text';
import { PanelLink } from '../../lib/navigation/PanelLink';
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

type AccountRow = OnlineAccount & { nb: number };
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

/** What a card holds while the dashboard loads: two quiet bars, nothing a person could read as a result. */
function CardPlaceholder() {
  return (
    <div aria-hidden="true">
      <Stack gap="2">
        <Skeleton width="lg" />
        <Skeleton width="lg" />
      </Stack>
    </div>
  );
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
      title={t('admin.dashboard.admin_dashboard')}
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
      <AttentionBlock stats={data?.attention_stats} loading={loading} />
      <Lower activity={data?.recent_activity} loading={loading} />

      <Drawer open={sheetOpen} title={t('admin.dashboard.online_accounts')} subtitle={t('admin.dashboard.admins_and_therapists_connected_now')} onClose={() => setSheetOpen(false)}>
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

  return (
    <section className="flex flex-col gap-3" aria-labelledby="ops-dash-stats-heading">
      <SectionTitle id="ops-dash-stats-heading">{t('admin.dashboard.key_metrics')}</SectionTitle>
      <StatGrid>
        <StatCard
          loading={loading}
          label={t('admin.dashboard.total_therapists')}
          value={formatNumber(data?.therapist_stats.total ?? 0)}
          hint={t('admin.dashboard.across_all_clinics')}
          icon={<Icon icon={UsersIcon} size="md" />}
        />
        <StatCard
          loading={loading}
          label={t('admin.dashboard.total_patients')}
          value={formatNumber(data?.patient_stats.total ?? 0)}
          hint={t('admin.dashboard.value_active_value_2_disabled', { value: formatNumber(data?.patient_stats.active ?? 0), value_2: formatNumber(data?.patient_stats.disabled ?? 0) })}
          icon={<Icon icon={HeartIcon} size="md" />}
        />
        <StatCard
          label={t('admin.dashboard.users_online')}
          value={formatNumber(online.total)}
          hint={
            <span className="flex flex-col items-start gap-2">
              <span>
                {connected ? t('admin.dashboard.live') : t('admin.dashboard.connecting')} · {formatNumber(online.therapists)}{t('admin.dashboard.therapists')}{' '}
                {formatNumber(online.patients)}{t('admin.dashboard.patients')}{formatNumber(online.admins)}{t('admin.dashboard.admins')}</span>
              <Button type="button" variant="secondary" size="sm" onClick={onViewOnline} aria-label={t('admin.dashboard.view_online_accounts')}>{t('admin.dashboard.view')}</Button>
            </span>
          }
          icon={<Icon icon={SignalIcon} size="md" />}
        />
        <StatCard
          loading={loading}
          label={t('admin.dashboard.active_subscriptions')}
          value={formatNumber(data?.subscription_stats.active_count ?? 0)}
          icon={<Icon icon={CircleCheckIcon} size="md" />}
        />
        <StatCard
          loading={loading}
          label={t('admin.dashboard.monthly_revenue')}
          value={revenue?.current_label ?? ''}
          delta={revenue?.has_prior_data ? revenue.change_label : null}
          tone={revenue?.has_prior_data ? (revenue.change_positive ? 'success' : 'danger') : 'neutral'}
          hint={revenue?.has_prior_data ? `${t('admin.dashboard.vs')}${revenue.prior_label}${t('admin.dashboard.prior_month')}` : t('admin.dashboard.no_prior_month_data_yet')}
          icon={<Icon icon={BanknoteIcon} size="md" />}
        />
        <StatCard
          loading={loading}
          label={t('admin.dashboard.total_storage_used')}
          value={data?.storage_labels.total ?? ''}
          hint={t('admin.dashboard.average_avg_across_value_therapists', { average: data?.storage_labels.average ?? '', value: formatNumber(data?.storage_therapist_count ?? 0) })}
          icon={<Icon icon={ServerIcon} size="md" />}
        />
        <StatCard
          loading={loading}
          label={t('admin.dashboard.subscriptions_expiring_in_7_days')}
          value={formatNumber(expiring)}
          hint={t('admin.dashboard.expires_in_2_7_days')}
          tone={expiring > 0 ? 'warning' : 'neutral'}
          icon={<Icon icon={ClockIcon} size="md" />}
        />
        <StatCard
          loading={loading}
          label={t('admin.dashboard.whatsapp_messages_24h')}
          value={formatNumber(data?.whatsapp_stats.total ?? 0)}
          hint={t('admin.dashboard.value_activation_value_2_reminders', { value: formatNumber(data?.whatsapp_stats.activation ?? 0), value_2: formatNumber(data?.whatsapp_stats.reminders ?? 0) })}
          icon={<Icon icon={MessagesSquareIcon} size="md" />}
        />
      </StatGrid>
      {data?.therapist_stats.total === 0 ? (
        <EmptyState title={t('admin.dashboard.no_therapists_yet')} description={t('admin.dashboard.add_your_first_from_therapist_management')} icon={UsersIcon} size="compact" />
      ) : null}
      {data?.patient_stats.total === 0 ? (
        <EmptyState title={t('admin.dashboard.no_patients_yet')} description={t('admin.dashboard.they_will_appear_here_once_therapists_add')} icon={HeartIcon} size="compact" />
      ) : null}
      {connected && online.total === 0 ? <EmptyState title={t('admin.dashboard.no_one_connected')} icon={SignalIcon} size="compact" /> : null}
    </section>
  );
}

function AttentionBlock({ stats, loading }: { stats: Attention | undefined; loading: boolean }) {
  const cards: Array<{ key: keyof Attention; title: string; hint: string; badge: string; tone: StatTone & BadgeTone; icon: IconComponent }> = [
    { key: 'expired_subscriptions', title: t('admin.dashboard.expired_subscriptions'), hint: t('admin.dashboard.expired_subscriptions_hint'), badge: t('admin.dashboard.urgent'), tone: 'danger', icon: TriangleAlertIcon },
    { key: 'payment_alerts', title: t('admin.dashboard.payment_alerts'), hint: t('admin.dashboard.payment_alerts_hint'), badge: t('admin.dashboard.review'), tone: 'warning', icon: BanknoteIcon },
    { key: 'high_storage_users', title: t('admin.dashboard.high_storage_users'), hint: t('admin.dashboard.high_storage_users_hint'), badge: t('admin.dashboard.monitor'), tone: 'neutral', icon: ServerIcon },
    { key: 'pending_activations', title: t('admin.dashboard.pending_activations'), hint: t('admin.dashboard.pending_activations_hint'), badge: t('admin.dashboard.new'), tone: 'success', icon: UserPlusIcon },
  ];

  return (
    <section className="flex flex-col gap-3" aria-labelledby="ops-dash-insights-heading">
      <SectionTitle id="ops-dash-insights-heading">{t('admin.dashboard.needs_attention')}</SectionTitle>
      <StatGrid>
        {cards.map((card) => (
          <StatCard
            key={card.key}
            loading={loading}
            label={
              <span className="flex flex-wrap items-center justify-between gap-2">
                <span>{card.title}</span>
                <Badge tone={card.tone}>{card.badge}</Badge>
              </span>
            }
            value={formatNumber(stats?.[card.key] ?? 0)}
            hint={card.hint}
            tone={card.tone}
            icon={<Icon icon={card.icon} size="md" />}
          />
        ))}
      </StatGrid>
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

function Lower({ activity, loading }: { activity: Activity[] | undefined; loading: boolean }) {
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card title={t('admin.dashboard.recent_activity')}>
        {loading || activity === undefined ? (
          <CardPlaceholder />
        ) : activity.length === 0 ? (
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
        <List label={t('admin.dashboard.quick_actions')}>
          {QUICK.map((link) => (
            <ListRow key={link.to} leading={<Icon icon={link.icon} size="md" />} title={<PanelLink to={link.to}>{link.label}</PanelLink>} />
          ))}
        </List>
      </Card>
    </div>
  );
}
