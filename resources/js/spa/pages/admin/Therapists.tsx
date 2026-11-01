import { useState, type ReactNode } from 'react';
import { CheckIcon, ClipboardIcon, UsersIcon } from '@heroicons/react/24/outline';
import { CheckCircleIcon, ClockIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import type { PhoneCountryOption } from '../../lib/phone';
import { TherapistCreateModal } from './TherapistCreateModal';

type PlanOption = { id: string; name: string };
type Row = {
  id: string;
  name: string;
  initials: string;
  type: string;
  phone_display: string;
  email: string;
  subscription: { label: string; variant: 'success' | 'danger' | 'neutral' };
  is_active: boolean;
};
type List = {
  data: Row[];
  meta: { total: number; per_page: number; current_page: number; last_page: number };
  stats: { total: number; active: number; expiring_soon: number };
  plans: PlanOption[];
  phone_countries: PhoneCountryOption[];
};

type Filters = { search: string; status: string; planId: string; ending: string; page: number };

const EMPTY: Filters = { search: '', status: 'all', planId: '', ending: 'all', page: 1 };

export function TherapistsPage() {
  usePageMeta({ title: 'Therapists', breadcrumbs: [{ url: null, label: 'Therapists' }] });
  usePageStyles({
    page: ['css/filament/Admin/Pages/therapists.css'],
    bundles: adminBundleStyles('Therapists'),
  });

  const queryClient = useQueryClient();
  const [draft, setDraft] = useState(EMPTY);
  const [applied, setApplied] = useState(EMPTY);
  const [copied, setCopied] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<{ id: string; name: string } | null>(null);

  const list = useQuery({
    queryKey: queryKeys.admin.therapists(applied),
    queryFn: async () =>
      (
        await api.get<List>('/admin/therapists', {
          params: {
            page: applied.page,
            search: applied.search,
            status: applied.status,
            plan_id: applied.planId || undefined,
            ending_within: applied.ending,
          },
        })
      ).data,
  });

  const toggle = useMutation({
    mutationFn: async (row: Row) => api.patch(`/admin/therapists/${encodeURIComponent(row.id)}/active`, { is_active: !row.is_active }),
    onSuccess: (_data, row) => {
      toast({ title: row.is_active ? 'Therapist deactivated' : 'Therapist activated', status: row.is_active ? 'warning' : 'success' });
      void queryClient.invalidateQueries({ queryKey: ['admin', 'therapists'] });
    },
  });

  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/admin/therapists/${encodeURIComponent(id)}`),
    onSuccess: () => {
      toast({ title: 'Therapist deleted', status: 'success' });
      setPendingDelete(null);
      setApplied((current) => ({ ...current, page: 1 }));
      void queryClient.invalidateQueries({ queryKey: ['admin', 'therapists'] });
    },
    onError: (error) => {
      const body = isAxiosError(error) ? firstError(error) : 'This therapist could not be deleted.';
      toast({ title: 'Cannot delete therapist', body, status: 'danger' });
      setPendingDelete(null);
    },
  });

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

  return (
    <PageFrame>
      <div className="therapists-page">
        <AdminPageHeader title="Therapists - react" subtitle="Manage therapist accounts, subscriptions, and platform access." />

        <section className="therapists-page__stats" aria-label="Therapist statistics">
          <Stat label="Total Therapists" value={stats?.total ?? 0} meta="All therapists on the platform" icon={<UsersIcon className="size-5" />} />
          <Stat label="Active Therapists" value={stats?.active ?? 0} meta="Accounts currently active" tone="success" icon={<CheckCircleIcon className="size-5" />} />
          <Stat label="Expiring Soon" value={stats?.expiring_soon ?? 0} meta="Subscriptions expiring within 30 days" tone="warning" icon={<ClockIcon className="size-5" />} />
        </section>

        <section className="therapists-page__toolbar" aria-label="Therapist filters">
          <div className="therapists-page__filterbar">
            <div className="therapists-page__filterbar-left" role="group" aria-label="Filter controls">
              <Filter label="Search" htmlFor="therapist-search" wide>
                <input
                  id="therapist-search"
                  type="search"
                  className="therapists-page__input"
                  placeholder="Search by name or email..."
                  value={draft.search}
                  onChange={(event) => setDraft((current) => ({ ...current, search: event.target.value }))}
                  onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                      event.preventDefault();
                      setApplied({ ...draft, page: 1 });
                    }
                  }}
                />
              </Filter>
              <Filter label="Status" htmlFor="filter-status">
                <select id="filter-status" className="therapists-page__select" value={draft.status} onChange={(event) => setDraft((current) => ({ ...current, status: event.target.value }))}>
                  <option value="all">All account statuses</option>
                  <option value="active">Active</option>
                  <option value="suspended">Suspended</option>
                </select>
              </Filter>
              <Filter label="Subscription" htmlFor="filter-subscription">
                <select id="filter-subscription" className="therapists-page__select" value={draft.planId} onChange={(event) => setDraft((current) => ({ ...current, planId: event.target.value }))}>
                  <option value="">All plans</option>
                  {(list.data?.plans ?? []).map((plan) => (
                    <option key={plan.id} value={plan.id}>{plan.name}</option>
                  ))}
                </select>
              </Filter>
              <Filter label="Ending" htmlFor="filter-ending">
                <select id="filter-ending" className="therapists-page__select" value={draft.ending} onChange={(event) => setDraft((current) => ({ ...current, ending: event.target.value }))}>
                  <option value="all">Any time</option>
                  <option value="today">Ends today</option>
                  <option value="week">Ends this week</option>
                  <option value="month">Ends this month</option>
                </select>
              </Filter>
              <div className="therapists-page__filter therapists-page__filterbar-filter therapists-page__filterbar-clear">
                <span className="therapists-page__label therapists-page__label--spacer" aria-hidden="true">&nbsp;</span>
                <div className="therapists-page__filter-actions">
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" onClick={() => setApplied({ ...draft, page: 1 })}>
                    <span className="pcd-btn__label">Apply</span>
                  </button>
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setDraft(EMPTY); setApplied(EMPTY); }}>
                    <span className="pcd-btn__label">Clear</span>
                  </button>
                </div>
              </div>
            </div>
            <div className="therapists-page__filterbar-right" aria-label="Top action">
              <button type="button" className="pcd-btn pcd-btn--primary-sm" onClick={() => setCreateOpen(true)}>
                <Icon name="plus" className="pcd-icon pcd-icon--sm" />
                <span className="pcd-btn__label">Add therapist</span>
              </button>
            </div>
          </div>
        </section>

        <section className="therapists-page__table-section" aria-label="Therapists table">
          <div className="therapists-page__table-container tl-loading-table-anchor">
            <TableOverlay show={list.isFetching || toggle.isPending} />
            <div className="therapists-page__table-scroller">
              <table className="therapists-page__table">
                <thead>
                  <tr>
                    <th className="therapists-page__col-name">Therapist Name</th>
                    <th>Phone Number</th>
                    <th>Email</th>
                    <th>Subscription</th>
                    <th className="therapists-page__col-active">Active</th>
                    <th className="therapists-page__actions-col min-w-[88px] w-[88px] whitespace-nowrap px-3 py-0">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {rows.length === 0 && !list.isLoading ? (
                    <tr>
                      <td colSpan={6}>
                        <EmptyState size="compact" icon={UsersIcon} title="No therapists found" description="Try adjusting your filters or add a new therapist." />
                      </td>
                    </tr>
                  ) : rows.map((row) => {
                    const href = `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}`;
                    return (
                      <tr key={row.id} className="therapists-page__row therapists-page__row--clickable" role="link" tabIndex={0} title={`View ${row.name}`} aria-label={`View ${row.name}`}>
                        <td className="therapists-page__col-name">
                          <div className="therapists-page__name">
                            <span className="therapists-page__avatar" aria-hidden="true">{row.initials}</span>
                            <div className="therapists-page__name-meta">
                              <p className="therapists-page__name-title">
                                <PanelLink to={href} className="therapists-page__name-link">{row.name}</PanelLink>
                              </p>
                              <p className="therapists-page__name-sub">{row.type}</p>
                            </div>
                          </div>
                        </td>
                        <td><span className="therapists-page__phone">{row.phone_display}</span></td>
                        <td>
                          <div className="therapists-page__email">
                            <span className="therapists-page__email-text" title={row.email}>{row.email}</span>
                            <button
                              type="button"
                              className={`pcd-icon-btn therapists-page__copy-btn${copied === row.email ? ' is-copied' : ''}`}
                              title={copied === row.email ? 'Copied' : 'Copy email'}
                              aria-label={copied === row.email ? `Copied ${row.email}` : `Copy ${row.email}`}
                              onClick={() => void copyEmail(row.email)}
                            >
                              {copied === row.email ? <CheckIcon className="pcd-icon" /> : <ClipboardIcon className="pcd-icon" />}
                            </button>
                          </div>
                        </td>
                        <td>
                          <span className={`admin-dashboard__badge admin-dashboard__badge--${row.subscription.variant}`}>{row.subscription.label}</span>
                        </td>
                        <td className="therapists-page__col-active">
                          <span className="therapist-active-toggle-wrap">
                            <button
                              type="button"
                              role="switch"
                              className={`therapists-page__toggle${row.is_active ? ' is-on' : ''}${toggle.isPending ? ' therapists-page__toggle--loading' : ''}`}
                              aria-checked={row.is_active}
                              aria-label={row.is_active ? 'Deactivate account' : 'Activate account'}
                              disabled={toggle.isPending}
                              onClick={() => toggle.mutate(row)}
                            >
                              <span className="therapists-page__toggle-track-wrap">
                                <span className="therapists-page__toggle-track" aria-hidden="true"><span className="therapists-page__toggle-thumb" /></span>
                              </span>
                              <span className="therapists-page__toggle-label">{row.is_active ? 'On' : 'Off'}</span>
                            </button>
                          </span>
                        </td>
                        <td className="therapists-page__actions-col min-w-[88px] w-[88px] whitespace-nowrap px-3 py-0">
                          <div className="therapists-page__row-actions" role="group">
                            <PanelLink to={href} className="pcd-icon-btn pcd-icon-btn--edit" aria-label="View">
                              <Icon name="eye" className="pcd-icon" />
                            </PanelLink>
                            <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label="Delete" onClick={() => setPendingDelete({ id: row.id, name: row.name })}>
                              <Icon name="trash" className="pcd-icon" />
                            </button>
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>
        </section>

        {meta !== undefined && (
          <section className="therapists-page__pagination" aria-label="Pagination">
            <PaginationFooter
              total={meta.total}
              perPage={meta.per_page}
              currentPage={meta.current_page}
              hasMore={meta.current_page < meta.last_page}
              hasPrev={meta.current_page > 1}
              label="therapists"
              onNext={() => setApplied((current) => ({ ...current, page: current.page + 1 }))}
              onPrev={() => setApplied((current) => ({ ...current, page: Math.max(1, current.page - 1) }))}
            />
          </section>
        )}

        <TherapistCreateModal
          open={createOpen}
          countries={list.data?.phone_countries ?? []}
          onClose={() => setCreateOpen(false)}
          onCreated={() => {
            setCreateOpen(false);
            setApplied((current) => ({ ...current, page: 1 }));
            void queryClient.invalidateQueries({ queryKey: ['admin', 'therapists'] });
          }}
        />

        <ConfirmModal
          title="Delete therapist?"
          subtitle="This cannot be undone."
          dialogId="delete-therapist"
          open={pendingDelete !== null}
          locked={remove.isPending}
          onClose={() => { if (!remove.isPending) setPendingDelete(null); }}
          footer={
            <>
              <button type="button" className="tm-btn tm-btn--cancel" disabled={remove.isPending} onClick={() => setPendingDelete(null)}>Cancel</button>
              <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => pendingDelete && remove.mutate(pendingDelete.id)}>
                <BusyButton busy={remove.isPending} idleLabel="Delete therapist" busyLabel="Deleting…" />
              </button>
            </>
          }
        >
          <p className="tm-confirm-text">
            Delete <strong className="tm-confirm-name">{pendingDelete?.name}</strong>? Their account and related records that are safe to remove will be deleted.
          </p>
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}

function Stat({ label, value, meta, icon, tone }: { label: string; value: number; meta: string; icon: ReactNode; tone?: 'success' | 'warning' }) {
  return (
    <article className="therapists-page__stat">
      <div className="therapists-page__stat-head">
        <p className="therapists-page__stat-label">{label}</p>
        <span className={`therapists-page__stat-icon${tone ? ` therapists-page__stat-icon--${tone}` : ''}`} aria-hidden="true">{icon}</span>
      </div>
      <p className={`therapists-page__stat-value${tone ? ` therapists-page__stat-value--${tone}` : ''}`}>{value.toLocaleString()}</p>
      <p className="therapists-page__stat-meta">{meta}</p>
    </article>
  );
}

function Filter({ label, htmlFor, wide, children }: { label: string; htmlFor: string; wide?: boolean; children: ReactNode }) {
  return (
    <div className={`therapists-page__filter ${wide ? 'therapists-page__filterbar-search' : 'therapists-page__filterbar-filter'}`}>
      <label className="therapists-page__label" htmlFor={htmlFor}>{label}</label>
      {children}
    </div>
  );
}

function firstError(error: unknown): string {
  if (!isAxiosError(error)) return 'This therapist could not be deleted.';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? 'This therapist could not be deleted.');
}
