import { useEffect, useState, type ComponentType, type SVGProps } from 'react';
import {
  BanknotesIcon,
  ChatBubbleLeftRightIcon,
  CheckCircleIcon,
  ChevronRightIcon,
  ClockIcon,
  Cog6ToothIcon,
  DocumentTextIcon,
  ExclamationTriangleIcon,
  HeartIcon,
  ServerStackIcon,
  SignalIcon,
  UserGroupIcon,
  UsersIcon,
  ClipboardDocumentListIcon,
} from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import { Page } from '../../components/ui/Page';
import { Button } from '../../components/ui/Button';
import { Badge, type BadgeTone } from '../../components/ui/Badge';
import { Card } from '../../components/ui/Card';
import { DataTable } from '../../components/ui/DataTable';
import { Drawer } from '../../components/ui/Drawer';
import { EmptyState } from '../../components/ui/EmptyState';
import { List, ListRow } from '../../components/ui/List';
import { PageHeader } from '../../components/ui/PageHeader';
import { StatCard, StatGrid } from '../../components/ui/StatCard';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';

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

function usePresence(): Presence | null {
  const [detail, setDetail] = useState<Presence | null>(window.__theralinkPresenceOnline ?? null);

  useEffect(() => {
    const onPresence = (event: Event) => {
      const next = (event as CustomEvent<Presence>).detail;
      if (next && typeof next === 'object') {
        setDetail(next);
      }
    };
    window.addEventListener('theralink:presence-online', onPresence);
    if (window.__theralinkPresenceOnline) {
      setDetail(window.__theralinkPresenceOnline);
    }
    return () => window.removeEventListener('theralink:presence-online', onPresence);
  }, []);

  return detail;
}

/**
 * Admin portal home. Kit components own the look.
 */
