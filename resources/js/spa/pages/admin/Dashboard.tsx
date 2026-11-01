import { useEffect, useState, type ComponentType, type ReactNode, type SVGProps } from 'react';
import { createPortal } from 'react-dom';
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
  XMarkIcon,
  ClipboardDocumentListIcon,
} from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { useEscapeKey } from '../../lib/overlay';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';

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
type OnlineAccount = { name: string; role: string; is_you: boolean };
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

function badgeClass(variant: string): string {
  return `admin-dashboard__badge admin-dashboard__badge--${BADGES.has(variant) ? variant : 'neutral'}`;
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
 * Admin portal home. Content only — the shell is AdminShell.
 * Markup matches resources/views/filament/admin/pages/dashboard.blade.php.
 */
export function AdminDashboard() {
  const stylesReady = usePageStyles({ bundles: adminBundleStyles('Dashboard') });
  usePageMeta({ title: 'Admin Dashboard', breadcrumbs: [{ url: null, label: 'Dashboard' }] });

  const dashboard = useQuery({
    queryKey: queryKeys.admin.dashboard,
    queryFn: async () => (await api.get<{ data: DashboardPayload }>('/admin/dashboard')).data.data,
  });

  const presence = usePresence();
  const connected = presence !== null;
  const online = presence ?? { total: 0, therapists: 0, patients: 0, admins: 0, therapistIds: [], adminIds: [] };

  const [sheetOpen, setSheetOpen] = useState(false);
  useEscapeKey(sheetOpen, () => setSheetOpen(false));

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
  const loading = !stylesReady || dashboard.isPending;

  return (
    <PageFrame>
      <div className="admin-dashboard">
        <AdminPageHeader
          title="Admin Dashboard - react"
          subtitle="Central control center for therapists, patients, billing, storage, and platform health."
        />

        <div className={loading ? 'tl-loading-section-anchor tl-loading-section-anchor--min' : 'tl-loading-section-anchor'}>
          <SectionOverlay show={loading} message="Loading dashboard…" />
          {data && (
            <>
              <Metrics data={data} online={online} connected={connected} onViewOnline={() => setSheetOpen(true)} />
              <AttentionBlock stats={data.attention_stats} />
              <Lower activity={data.recent_activity} />
            </>
          )}
        </div>

        {sheetOpen &&
          createPortal(
            <OnlineSheet loading={accounts.isFetching} rows={accounts.data ?? []} onClose={() => setSheetOpen(false)} />,
            document.body,
          )}
      </div>
    </PageFrame>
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
    <section aria-labelledby="admin-dash-stats-heading">
      <h2 id="admin-dash-stats-heading" className="admin-dashboard__section-title">
        Key metrics
      </h2>
      <div className="admin-dashboard__stats">
        <Stat label="Total therapists" icon={UsersIcon} value={data.therapist_stats.total} meta="Across all clinics">
          {data.therapist_stats.total === 0 && (
            <EmptyState title="No therapists yet" description="Add your first from Therapist Management." icon={UsersIcon} size="compact" />
          )}
        </Stat>
        <Stat
          label="Total patients"
          icon={HeartIcon}
          value={data.patient_stats.total}
          meta={`${formatNumber(data.patient_stats.active)} active · ${formatNumber(data.patient_stats.disabled)} disabled`}
        >
          {data.patient_stats.total === 0 && (
            <EmptyState title="No patients yet" description="They will appear here once therapists add them." icon={HeartIcon} size="compact" />
          )}
        </Stat>
        <article className="admin-dashboard__stat">
          <div className="admin-dashboard__stat-head">
            <p className="admin-dashboard__stat-label">Users online</p>
            <div className="admin-dashboard__stat-head-actions">
              <button type="button" className="admin-dashboard__view-btn" onClick={onViewOnline} aria-label="View online accounts">
                View
              </button>
              <span className="admin-dashboard__stat-icon" aria-hidden="true">
                <SignalIcon />
              </span>
            </div>
          </div>
          <p className="admin-dashboard__stat-value">{formatNumber(online.total)}</p>
          <p className="admin-dashboard__stat-meta">
            <span>{connected ? 'Live' : 'Connecting…'}</span>
            {' · '}
            <span>{formatNumber(online.therapists)}</span> therapists
            {' · '}
            <span>{formatNumber(online.patients)}</span> patients
            {' · '}
            <span>{formatNumber(online.admins)}</span> admins
          </p>
          {connected && online.total === 0 && <EmptyState title="No one connected" icon={SignalIcon} size="compact" />}
        </article>
        <Stat label="Active subscriptions" icon={CheckCircleIcon} value={data.subscription_stats.active_count} />
        <article className="admin-dashboard__stat">
          <div className="admin-dashboard__stat-head">
            <p className="admin-dashboard__stat-label">Monthly revenue</p>
            <span className="admin-dashboard__stat-icon" aria-hidden="true">
              <BanknotesIcon />
            </span>
          </div>
          <p className="admin-dashboard__stat-value">{data.monthly_revenue.current_label}</p>
          <p className="admin-dashboard__stat-meta">
            {data.monthly_revenue.has_prior_data ? (
              <>
                vs. {data.monthly_revenue.prior_label} prior month{' '}
                <span className={badgeClass(data.monthly_revenue.change_positive ? 'success' : 'danger')}>
                  {data.monthly_revenue.change_label}
                </span>
              </>
            ) : (
              'No prior-month data yet'
            )}
          </p>
        </article>
        <Stat
          label="Total storage used"
          icon={ServerStackIcon}
          valueLabel={data.storage_labels.total}
          meta={`${data.storage_labels.average} avg · Across ${formatNumber(data.storage_therapist_count)} therapists`}
        />
        <article className="admin-dashboard__stat">
          <div className="admin-dashboard__stat-head">
            <p className="admin-dashboard__stat-label">Subscriptions expiring in 7 days</p>
            <span className="admin-dashboard__stat-icon" aria-hidden="true">
              <ClockIcon />
            </span>
          </div>
          <p className="admin-dashboard__stat-value">{formatNumber(data.subscription_stats.expiring_seven_days)}</p>
          <p className="admin-dashboard__stat-meta">
            Expires in 2–7 days <span className={badgeClass('warning')}>Action</span>
          </p>
        </article>
        <Stat
          label="WhatsApp messages (24h)"
          icon={ChatBubbleLeftRightIcon}
          value={data.whatsapp_stats.total}
          meta={`${formatNumber(data.whatsapp_stats.activation)} activation · ${formatNumber(data.whatsapp_stats.reminders)} reminders`}
        />
      </div>
    </section>
  );
}

function Stat({
  label,
  icon: Icon,
  value,
  valueLabel,
  meta,
  children,
}: {
  label: string;
  icon: ComponentType<SVGProps<SVGSVGElement>>;
  value?: number;
  valueLabel?: string;
  meta?: string;
  children?: ReactNode;
}) {
  return (
    <article className="admin-dashboard__stat">
      <div className="admin-dashboard__stat-head">
        <p className="admin-dashboard__stat-label">{label}</p>
        <span className="admin-dashboard__stat-icon" aria-hidden="true">
          <Icon />
        </span>
      </div>
      <p className="admin-dashboard__stat-value">{valueLabel ?? formatNumber(value ?? 0)}</p>
      {meta && <p className="admin-dashboard__stat-meta">{meta}</p>}
      {children}
    </article>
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
    <section aria-labelledby="admin-dash-insights-heading">
      <div className="admin-dashboard__section-head">
        <h2 id="admin-dash-insights-heading" className="admin-dashboard__section-title">
          Needs attention
        </h2>
      </div>
      <div className="admin-dashboard__insights">
        {cards.map(([title, tone, badge, value, hint]) => (
          <article key={title} className="admin-dashboard__insight">
            <div className="admin-dashboard__insight-top">
              <h3 className="admin-dashboard__insight-title">{title}</h3>
              <span className={badgeClass(tone)}>{badge}</span>
            </div>
            <p className="admin-dashboard__insight-value">{formatNumber(value)}</p>
            <p className="admin-dashboard__insight-hint">{hint}</p>
          </article>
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
    <div className="admin-dashboard__lower">
      <section className="admin-dashboard__panel" aria-labelledby="admin-dash-activity-heading">
        <div className="admin-dashboard__panel-head">
          <h2 id="admin-dash-activity-heading" className="admin-dashboard__panel-title">
            Recent activity
          </h2>
        </div>
        <div className="admin-dashboard__panel-body">
          {activity.length === 0 ? (
            <EmptyState
              title="No activity yet"
              description="Audit events will appear here as admins and therapists use the platform."
              icon={ClipboardDocumentListIcon}
              size="compact"
            />
          ) : (
            <ul className="admin-dashboard__activity-list">
              {activity.map((item, index) => (
                <li key={`${item.time}-${index}`} className="admin-dashboard__activity-item">
                  <span className="admin-dashboard__activity-dot" aria-hidden="true" />
                  <div className="admin-dashboard__activity-main">
                    <p className="admin-dashboard__activity-text">{item.text}</p>
                    <p className="admin-dashboard__activity-meta">{item.meta}</p>
                  </div>
                  <div className="admin-dashboard__activity-aside">
                    <p className="admin-dashboard__activity-time">{item.time}</p>
                    <span className={badgeClass(item.badge_variant)}>{item.badge_label}</span>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </div>
      </section>

      <section className="admin-dashboard__panel" aria-labelledby="admin-dash-quick-heading">
        <div className="admin-dashboard__panel-head">
          <h2 id="admin-dash-quick-heading" className="admin-dashboard__panel-title">
            Quick actions
          </h2>
        </div>
        <div className="admin-dashboard__quick-grid">
          {QUICK.map((link) => (
            <PanelLink key={link.to} to={link.to} className="admin-dashboard__quick-link">
              <span className="admin-dashboard__quick-icon" aria-hidden="true">
                <link.icon />
              </span>
              {link.label}
              <span className="admin-dashboard__quick-chevron" aria-hidden="true">
                <ChevronRightIcon />
              </span>
            </PanelLink>
          ))}
        </div>
      </section>
    </div>
  );
}

function OnlineSheet({ loading, rows, onClose }: { loading: boolean; rows: OnlineAccount[]; onClose: () => void }) {
  return (
    <div className="admin-dashboard__online-sheet-root">
      <div className="admin-dashboard__online-sheet-backdrop" onClick={onClose} />
      <aside className="admin-dashboard__online-sheet" role="dialog" aria-modal="true" aria-labelledby="admin-dash-online-accounts-title">
        <div className="admin-dashboard__online-sheet-header">
          <div>
            <h2 id="admin-dash-online-accounts-title" className="admin-dashboard__online-sheet-title">
              Online accounts
            </h2>
            <p className="admin-dashboard__online-sheet-subtitle">Admins and therapists connected now</p>
          </div>
          <button type="button" className="admin-dashboard__online-sheet-close" onClick={onClose} aria-label="Close">
            <XMarkIcon />
          </button>
        </div>
        <div className="admin-dashboard__online-sheet-body">
          {loading && <p className="admin-dashboard__online-sheet-subtitle">Loading…</p>}
          {!loading && rows.length === 0 && <EmptyState title="No admins or therapists connected" icon={UsersIcon} size="compact" />}
          {!loading && rows.length > 0 && (
            <table className="admin-dashboard__online-table">
              <thead>
                <tr>
                  <th scope="col">Nb</th>
                  <th scope="col">Name</th>
                  <th scope="col">Role</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row, index) => (
                  <tr key={`${row.name}-${index}`}>
                    <td>{index + 1}</td>
                    <td>
                      <span className="admin-dashboard__online-account-name">
                        <span>{row.name}</span>
                        {row.is_you && <span className={badgeClass('success')}>You</span>}
                      </span>
                    </td>
                    <td className="admin-dashboard__online-account-role">{row.role === 'admin' ? 'Admin' : 'Therapist'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      </aside>
    </div>
  );
}
