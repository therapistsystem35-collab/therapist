import { useEffect, useRef, useState } from 'react';
import { BellIcon, DownloadIcon, Icon, MegaphoneIcon, SlidersHorizontalIcon, TriangleAlertIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '@/components/common/Checkbox';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { SearchInput } from '@/components/common/SearchInput';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { List, ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { Tabs } from '@/components/common/Tabs';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';
import { INBOX_UPDATED_WINDOW_EVENT, openExportDownloadUrl } from '../../lib/realtime/useRealtime';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { spaConfig } from '../../lib/spaConfig';
import { BroadcastModal } from '../admin/BroadcastModal';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

/**
 * Shared notifications inbox. One page for Patient, Physio and Admin. Admin broadcast stays BroadcastModal.
 */

const TABS = [
  { key: 'all', get label() { return t('portal.notifications_page.all'); }, count: 'total' },
  { key: 'unread', get label() { return t('portal.notifications_page.unread'); }, count: 'unread' },
  { key: 'system', get label() { return t('portal.notifications_page.system'); }, count: 'system' },
  { key: 'activity', get label() { return t('portal.notifications_page.activity'); }, count: 'activity' },
] as const;

const RANGES = [
  { key: 'today', get label() { return t('portal.notifications_page.today'); } },
  { key: 'this_week', get label() { return t('portal.notifications_page.this_week'); } },
  { key: 'this_month', get label() { return t('portal.notifications_page.this_month'); } },
  { key: 'all_time', get label() { return t('portal.notifications_page.all_time'); } },
  { key: 'custom', get label() { return t('portal.notifications_page.custom'); } },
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
  usePageMeta({ title: t('portal.notifications_page.notifications') });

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
  const hasSelection = selected.length > 0;
  const selectedCount = selectAll ? (inbox?.total ?? 0) : selected.length;
  const loadFailed = inboxQuery.isError && inbox === undefined;
  const showEmpty = rows.length === 0 && pinned.length === 0 && !loadFailed;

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
    <Page>
      <PageHeader
        title={t('portal.pages_shared_notifications_page.notifications')}
        subtitle={SUBTITLES[panel]}
        actions={
          panel === 'admin' ? (
            <Button variant="secondary" type="button" data-panel-broadcast onClick={() => setBroadcastOpen(true)}>
              <Icon icon={MegaphoneIcon} />{t('portal.pages_shared_notifications_page.broadcast')}</Button>
          ) : undefined
        }
      />
      {panel === 'admin' ? <BroadcastModal open={broadcastOpen} onClose={() => setBroadcastOpen(false)} /> : null}

      <Card>
        <Toolbar
          search={<SearchInput value={searchInput} placeholder={t('portal.pages_shared_notifications_page.search_notifications')} onChange={setSearchInput} />}
          filters={
            <div className="flex flex-wrap items-center gap-2" ref={filterRef}>
              <Button
                variant="secondary"
                type="button"
                iconOnly
                icon={<SlidersHorizontalIcon aria-hidden="true" />}
                aria-expanded={filtersOpen}
                aria-controls="notifications-filters-panel"
                aria-label={t('portal.pages_shared_notifications_page.open_notification_filters')}
                onClick={() => setFiltersOpen((open) => !open)}
              >{t('portal.pages_shared_notifications_page.filters')}</Button>
              {filtersOpen ? (
                <div id="notifications-filters-panel" className="flex w-full flex-col gap-4" role="region" aria-label={t('portal.pages_shared_notifications_page.notification_filters')}>
                  <Tabs
                    label={t('portal.pages_shared_notifications_page.type')}
                    value={filters.tab}
                    onChange={(id) => changeFilters({ tab: id as Tab })}
                    tabs={TABS.map((tab) => ({
                      id: tab.key,
                      label: tab.label,
                      hint: (inbox?.counts[tab.count] ?? 0) > 0 ? String(inbox?.counts[tab.count] ?? 0) : undefined,
                    }))}
                  />
                  <PeriodPicker
                    value={filters.range}
                    options={RANGES.map((range) => ({ value: range.key, label: range.label }))}
                    onChange={(value) =>
                      changeFilters({
                        range: value as Range,
                        from: value === 'custom' ? filters.from : '',
                        to: value === 'custom' ? filters.to : '',
                      })
                    }
                    custom={
                      <div className="flex flex-wrap items-end gap-3">
                        <label className="flex flex-col gap-1">
                          <span className="sr-only">{t('portal.pages_shared_notifications_page.from')}</span>{t('portal.pages_shared_notifications_page.from')}<DatePicker id="notifications-custom-from" aria-label={t('portal.pages_shared_notifications_page.from_date')} value={filters.from} onChange={(value) => changeFilters({ range: 'custom', from: value })} />
                        </label>
                        <label className="flex flex-col gap-1">
                          <span className="sr-only">{t('portal.pages_shared_notifications_page.to')}</span>{t('portal.pages_shared_notifications_page.to')}<DatePicker id="notifications-custom-to" aria-label={t('portal.pages_shared_notifications_page.to_date')} value={filters.to} onChange={(value) => changeFilters({ range: 'custom', to: value })} />
                        </label>
                        <Button variant="secondary" type="button" onClick={() => changeFilters({ range: 'all_time', from: '', to: '' })}>{t('portal.pages_shared_notifications_page.clear_range')}</Button>
                      </div>
                    }
                  />
                  {filters.range !== 'all_time' && (inbox?.counts.total ?? 0) === 0 ? <Alert tone="neutral">{t('portal.pages_shared_notifications_page.no_notifications_in_this_period')}</Alert> : null}
                </div>
              ) : null}
            </div>
          }
          actions={
            <>
              <Button variant="secondary" type="button" disabled={!hasSelection || markRead.isPending} onClick={() => markRead.mutate()}>{t('portal.pages_shared_notifications_page.mark_read')}</Button>
              {hasSelection ? (
                <>
                  <Badge tone="neutral">{selectAll ? t('portal.notifications_page.all_value_selected', { value: inbox?.total ?? 0 }) : `${selected.length} selected`}</Badge>
                  <Button variant="danger" type="button" onClick={() => setDeleteOpen(true)}>{t('portal.pages_shared_notifications_page.delete')}</Button>
                  <Button variant="ghost" type="button" onClick={clearSelection}>{t('portal.pages_shared_notifications_page.cancel')}</Button>
                </>
              ) : null}
              {(inbox?.globalUnread ?? 0) > 0 ? (
                <Button variant="secondary" type="button" data-notifications-mark-all-read onClick={() => setMarkAllOpen(true)}>{t('portal.pages_shared_notifications_page.mark_all_as_read')}</Button>
              ) : null}
            </>
          }
        />
        {searchInput.trim().length === 1 ? <p>{t('portal.pages_shared_notifications_page.type_at_least_2_characters_to_search')}</p> : null}
      </Card>

      <div className="flex flex-col gap-4">
        {pinned.length > 0 ? (
          <div className="flex flex-col gap-2">
            <h2>{t('portal.pages_shared_notifications_page.security_alerts')}</h2>
            <List label={t('portal.pages_shared_notifications_page.security_alerts')}>
              {pinned.map((row) => (
                <NotificationRow key={row.id} row={row} picked={selected.includes(row.id)} viewing={viewingId === row.id} onToggle={() => toggleRow(row.id)} onOpen={() => void openRow(row)} />
              ))}
            </List>
          </div>
        ) : null}

        {grouped.map((group, index) => (
          <div key={group.label} className="flex flex-col gap-2">
            <h2>{group.label}</h2>
            {index === 0 && rows.length > 0 ? (
              <label className="flex items-center gap-2">
                <Checkbox id="notifications-select-all" aria-label={t('portal.pages_shared_notifications_page.select_all_notifications')} checked={selectAll} onCheckedChange={toggleSelectAll} />
                {selectAll ? t('portal.notifications_page.all_value_selected', { value: inbox?.total ?? 0 }) : t('portal.notifications_page.select_all_value_notifications', { value: inbox?.total ?? 0 })}
              </label>
            ) : null}
            <List label={group.label}>
              {group.rows.map((row) => (
                <NotificationRow key={row.id} row={row} picked={selected.includes(row.id)} viewing={viewingId === row.id} onToggle={() => toggleRow(row.id)} onOpen={() => void openRow(row)} />
              ))}
            </List>
          </div>
        ))}

        {loadFailed ? <ErrorState onRetry={() => void inboxQuery.refetch()} retrying={inboxQuery.isFetching} /> : null}

        {showEmpty ? (
          <EmptyState title={t('portal.pages_shared_notifications_page.no_notifications_yet')} description={t('portal.pages_shared_notifications_page.notifications_will_appear_here_when_there_is')} iconSlot={<Icon icon={BellIcon} size="md" />} />
        ) : null}
      </div>

      {(inbox?.total ?? 0) > 0 ? (
        <Pagination
          variant="footer"
          total={inbox?.total ?? 0}
          perPage={PER_PAGE}
          currentPage={inbox?.page ?? filters.page}
          hasMore={(inbox?.page ?? 1) < (inbox?.lastPage ?? 1)}
          hasPrev={(inbox?.page ?? 1) > 1}
          label={t('portal.pages_shared_notifications_page.notifications_2')}
          onPrev={() => changeFilters({ page: Math.max(1, filters.page - 1) })}
          onNext={() => changeFilters({ page: filters.page + 1 })}
        />
      ) : null}

      <ConfirmModal
        title={t('portal.pages_shared_notifications_page.mark_all_as_read_2')}
        subtitle={t('portal.notifications_page.all_value_unread_notifications_will_be_marked_as', { value: inbox?.globalUnread ?? 0 })}
        dialogId="notifications-mark-all-read"
        open={markAllOpen}
        locked={markAll.isPending}
        onClose={() => setMarkAllOpen(false)}
        onConfirm={() => markAll.mutate()}
        confirmLabel={t('portal.notifications_page.mark_all_as_read')}
        busy={markAll.isPending}
        busyLabel={t('portal.notifications_page.marking')}
        confirmDisabled={markAll.isPending}
      >
        <p>{t('portal.pages_shared_notifications_page.this_will_mark_all')}<strong>{inbox?.globalUnread ?? 0}</strong>{t('portal.pages_shared_notifications_page.unread_notification_s_as_read_this_cannot_be')}</p>
      </ConfirmModal>

      <ConfirmModal
        title={t('portal.pages_shared_notifications_page.delete_notifications')}
        subtitle={t('portal.notifications_page.this_action_cannot_be_undone')}
        dialogId="notifications-bulk-delete"
        open={deleteOpen}
        locked={remove.isPending}
        onClose={() => setDeleteOpen(false)}
        onConfirm={() => remove.mutate()}
        confirmLabel={t('portal.notifications_page.delete')}
        busy={remove.isPending}
        busyLabel={t('portal.notifications_page.deleting')}
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <p>{t('portal.pages_shared_notifications_page.are_you_sure_you_want_to_permanently_delete')}{selectAll ? t('portal.notifications_page.all_2') : ''}
          <strong>{selectedCount}</strong>{t('portal.pages_shared_notifications_page.notification_s')}</p>
      </ConfirmModal>

      <FormModal
        title={detail?.title ?? t('portal.notifications_page.notification')}
        subtitle={detail?.subtitle}
        dialogId="notifications-detail"
        size="wide"
        open={detail !== null}
        onClose={() => {
          setDetail(null);
          setViewingId(null);
        }}
      >
        {detail ? (
          <div className="flex flex-col gap-4">
            <div className="flex flex-col gap-2">
              <h3>{t('portal.pages_shared_notifications_page.message')}</h3>
              <p>{detail.body !== '' ? detail.body : t('portal.notifications_page.no_additional_message_provided')}</p>
              {detail.exportReady && detail.actionExpired ? <Alert tone="warning">{t('portal.pages_shared_notifications_page.this_download_link_has_expired_please')}</Alert> : null}
            </div>
            <div className="flex flex-wrap gap-2">
              <Button
                variant="secondary"
                type="button"
                onClick={() => {
                  setDetail(null);
                  setViewingId(null);
                }}
              >{t('portal.pages_shared_notifications_page.close')}</Button>
              {detail.actionUrl && !detail.actionExpired ? (
                <a href={detail.actionUrl} target="_blank" rel="noopener">{t('portal.pages_shared_notifications_page.download')}</a>
              ) : null}
            </div>
          </div>
        ) : null}
      </FormModal>
    </Page>
  );
}

function NotificationRow({
  row,
  picked,
  viewing,
  onToggle,
  onOpen,
}: {
  row: Row;
  picked: boolean;
  viewing: boolean;
  onToggle: () => void;
  onOpen: () => void;
}) {
  return (
    <ListRow
      unread={row.unread}
      leading={
        <span onClick={(event) => event.stopPropagation()} onKeyDown={(event) => event.stopPropagation()}>
          <Checkbox aria-label={t('portal.pages_shared_notifications_page.select_notification')} checked={picked} onClick={(event) => event.stopPropagation()} onCheckedChange={onToggle} />
          {viewing ? <span className="sr-only">{t('portal.pages_shared_notifications_page.currently_viewing')}</span> : null}
        </span>
      }
      title={
        <>
          {(row.exportReady || row.exportFailed) && (row.exportReady ? <Icon icon={DownloadIcon} size="md" /> : <Icon icon={TriangleAlertIcon} size="md" />)} {row.from}: {row.title}
        </>
      }
      meta={row.preview}
      trailing={<time dateTime={row.createdAt} title={row.fullDate}>{row.dateLabel}</time>}
      onClick={onOpen}
    />
  );
}
