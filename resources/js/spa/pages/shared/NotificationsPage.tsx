import { useEffect, useRef, useState } from 'react';
import { AdjustmentsHorizontalIcon, MagnifyingGlassIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';
import { openExportDownloadUrl, INBOX_UPDATED_WINDOW_EVENT } from '../../lib/realtime/useRealtime';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { BroadcastModal } from '../admin/BroadcastModal';
import { spaConfig } from '../../lib/spaConfig';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { cn } from '../../lib/cn';

/**
 * Shared notifications inbox — filament/shared/pages/notifications.blade.php.
 * One page for Patient, Physio and Admin. Admin broadcast is pages/admin/BroadcastModal.
 */

const TABS = [
  { key: 'all', label: 'All', count: 'total' },
  { key: 'unread', label: 'Unread', count: 'unread' },
  { key: 'system', label: 'System', count: 'system' },
  { key: 'activity', label: 'Activity', count: 'activity' },
] as const;

const RANGES = [
  { key: 'today', label: 'Today' },
  { key: 'this_week', label: 'This Week' },
  { key: 'this_month', label: 'This Month' },
  { key: 'all_time', label: 'All Time' },
  { key: 'custom', label: 'Custom' },
] as const;

const SUBTITLES = {
  physio: 'Alerts, updates, and activity for your practice.',
  admin: 'Platform alerts and system activity across TheraLink.',
  patient: 'Your notifications and activity updates.',
} as const;

type Tab = (typeof TABS)[number]['key'];
type Range = (typeof RANGES)[number]['key'];

type Filters = { tab: Tab; range: Range; from: string; to: string; search: string; page: number };

type Row = {
  id: string;
  title: string;
  preview: string;
  from: string;
  type: string;
  unread: boolean;
  createdAt: string;
  dateLabel: string;
  fullDate: string;
  group: 'TODAY' | 'THIS WEEK' | 'EARLIER';
  exportReady: boolean;
  exportFailed: boolean;
};

type Inbox = {
  rows: Row[];
  total: number;
  page: number;
  lastPage: number;
  counts: { total: number; unread: number; system: number; activity: number };
  globalUnread: number;
};

type Detail = {
  title: string;
  body: string;
  subtitle: string;
  actionUrl: string | null;
  actionExpired: boolean;
  exportReady: boolean;
};

const PER_PAGE = 50;

export function NotificationsPage() {
  const panel = spaConfig().panel ?? 'patient';
  usePageMeta({ title: 'Notifications' });
  usePageStyles({
    page: panel === 'patient' ? [] : ['css/filament/form-modal.css', 'css/filament/shared/notifications.css'],
    bundles: panel === 'physio' ? ['css/filament/Physio/physio-pcd-components.css'] : [],
  });

  const queryClient = useQueryClient();
  const [filters, setFilters] = useState<Filters>({ tab: 'all', range: 'all_time', from: '', to: '', search: '', page: 1 });
  const [searchInput, setSearchInput] = useState('');
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [selected, setSelected] = useState<string[]>([]);
  const [selectAll, setSelectAll] = useState(false);
  const [detail, setDetail] = useState<Detail | null>(null);
  const [broadcastOpen, setBroadcastOpen] = useState(false);
  const [viewingId, setViewingId] = useState<string | null>(null);
  const [markAllOpen, setMarkAllOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const filterRef = useRef<HTMLDivElement>(null);
  const appliedSearch = useRef(searchInput);

  useClickOutside(filterRef, filtersOpen, () => setFiltersOpen(false));
  useEscapeKey(filtersOpen, () => setFiltersOpen(false));

  useEffect(() => {
    const timer = window.setTimeout(() => {
      if (appliedSearch.current === searchInput) {
        return;
      }
      appliedSearch.current = searchInput;
      setSelected([]);
      setSelectAll(false);
      setFilters((current) => ({ ...current, search: searchInput, page: 1 }));
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput]);

  const inboxQuery = useQuery({
    queryKey: queryKeys.notifications(filters),
    queryFn: async () => {
      const response = await api.get<{ data: Inbox }>('/me/notifications', {
        params: {
          tab: filters.tab,
          range: filters.range,
          from: filters.from || undefined,
          to: filters.to || undefined,
          search: filters.search || undefined,
          page: filters.page,
        },
      });
      return response.data.data;
    },
  });
  const inbox = inboxQuery.data;

  useEffect(() => {
    const refresh = () => {
      void queryClient.invalidateQueries({ queryKey: ['notifications', 'inbox'] });
      void queryClient.invalidateQueries({ queryKey: queryKeys.unreadCount(panel) });
    };
    window.addEventListener(INBOX_UPDATED_WINDOW_EVENT, refresh);
    return () => window.removeEventListener(INBOX_UPDATED_WINDOW_EVENT, refresh);
  }, [queryClient, panel]);

  const refreshInbox = async () => {
    await queryClient.invalidateQueries({ queryKey: ['notifications', 'inbox'] });
    await queryClient.invalidateQueries({ queryKey: queryKeys.unreadCount(panel) });
  };

  const clearSelection = () => {
    setSelected([]);
    setSelectAll(false);
  };

  const changeFilters = (partial: Partial<Filters>) => {
    clearSelection();
    setFilters((current) => ({ ...current, ...partial, page: partial.page ?? 1 }));
  };

  const filteredPayload = {
    tab: filters.tab,
    range: filters.range,
    from: filters.from || null,
    to: filters.to || null,
    search: filters.search,
  };

  const markRead = useMutation({
    mutationFn: async () => {
      await api.post('/me/notifications/read', selectAll ? { allFiltered: filteredPayload } : { ids: selected });
    },
    onSuccess: async () => {
      clearSelection();
      await refreshInbox();
    },
  });

  const markAll = useMutation({
    mutationFn: async () => {
      await api.post('/me/notifications/read-all');
    },
    onSuccess: async () => {
      setMarkAllOpen(false);
      clearSelection();
      await refreshInbox();
    },
  });

  const remove = useMutation({
    mutationFn: async () => {
      await api.delete('/me/notifications', { data: selectAll ? { allFiltered: filteredPayload } : { ids: selected } });
    },
    onSuccess: async () => {
      setDeleteOpen(false);
      clearSelection();
      changeFilters({ page: 1 });
      await refreshInbox();
    },
  });

  const openRow = async (row: Row) => {
    const response = await api.get<{
      data: { notification: { title: string; body: string; subtitle: string; type: string }; downloadUrl: string | null; actionUrl: string | null; actionExpired: boolean };
    }>(`/me/notifications/${encodeURIComponent(row.id)}`);
    const payload = response.data.data;
    if (payload.downloadUrl) {
      openExportDownloadUrl(payload.downloadUrl);
      setViewingId(null);
      setDetail(null);
    } else {
      setViewingId(row.id);
      setDetail({
        title: payload.notification.title,
        body: payload.notification.body,
        subtitle: payload.notification.subtitle,
        actionUrl: payload.actionUrl,
        actionExpired: payload.actionExpired,
        exportReady: payload.notification.type === 'export_ready',
      });
    }
    void refreshInbox();
  };

  const rows = inbox?.rows ?? [];
  const pinned = rows.filter((row) => row.type === 'security' && row.unread);
  const pinnedIds = new Set(pinned.map((row) => row.id));
  const grouped = (['TODAY', 'THIS WEEK', 'EARLIER'] as const)
    .map((label) => ({ label, rows: rows.filter((row) => !pinnedIds.has(row.id) && row.group === label) }))
    .filter((group) => group.rows.length > 0);
  const filtersActive = filters.tab !== 'all' || filters.range !== 'all_time';
  const hasSelection = selected.length > 0;
  const selectedCount = selectAll ? (inbox?.total ?? 0) : selected.length;
  const showEmpty = rows.length === 0 && pinned.length === 0;

  const toggleRow = (id: string) => {
    setSelectAll(false);
    setSelected((current) => {
      const next = current.includes(id) ? current.filter((item) => item !== id) : [...current, id];
      if (rows.length > 0 && next.length === rows.length && rows.every((row) => next.includes(row.id))) {
        setSelectAll(true);
      }
      return next;
    });
  };

  const toggleSelectAll = () => {
    if (selectAll) {
      clearSelection();
      return;
    }
    setSelectAll(true);
    setSelected(rows.map((row) => row.id));
  };

  return (
    <PageFrame>
      <div className="notif-page fi-not-prose">
        <div className="notif-page__inner">
          {panel === 'admin' && (
            <AdminPageHeader
              title="Notifications - react"
              subtitle={SUBTITLES.admin}
              actions={
                <div className="notif-broadcast-header-actions" data-admin-notifications-header-actions>
                  <button
                    type="button"
                    data-admin-notifications-broadcast
                    className="tm-btn tm-btn--compact tm-btn--secondary"
                    onClick={() => setBroadcastOpen(true)}
                  >
                    <Icon name="megaphone" className="size-4" />
                    Broadcast
                  </button>
                </div>
              }
            />
          )}
          {panel === 'admin' && <BroadcastModal open={broadcastOpen} onClose={() => setBroadcastOpen(false)} />}

          <section className="notif-controls notif-card" aria-label="Search, filter, and notification actions">
            <div className="notif-controls__row">
              <div className="notif-controls__left">
                <div className="notif-controls__search">
                  <label className="sr-only" htmlFor="notif-search-input">Search notifications</label>
                  <div className="notif-controls__search-field">
                    <MagnifyingGlassIcon className="notif-controls__search-icon" aria-hidden="true" />
                    <input
                      id="notif-search-input"
                      type="search"
                      value={searchInput}
                      onChange={(event) => setSearchInput(event.target.value)}
                      placeholder="Search notifications…"
                      autoComplete="off"
                      className="notif-controls__search-input"
                    />
                    {searchInput !== '' && (
                      <button type="button" className="notif-controls__search-clear" aria-label="Clear search" onClick={() => setSearchInput('')}>
                        <XMarkIcon className="notif-controls__search-clear-icon" aria-hidden="true" />
                      </button>
                    )}
                  </div>
                </div>

                <div className="notif-controls__filter" ref={filterRef}>
                  <button
                    type="button"
                    className="notif-controls__filter-trigger"
                    aria-expanded={filtersOpen ? 'true' : 'false'}
                    aria-controls="notif-filters-panel"
                    aria-label="Open notification filters"
                    onClick={() => setFiltersOpen((open) => !open)}
                  >
                    <AdjustmentsHorizontalIcon className="notif-controls__filter-icon" aria-hidden="true" />
                    {filtersActive && <span className="notif-controls__filter-dot" aria-hidden="true" />}
                  </button>
                  {filtersOpen && (
                    <div id="notif-filters-panel" className="notif-controls__dropdown" role="region" aria-label="Notification filters">
                      <div className="notif-toolbar__groups">
                        <div className="notif-toolbar__group">
                          <span className="notif-toolbar__label" id="notif-type-filter-label">Type</span>
                          <div className="notif-period-pills" role="group" aria-labelledby="notif-type-filter-label">
                            {TABS.map((tab) => {
                              const count = inbox?.counts[tab.count] ?? 0;
                              return (
                                <button key={tab.key} type="button" className={cn(filters.tab === tab.key && 'is-active')} onClick={() => changeFilters({ tab: tab.key })}>
                                  {tab.label}
                                  {count > 0 && <span className={cn('notif-pill-badge', tab.key === 'unread' && 'notif-pill-badge--unread')}>{count}</span>}
                                </button>
                              );
                            })}
                          </div>
                        </div>
                        <div className="notif-toolbar__group">
                          <span className="notif-toolbar__label" id="notif-period-filter-label">Period</span>
                          <div className="notif-period-pills" role="group" aria-labelledby="notif-period-filter-label">
                            {RANGES.map((range) => (
                              <button
                                key={range.key}
                                type="button"
                                className={cn(filters.range === range.key && 'is-active')}
                                onClick={() => changeFilters({ range: range.key, from: range.key === 'custom' ? filters.from : '', to: range.key === 'custom' ? filters.to : '' })}
                              >
                                {range.label}
                              </button>
                            ))}
                          </div>
                        </div>
                      </div>
                      {filters.range === 'custom' && (
                        <div className="notif-toolbar__custom">
                          <div className="notif-custom-dates">
                            <div className="notif-custom-dates__field">
                              <label className="notif-custom-dates__label" htmlFor="notif-custom-from">From</label>
                              <input type="date" id="notif-custom-from" aria-label="From date" value={filters.from} onChange={(event) => changeFilters({ range: 'custom', from: event.target.value })} />
                            </div>
                            <div className="notif-custom-dates__field">
                              <label className="notif-custom-dates__label" htmlFor="notif-custom-to">To</label>
                              <input type="date" id="notif-custom-to" aria-label="To date" value={filters.to} onChange={(event) => changeFilters({ range: 'custom', to: event.target.value })} />
                            </div>
                          </div>
                          <button type="button" className="notif-date-clear" onClick={() => changeFilters({ range: 'all_time', from: '', to: '' })}>
                            <Icon name="x-mark" className="notif-date-clear__icon" />
                            Clear range
                          </button>
                        </div>
                      )}
                      {filters.range !== 'all_time' && (inbox?.counts.total ?? 0) === 0 && <p className="notif-date-empty-hint">No notifications in this period.</p>}
                    </div>
                  )}
                </div>
              </div>

              <div className="notif-controls__actions" aria-label="Notification actions">
                <button
                  type="button"
                  className="tm-btn tm-btn--compact tm-btn--secondary"
                  disabled={!hasSelection || markRead.isPending}
                  aria-hidden={hasSelection ? undefined : 'true'}
                  tabIndex={hasSelection ? undefined : -1}
                  onClick={() => markRead.mutate()}
                >
                  <Icon name="check" className="size-4" aria-hidden="true" />
                  Mark read
                </button>
                {hasSelection && (
                  <>
                    <span className="notif-controls__selection-count">{selectAll ? `All ${inbox?.total ?? 0} selected` : `${selected.length} selected`}</span>
                    <button type="button" className="tm-btn tm-btn--compact tm-btn--danger" onClick={() => setDeleteOpen(true)}>
                      <Icon name="trash" className="size-4" aria-hidden="true" />
                      Delete
                    </button>
                    <button type="button" className="tm-btn tm-btn--compact tm-btn--ghost" onClick={clearSelection}>Cancel</button>
                  </>
                )}
                {(inbox?.globalUnread ?? 0) > 0 && (
                  <button type="button" data-notifications-mark-all-read className="tm-btn tm-btn--compact tm-btn--secondary" onClick={() => setMarkAllOpen(true)}>
                    <Icon name="check" className="size-4" aria-hidden="true" />
                    Mark all as read
                  </button>
                )}
              </div>
            </div>
            {searchInput.trim().length === 1 && <p className="notif-controls__search-hint">Type at least 2 characters to search</p>}
          </section>

          <section className="notif-inbox" aria-label="Notification inbox">
            {pinned.length > 0 && (
              <div>
                <div className="notif-section-label">Security alerts</div>
                <div className="notif-list notif-card">
                  {pinned.map((row) => (
                    <NotificationRow key={row.id} row={row} picked={selected.includes(row.id)} viewing={viewingId === row.id} onToggle={() => toggleRow(row.id)} onOpen={() => void openRow(row)} />
                  ))}
                </div>
              </div>
            )}

            {grouped.map((group, index) => (
              <div key={group.label}>
                <div className="notif-section-label">{group.label}</div>
                <div className="notif-list notif-card">
                  {index === 0 && rows.length > 0 && (
                    <div className="notif-select-all-row">
                      <label className="notif-checkbox notif-checkbox--select-all">
                        <input type="checkbox" id="notif-select-all" aria-label="Select all notifications" checked={selectAll} onChange={toggleSelectAll} />
                        <span className="notif-checkbox__box" aria-hidden="true" />
                      </label>
                      <label htmlFor="notif-select-all" className="notif-select-all-row__label">
                        {selectAll ? `All ${inbox?.total ?? 0} selected` : `Select all ${inbox?.total ?? 0} notifications`}
                      </label>
                    </div>
                  )}
                  {group.rows.map((row) => (
                    <NotificationRow key={row.id} row={row} picked={selected.includes(row.id)} viewing={viewingId === row.id} onToggle={() => toggleRow(row.id)} onOpen={() => void openRow(row)} />
                  ))}
                </div>
              </div>
            ))}

            {showEmpty && (
              <EmptyState
                title="No notifications yet"
                description="Notifications will appear here when there is activity on your account."
                iconSlot={<Icon name="bell" className="tl-empty-state__icon" />}
              />
            )}
          </section>

          {(inbox?.total ?? 0) > 0 && (
            <div className="notif-pagination-wrap">
              <PaginationFooter
                total={inbox?.total ?? 0}
                perPage={PER_PAGE}
                currentPage={inbox?.page ?? filters.page}
                hasMore={(inbox?.page ?? 1) < (inbox?.lastPage ?? 1)}
                hasPrev={(inbox?.page ?? 1) > 1}
                label="notifications"
                onPrev={() => changeFilters({ page: Math.max(1, filters.page - 1) })}
                onNext={() => changeFilters({ page: filters.page + 1 })}
              />
            </div>
          )}
        </div>
      </div>

      <ConfirmModal
        title="Mark all as read?"
        subtitle={`All ${inbox?.globalUnread ?? 0} unread notifications will be marked as read.`}
        dialogId="notif-mark-all-read"
        open={markAllOpen}
        locked={markAll.isPending}
        onClose={() => setMarkAllOpen(false)}
        footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={markAll.isPending} onClick={() => setMarkAllOpen(false)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--primary" disabled={markAll.isPending} onClick={() => markAll.mutate()}>
              <BusyButton busy={markAll.isPending} idleLabel="Mark all as read" busyLabel="Marking…" />
            </button>
          </>
        }
      >
        <p className="tm-confirm-text">
          This will mark all <strong className="tm-confirm-name">{inbox?.globalUnread ?? 0}</strong> unread notification(s) as read. This cannot be undone.
        </p>
      </ConfirmModal>

      <ConfirmModal
        title="Delete notifications?"
        subtitle="This action cannot be undone."
        dialogId="notif-bulk-delete"
        open={deleteOpen}
        locked={remove.isPending}
        onClose={() => setDeleteOpen(false)}
        footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={remove.isPending} onClick={() => setDeleteOpen(false)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => remove.mutate()}>
              <BusyButton busy={remove.isPending} idleLabel="Delete" busyLabel="Deleting…" />
            </button>
          </>
        }
      >
        <p className="tm-confirm-text">
          Are you sure you want to permanently delete {selectAll ? 'all ' : ''}
          <strong className="tm-confirm-name">{selectedCount}</strong> notification(s)?
        </p>
      </ConfirmModal>

      <FormModal
        title={detail?.title ?? 'Notification'}
        subtitle={detail?.subtitle}
        dialogId="notif-detail"
        overlayClass="notif-detail-overlay"
        modalClass="notif-detail-modal"
        open={detail !== null}
        onClose={() => {
          setDetail(null);
          setViewingId(null);
        }}
      >
        {detail && (
          <>
            <div className="tm-form-body notif-detail-body">
              <div className="tm-section">
                <p className="tm-label">Message</p>
                <div className="notif-detail-message">
                  {detail.body !== '' ? detail.body : <span className="notif-detail-message__empty">No additional message provided.</span>}
                </div>
                {detail.exportReady && detail.actionExpired && (
                  <div className="notif-detail-message notif-detail-message--warning">This download link has expired. Please request a new export.</div>
                )}
              </div>
            </div>
            <div className="tm-footer">
              <button type="button" className="tm-btn tm-btn--cancel" onClick={() => { setDetail(null); setViewingId(null); }}>Close</button>
              {detail.actionUrl && !detail.actionExpired && (
                <a href={detail.actionUrl} className="tm-btn tm-btn--primary" target="_blank" rel="noopener">Download</a>
              )}
            </div>
          </>
        )}
      </FormModal>
    </PageFrame>
  );
}

function NotificationRow({ row, picked, viewing, onToggle, onOpen }: { row: Row; picked: boolean; viewing: boolean; onToggle: () => void; onOpen: () => void }) {
  return (
    <div
      className={cn('notif-item', row.exportReady && 'notif-item--export-ready', row.exportFailed && 'notif-item--export-failed', row.unread && 'unread', (picked || viewing) && 'selected')}
      role="button"
      tabIndex={0}
      aria-label={`${row.unread ? 'Unread notification' : 'Notification'}: ${row.title}`}
      onClick={onOpen}
      onKeyDown={(event) => {
        if (event.key === 'Enter') {
          event.preventDefault();
          onOpen();
        }
      }}
    >
      <div className="notif-item__controls" onClick={(event) => event.stopPropagation()}>
        <label className="notif-checkbox">
          <input type="checkbox" aria-label="Select notification" checked={picked} onClick={(event) => event.stopPropagation()} onChange={onToggle} />
          <span className="notif-checkbox__box" aria-hidden="true" />
        </label>
      </div>
      <span className="notif-item__from" title={row.from}>{row.from}</span>
      <div className="notif-item__main">
        <span className="notif-item__subject">
          {(row.exportReady || row.exportFailed) && (
            <span className="notif-item__type-icon" aria-hidden="true">
              <Icon name={row.exportReady ? 'download' : 'exclamation-triangle'} />
            </span>
          )}
          <span>{row.title}</span>
        </span>
        {row.preview !== '' && (
          <>
            <span className="notif-item__sep" aria-hidden="true">—</span>
            <span className="notif-item__preview">{row.preview}</span>
          </>
        )}
      </div>
      <time className="notif-item__date" dateTime={row.createdAt} title={row.fullDate}>{row.dateLabel}</time>
      <span className="notif-item__trail" aria-hidden="true">
        <Icon name="chevron-right" className="notif-item__trail-icon" />
      </span>
    </div>
  );
}