export function AdminDashboard() {
  usePageMeta({ title: 'Admin Dashboard', breadcrumbs: [{ url: null, label: 'Dashboard' }] });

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

  return (
    <Page>
      <PageHeader
        title="Admin Dashboard"
        subtitle="Central control center for therapists, patients, billing, storage, and platform health."
      />

      <div className="min-w-0 w-full">
        <SectionOverlay show={loading} message="Loading dashboard…" />
        {data ? (
          <div className="flex flex-col gap-6">
            <Metrics data={data} online={online} connected={connected} onViewOnline={() => setSheetOpen(true)} />
            <AttentionBlock stats={data.attention_stats} />
            <Lower activity={data.recent_activity} />
          </div>
        ) : null}
      </div>

      <Drawer open={sheetOpen} title="Online accounts" onClose={() => setSheetOpen(false)}>
        <div className="flex flex-col gap-3">
          <p>Admins and therapists connected now</p>
          {accounts.isFetching ? <p>Loading…</p> : null}
          {!accounts.isFetching && accountRows.length === 0 ? (
            <EmptyState title="No admins or therapists connected" icon={UsersIcon} size="compact" />
          ) : null}
          {!accounts.isFetching && accountRows.length > 0 ? (
            <DataTable
              columns={[
                { key: 'nb', header: 'Nb' },
                {
                  key: 'name',
                  header: 'Name',
                  render: (row) => (
                    <span className="flex flex-wrap items-center gap-2">
                      <span>{row.name}</span>
                      {row.is_you ? <Badge tone="success">You</Badge> : null}
                    </span>
                  ),
                },
                {
                  key: 'role',
                  header: 'Role',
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
      <h2 id="ops-dash-stats-heading">Key metrics</h2>
      <StatGrid>
        <StatCard
          label="Total therapists"
          value={formatNumber(data.therapist_stats.total)}
          delta="Across all clinics"
          icon={<UsersIcon width={20} height={20} />}
        />
        <StatCard
          label="Total patients"
          value={formatNumber(data.patient_stats.total)}
          delta={`${formatNumber(data.patient_stats.active)} active · ${formatNumber(data.patient_stats.disabled)} disabled`}
          icon={<HeartIcon width={20} height={20} />}
        />
        <StatCard
          label="Users online"
          value={formatNumber(online.total)}
          delta={
            <span className="flex flex-col gap-2">
              <span>
                {connected ? 'Live' : 'Connecting…'} · {formatNumber(online.therapists)} therapists ·{' '}
                {formatNumber(online.patients)} patients · {formatNumber(online.admins)} admins
              </span>
              <Button type="button" variant="secondary" size="sm" onClick={onViewOnline} aria-label="View online accounts">
                View
              </Button>
            </span>
          }
          icon={<SignalIcon width={20} height={20} />}
        />
        <StatCard
          label="Active subscriptions"
          value={formatNumber(data.subscription_stats.active_count)}
          icon={<CheckCircleIcon width={20} height={20} />}
        />
        <StatCard
          label="Monthly revenue"
          value={data.monthly_revenue.current_label}
          delta={
            data.monthly_revenue.has_prior_data ? (
              <span className="flex flex-wrap items-center gap-2">
                <span>vs. {data.monthly_revenue.prior_label} prior month</span>
                <Badge tone={data.monthly_revenue.change_positive ? 'success' : 'danger'}>{data.monthly_revenue.change_label}</Badge>
              </span>
            ) : (
              'No prior-month data yet'
            )
          }
          icon={<BanknotesIcon width={20} height={20} />}
        />
        <StatCard
          label="Total storage used"
          value={data.storage_labels.total}
          delta={`${data.storage_labels.average} avg · Across ${formatNumber(data.storage_therapist_count)} therapists`}
          icon={<ServerStackIcon width={20} height={20} />}
        />
        <StatCard
          label="Subscriptions expiring in 7 days"
          value={formatNumber(data.subscription_stats.expiring_seven_days)}
          delta={
            <span className="flex flex-wrap items-center gap-2">
              <span>Expires in 2–7 days</span>
              <Badge tone="warning">Action</Badge>
            </span>
          }
          icon={<ClockIcon width={20} height={20} />}
        />
        <StatCard
          label="WhatsApp messages (24h)"
          value={formatNumber(data.whatsapp_stats.total)}
          delta={`${formatNumber(data.whatsapp_stats.activation)} activation · ${formatNumber(data.whatsapp_stats.reminders)} reminders`}
          icon={<ChatBubbleLeftRightIcon width={20} height={20} />}
        />
      </StatGrid>
      {data.therapist_stats.total === 0 ? (
        <EmptyState title="No therapists yet" description="Add your first from Therapist Management." icon={UsersIcon} size="compact" />
      ) : null}
      {data.patient_stats.total === 0 ? (
        <EmptyState title="No patients yet" description="They will appear here once therapists add them." icon={HeartIcon} size="compact" />
      ) : null}
      {connected && online.total === 0 ? <EmptyState title="No one connected" icon={SignalIcon} size="compact" /> : null}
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
      <h2 id="ops-dash-insights-heading">Needs attention</h2>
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

const QUICK: Array<{ to: string; label: string; icon: ComponentType<SVGProps<SVGSVGElement>> }> = [
  { to: '/admin-dashboard/therapists', label: 'Review therapists', icon: UserGroupIcon },
  { to: '/admin-dashboard/billing', label: 'View billing', icon: BanknotesIcon },
  { to: '/admin-dashboard/system-errors', label: 'System errors', icon: ExclamationTriangleIcon },
  { to: '/admin-dashboard/system-activity', label: 'System activity', icon: DocumentTextIcon },
  { to: '/admin-dashboard/settings', label: 'Open settings', icon: Cog6ToothIcon },
];

function Lower({ activity }: { activity: Activity[] }) {
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card title="Recent activity">
        {activity.length === 0 ? (
          <EmptyState
            title="No activity yet"
            description="Audit events will appear here as admins and therapists use the platform."
            icon={ClipboardDocumentListIcon}
            size="compact"
          />
        ) : (
          <List label="Recent activity">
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

      <Card title="Quick actions">
        <div className="flex flex-col gap-2">
          {QUICK.map((link) => (
            <PanelLink key={link.to} to={link.to}>
              <span className="flex w-full items-center gap-3">
                <link.icon width={20} height={20} aria-hidden="true" />
                <span className="min-w-0 w-full">{link.label}</span>
                <ChevronRightIcon width={16} height={16} aria-hidden="true" />
              </span>
            </PanelLink>
          ))}
        </div>
      </Card>
    </div>
  );
}
