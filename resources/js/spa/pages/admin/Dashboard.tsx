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
import { Button } from '@/components/common/Button';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { Grid } from '@/components/common/layout/layout';
import { DataTable } from '@/components/common/DataTable';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatCard, StatGrid, type StatTone } from '@/components/common/StatCard';
import { Text } from '@/components/common/Text';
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
import { statusTone } from '../../lib/admin/statusTone';

type AccountRow = OnlineAccount & { nb: number };
type Presence = {
  total: number;
  therapists: number;
  patients: number;
  admins: number;
  therapistIds: number[];
  adminIds: number[];
};

function formatNumber(value: number): string {
  return new Intl.NumberFormat('en-US').format(value);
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
      <div className="grid gap-4 lg:grid-cols-2">
        <RecentActivity items={data?.recent_activity} loading={loading} />
        <QuickActions />
      </div>

      <Drawer open={sheetOpen} title={t('admin.dashboard.online_accounts')} subtitle={t('admin.dashboard.admins_and_therapists_connected_now')} onClose={() => setSheetOpen(false)}>
        <DataTable
          columns={[
            { key: 'nb', header: t('admin.dashboard.nb') },
            {
              key: 'name',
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
              <Text as="span" tone="inherit">
                {connected ? t('admin.dashboard.live') : t('admin.dashboard.connecting')} · {formatNumber(online.therapists)}{t('admin.dashboard.therapists')}{' '}
                {formatNumber(online.patients)}{t('admin.dashboard.patients')}{formatNumber(online.admins)}{t('admin.dashboard.admins')}</Text>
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
          hint={
            <span className="flex flex-wrap items-center gap-2">
              <Text as="span" tone="inherit">{t('admin.dashboard.expires_in_2_7_days')}</Text>
              <Badge tone="warning">{t('admin.dashboard.action')}</Badge>
            </span>
          }
          tone="warning"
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
    { key: 'payment_alerts', title: t('admin.dashboard.payment_alerts'), hint: t('admin.dashboard.payment_alerts_hint'), badge: t('admin.dashboard.review'), tone: 'warning', icon: ReceiptTextIcon },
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
              <span className="flex items-start justify-between gap-2">
                <Text as="span" tone="inherit">{card.title}</Text>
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

function RecentActivity({ items, loading }: { items: Activity[] | undefined; loading: boolean }) {
  return (
    <section className="flex flex-col gap-3" aria-labelledby="ops-dash-activity-heading">
      <SectionTitle id="ops-dash-activity-heading">{t('admin.dashboard.recent_activity')}</SectionTitle>
      {loading ? null : items === undefined || items.length === 0 ? (
        <EmptyState
          title={t('admin.dashboard.no_activity_yet')}
          description={t('admin.dashboard.audit_events_will_appear_here_as_admins_and')}
          icon={ClipboardListIcon}
          size="compact"
        />
      ) : (
        <BoxList>
          {items.map((item, index) => (
            <BoxRow
              key={`${item.text}-${index}`}
              variant="muted"
              trailing={(
                <div className="flex flex-col items-end gap-2">
                  <Text as="p" size="caption" tone="muted">{item.time}</Text>
                  <Badge tone={statusTone(item.badge_variant)}>{item.badge_label}</Badge>
                </div>
              )}
            >
              <Text as="p" size="sm" weight="medium">{item.text}</Text>
              <Text as="p" size="caption" tone="muted">{item.meta}</Text>
            </BoxRow>
          ))}
        </BoxList>
      )}
    </section>
  );
}

function QuickActions() {
  const links: Array<{ to: string; label: string; icon: IconComponent }> = [
    { to: '/admin-dashboard/therapists', label: t('admin.dashboard.review_therapists'), icon: UsersRoundIcon },
    { to: '/admin-dashboard/billing', label: t('admin.dashboard.view_billing'), icon: BanknoteIcon },
    { to: '/admin-dashboard/system-errors', label: t('admin.dashboard.system_errors'), icon: TriangleAlertIcon },
    { to: '/admin-dashboard/system-activity', label: t('admin.dashboard.system_activity'), icon: FileTextIcon },
    { to: '/admin-dashboard/settings', label: t('admin.dashboard.open_settings'), icon: SettingsIcon },
  ];

  return (
    <section className="flex flex-col gap-3" aria-labelledby="ops-dash-quick-heading">
      <SectionTitle id="ops-dash-quick-heading">{t('admin.dashboard.quick_actions')}</SectionTitle>
      <Grid>
        {links.map((link) => (
          <BoxList key={link.to}>
            <BoxRow to={link.to} chevron leading={<Icon icon={link.icon} size="md" />}>
              <Text as="span" tone="inherit" weight="medium">{link.label}</Text>
            </BoxRow>
          </BoxList>
        ))}
      </Grid>
    </section>
  );
}
