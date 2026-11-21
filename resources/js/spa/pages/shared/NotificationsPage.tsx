import { useEffect, useRef, useState } from 'react';
import { BellIcon, CheckIcon, DownloadIcon, Icon, MegaphoneIcon, SlidersHorizontalIcon, TriangleAlertIcon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterChips } from '@/components/common/FilterSelect';
import { Field } from '@/components/common/Field';
import { NotificationRow as InboxRow, NotificationRowSkeleton } from '@/components/common/NotificationRow';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonAnchor } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { List } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Stack } from '@/components/common/layout/layout';
import { Pagination } from '@/components/common/Pagination';
import { Text } from '@/components/common/Text';
import {
  useDeleteNotifications,
  useMarkAllNotificationsRead,
  useMarkNotificationsRead,
  useNotificationInbox,
  useOpenNotification,
  useRefreshOnInboxUpdate,
  type NotificationFilters,
  type NotificationRange,
  type NotificationRow,
  type NotificationSelection,
  type NotificationTab,
} from '../../lib/api/shared/notifications';
import { openExportDownloadUrl } from '../../lib/realtime/useRealtime';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { spaConfig } from '../../lib/spaConfig';
import { BroadcastModal, useBroadcastForm } from '../admin/BroadcastModal';
import { DatePicker } from '@/components/common/DatePicker';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n/t';

// Filament .notif-page .tm-btn--compact: 32px, 12px padding, 13px / 600, 8px radius, 5.6px gap, 14px glyph.
const COMPACT = 'h-8 gap-[0.35rem] rounded-[0.5rem] px-3 py-0 text-[13px] font-semibold [&_svg]:size-3.5';
// Filament .fi-panel-physio .notif-page .tm-btn--secondary: primary text, 45% primary border, 12% tint.
const TINTED = `${COMPACT} border-primary/45 text-primary hover:border-primary hover:text-primary-ink`;
// Filament .notif-controls__search-field: 40.4px tall, 12px radius, grey border, 1px shadow, 24rem wide, 3px primary ring on focus.
const SEARCH_GROUP = '[&_[data-slot=input-group]]:h-[2.525rem] [&_[data-slot=input-group]]:rounded-xl [&_[data-slot=input-group]]:border-[#e5e7eb] [&_[data-slot=input-group]]:shadow-[0_1px_2px_rgba(15,23,42,0.04)] [&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:border-primary/22 [&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:ring-[3px] [&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:ring-primary/8 [&_div:has(>[data-slot=input-group])]:sm:w-96 dark:[&_[data-slot=input-group]]:border-border dark:[&_[data-slot=input-group]]:shadow-none dark:[&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:border-primary/28 dark:[&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:ring-primary/18';
// Filament .notif-section-label: 0.72rem / 700, 0.08em tracking, uppercase, 0.75rem above and 0.5rem below.
const SECTION_LABEL = 'mb-2 mt-3 text-[0.72rem] font-bold uppercase tracking-[0.08em] text-[#6b7280] dark:text-muted-foreground';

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

type Tab = NotificationTab;
type Range = NotificationRange;
type Filters = NotificationFilters;
type Row = NotificationRow;

type Detail = {
  title: string;
  body: string;
  subtitle: string;
  actionUrl: string | null;
  actionExpired: boolean;
  exportReady: boolean;
};

export function NotificationsPage() {
  const panel = spaConfig().panel ?? 'patient';
  usePageMeta({ title: t('portal.notifications_page.notifications') });

  const [filters, setFilters] = useState<Filters>({ tab: 'all', range: 'all_time', from: '', to: '', search: '', page: 1 });
  const [searchInput, setSearchInput] = useState('');
  const [selected, setSelected] = useState<string[]>([]);
  const [selectAll, setSelectAll] = useState(false);
  const [detail, setDetail] = useState<Detail | null>(null);
  const broadcast = useBroadcastForm();
  const [viewingId, setViewingId] = useState<string | null>(null);
  const [markAllOpen, setMarkAllOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);

  useDebouncedValue(searchInput, (search) => {
    setSelected([]);
    setSelectAll(false);
    setFilters((current) => ({ ...current, search, page: 1 }));
  });

  // Measurement hooks for the search field and the filter trigger, which live inside the shared FilterBar.
  const controlsRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    controlsRef.current?.querySelector('[data-slot=input-group]')?.setAttribute('data-pt', 'notif-search');
    controlsRef.current?.querySelector('button[aria-haspopup]')?.setAttribute('data-pt', 'notif-filter-btn');
  });

  const inboxQuery = useNotificationInbox(filters);
  const inbox = inboxQuery.data;
  useRefreshOnInboxUpdate();

  const clearSelection = () => {
    setSelected([]);
    setSelectAll(false);
  };

  const changeFilters = (partial: Partial<Filters>) => {
    clearSelection();
    setFilters((current) => ({ ...current, ...partial, page: partial.page ?? 1 }));
  };

  const selection: NotificationSelection = selectAll ? { all: true, filters } : { all: false, ids: selected };

  const markRead = useMarkNotificationsRead();
  const markAll = useMarkAllNotificationsRead();
  const remove = useDeleteNotifications();
  const openMutation = useOpenNotification();

  const markSelectedRead = () => markRead.mutate(selection, { onSuccess: clearSelection });

  const confirmMarkAll = () =>
    markAll.mutate(undefined, {
      onSuccess: () => {
        setMarkAllOpen(false);
        clearSelection();
      },
    });

  const confirmDelete = () =>
    remove.mutate(selection, {
      onSuccess: () => {
        setDeleteOpen(false);
        clearSelection();
        changeFilters({ page: 1 });
      },
    });

  const openRow = (row: Row) =>
    openMutation.mutate(row.id, {
      onSuccess: (payload) => {
        if (payload.downloadUrl) {
          openExportDownloadUrl(payload.downloadUrl);
          setViewingId(null);
          setDetail(null);
          return;
        }
        setViewingId(row.id);
        setDetail({
          title: payload.notification.title,
          body: payload.notification.body,
          subtitle: payload.notification.subtitle,
          actionUrl: payload.actionUrl,
          actionExpired: payload.actionExpired,
          exportReady: payload.notification.type === 'export_ready',
        });
      },
    });

  const rows = inbox?.rows ?? [];
  const pinned = rows.filter((row) => row.type === 'security' && row.unread);
  const pinnedIds = new Set(pinned.map((row) => row.id));
  const grouped = (['TODAY', 'THIS WEEK', 'EARLIER'] as const)
    .map((label) => ({ label, rows: rows.filter((row) => !pinnedIds.has(row.id) && row.group === label) }))
    .filter((group) => group.rows.length > 0);
  const groupLabel = { TODAY: t('portal.notifications_page.group_today'), 'THIS WEEK': t('portal.notifications_page.group_this_week'), EARLIER: t('portal.notifications_page.group_earlier') };
  // EncryptedId rotates on every inbox encode, so after a refetch `selected` can hold stale
  // ciphertexts while `selectAll` is still true — derive row checks from selectAll first.
  const isPicked = (id: string) => selectAll || selected.includes(id);
  const hasSelection = selectAll || selected.length > 0;
  const selectedCount = selectAll ? (inbox?.meta.total ?? 0) : selected.length;
  const loadFailed = inboxQuery.isError && inbox === undefined;
  const showEmpty = rows.length === 0 && pinned.length === 0 && !loadFailed;

  const toggleRow = (id: string) => {
    if (selectAll) {
      setSelectAll(false);
      setSelected(rows.map((row) => row.id).filter((rowId) => rowId !== id));
      return;
    }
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

  // Patient draws no header at all (production hides the Filament header, see the sr-only h1 below); physio hides only the title.
  const subtitle = panel === 'admin' ? t('portal.notifications_page.subtitle_admin') : undefined;

  return (
    <Page>
      {panel === 'patient' ? (
        <h1 className="sr-only">{t('portal.pages_shared_notifications_page.notifications')}</h1>
      ) : (
        <PageHeader
          title={t('portal.pages_shared_notifications_page.notifications')}
          hideTitle={panel === 'physio'}
          subtitle={subtitle}
          actions={
            panel === 'admin' ? (
              <Button variant="secondary" type="button" data-panel-broadcast onClick={() => broadcast.openWith()}>
                <Icon icon={MegaphoneIcon} />{t('portal.pages_shared_notifications_page.broadcast')}</Button>
            ) : undefined
          }
        />
      )}
      {panel === 'admin' ? <BroadcastModal form={broadcast} /> : null}

      <div ref={controlsRef} data-pt="notif-controls" className={`pt-notif-controls rounded-xl border border-[#e5e7eb] bg-card px-4 py-[0.85rem] shadow-[0_1px_2px_rgba(15,23,42,0.04)] dark:border-border dark:shadow-none ${SEARCH_GROUP}`}>
      <FilterBar
        moreIconOnly
        moreIcon={SlidersHorizontalIcon}
        moreLook="notif"
        search={{ value: searchInput, onChange: setSearchInput, placeholder: t('portal.pages_shared_notifications_page.search_notifications') }}
        moreWidth="lg"
        more={(
          <div data-pt="notif-filters" className="flex flex-col gap-4">
            <Stack gap="2">
              <Text size="label" tone="muted" weight="medium">{t('portal.pages_shared_notifications_page.type')}</Text>
              <FilterChips
                label={t('portal.pages_shared_notifications_page.type')}
                value={filters.tab}
                onChange={(value) => changeFilters({ tab: value as Tab })}
                options={TABS.map((tab) => {
                  const count = inbox?.counts[tab.count] ?? 0;
                  return { value: tab.key, label: count > 0 ? `${tab.label} ${panel === 'patient' ? formatNumber(count) : count}` : tab.label };
                })}
              />
            </Stack>
            <Stack gap="2">
              <Text size="label" tone="muted" weight="medium">{t('portal.pages_shared_notifications_page.period')}</Text>
              <FilterChips
                label={t('portal.pages_shared_notifications_page.period')}
                value={filters.range}
                onChange={(value) =>
                  changeFilters({
                    range: value as Range,
                    from: value === 'custom' ? filters.from : '',
                    to: value === 'custom' ? filters.to : '',
                  })
                }
                options={RANGES.map((range) => ({ value: range.key, label: range.label }))}
              />
            </Stack>
            {filters.range === 'custom' ? (
              <Stack gap="3">
                <Field id="notifications-custom-from" label={t('portal.pages_shared_notifications_page.from')}>
                  <DatePicker id="notifications-custom-from" aria-label={t('portal.pages_shared_notifications_page.from_date')} value={filters.from} onChange={(value) => changeFilters({ range: 'custom', from: value })} />
                </Field>
                <Field id="notifications-custom-to" label={t('portal.pages_shared_notifications_page.to')}>
                  <DatePicker id="notifications-custom-to" aria-label={t('portal.pages_shared_notifications_page.to_date')} value={filters.to} onChange={(value) => changeFilters({ range: 'custom', to: value })} />
                </Field>
                <Button variant="secondary" type="button" onClick={() => changeFilters({ range: 'all_time', from: '', to: '' })}>{t('portal.pages_shared_notifications_page.clear_range')}</Button>
              </Stack>
            ) : null}
            {filters.range !== 'all_time' && (inbox?.counts.total ?? 0) === 0 ? <Alert tone="neutral">{t('portal.pages_shared_notifications_page.no_notifications_in_this_period')}</Alert> : null}
          </div>
        )}
        moreCount={(filters.tab !== 'all' ? 1 : 0) + (filters.range !== 'all_time' ? 1 : 0)}
        active={filters.tab !== 'all' || filters.range !== 'all_time' || filters.search !== ''}
        onClear={() => {
          setSearchInput('');
          changeFilters({ tab: 'all', range: 'all_time', from: '', to: '', search: '' });
        }}
        busy={inboxQuery.isFetching}
        actions={
          <>
            <Button variant="soft" size="record" className={TINTED} type="button" icon={<Icon icon={CheckIcon} />} disabled={!hasSelection || markRead.isPending} onClick={markSelectedRead}>{t('portal.pages_shared_notifications_page.mark_read')}</Button>
            {hasSelection ? (
              <>
                <Badge tone="neutral">{selectAll ? t('portal.notifications_page.all_value_selected', { value: inbox?.meta.total ?? 0 }) : t('portal.notifications_page.value_selected', { value: selected.length })}</Badge>
                <Button variant="danger" size="record" className={COMPACT} type="button" onClick={() => setDeleteOpen(true)}>{t('portal.pages_shared_notifications_page.delete')}</Button>
                <Button variant="ghost" size="record" className={COMPACT} type="button" onClick={clearSelection}>{t('portal.pages_shared_notifications_page.cancel')}</Button>
              </>
            ) : null}
            {(inbox?.globalUnread ?? 0) > 0 ? (
              <Button variant="soft" size="record" className={TINTED} type="button" icon={<Icon icon={CheckIcon} />} data-notifications-mark-all-read onClick={() => setMarkAllOpen(true)}>{t('portal.pages_shared_notifications_page.mark_all_as_read')}</Button>
            ) : null}
          </>
        }
      />
      </div>
      {searchInput.trim().length === 1 ? <Text tone="muted">{t('portal.pages_shared_notifications_page.type_at_least_2_characters_to_search')}</Text> : null}

      <div className="flex flex-col gap-2">
        {inboxQuery.isPending ? <NotificationRowSkeleton /> : null}

        {pinned.length > 0 ? (
          <div className="flex flex-col [&_[data-slot=item-separator]]:hidden">
            <h2 className={SECTION_LABEL}>{t('portal.pages_shared_notifications_page.security_alerts')}</h2>
            <List label={t('portal.pages_shared_notifications_page.security_alerts')}>
              {pinned.map((row) => (
                <NotificationRow key={row.id} row={row} picked={isPicked(row.id)} viewing={viewingId === row.id} onToggle={() => toggleRow(row.id)} onOpen={() => openRow(row)} />
              ))}
            </List>
          </div>
        ) : null}

        {grouped.map((group, index) => (
          <div key={group.label} className="flex flex-col">
            <h2 data-pt="group-label" className={SECTION_LABEL}>{groupLabel[group.label]}</h2>
            <div className="pt-notif-list overflow-hidden rounded-lg border bg-card [&_[data-slot=item-separator]]:hidden">
              {index === 0 && rows.length > 0 ? (
                <div data-pt="select-all" className="pt-notif-selectall flex min-h-11 cursor-pointer items-center gap-2 border-b border-[#e5e7eb] bg-[#f9fafb] py-2 ps-4 pe-3 text-[13px] font-normal text-muted-foreground dark:border-border dark:bg-muted" onClick={toggleSelectAll}>
                  <Checkbox id="notifications-select-all" size="md" aria-label={t('portal.pages_shared_notifications_page.select_all_notifications')} checked={selectAll} onClick={(event) => event.stopPropagation()} onCheckedChange={toggleSelectAll} />
                  <span>{selectAll ? t('portal.notifications_page.all_value_selected', { value: inbox?.meta.total ?? 0 }) : t('portal.notifications_page.select_all_value_notifications', { value: inbox?.meta.total ?? 0 })}</span>
                </div>
              ) : null}
              <List frame="flush" label={groupLabel[group.label]}>
                {group.rows.map((row) => (
                  <NotificationRow key={row.id} row={row} picked={isPicked(row.id)} viewing={viewingId === row.id} onToggle={() => toggleRow(row.id)} onOpen={() => openRow(row)} />
                ))}
              </List>
            </div>
          </div>
        ))}

        {loadFailed ? <ErrorState onRetry={() => void inboxQuery.refetch()} retrying={inboxQuery.isFetching} /> : null}

        {showEmpty ? (
          <div data-pt="empty-state">
            {panel === 'patient' ? (
              <EmptyState appearance="physio" title={t('portal.pages_shared_notifications_page.no_notifications_yet')} description={t('portal.pages_shared_notifications_page.notifications_will_appear_here_when_there_is')} icon={BellIcon} />
            ) : (
              <EmptyState title={t('portal.pages_shared_notifications_page.no_notifications_yet')} description={t('portal.pages_shared_notifications_page.notifications_will_appear_here_when_there_is')} iconSlot={<Icon icon={BellIcon} size="md" />} />
            )}
          </div>
        ) : null}
      </div>

      {inbox && inbox.meta.total > 0 ? (
        <div data-pt="pagination"><Pagination
          variant="footer"
          total={inbox.meta.total}
          perPage={inbox.meta.per_page}
          currentPage={inbox.meta.current_page}
          hasMore={inbox.meta.current_page < inbox.meta.last_page}
          hasPrev={inbox.meta.current_page > 1}
          label={t('portal.pages_shared_notifications_page.notifications_2')}
          onPrev={() => changeFilters({ page: Math.max(1, filters.page - 1) })}
          onNext={() => changeFilters({ page: filters.page + 1 })}
        /></div>
      ) : null}

      <ConfirmModal
        title={t('portal.pages_shared_notifications_page.mark_all_as_read_2')}
        subtitle={t('portal.notifications_page.all_value_unread_notifications_will_be_marked_as', { value: inbox?.globalUnread ?? 0 })}
        dialogId="notifications-mark-all-read"
        open={markAllOpen}
        locked={markAll.isPending}
        onClose={() => setMarkAllOpen(false)}
        onConfirm={confirmMarkAll}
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
        onConfirm={confirmDelete}
        confirmLabel={t('portal.notifications_page.delete')}
        busy={remove.isPending}
        busyLabel={t('portal.notifications_page.deleting')}
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <p>{t('portal.pages_shared_notifications_page.are_you_sure_you_want_to_permanently_delete')}{selectAll ? t('portal.notifications_page.all_2') : ''}
          <strong>{panel === 'patient' ? formatNumber(selectedCount) : selectedCount}</strong>{t('portal.pages_shared_notifications_page.notification_s')}</p>
      </ConfirmModal>

      <FormModal
        title={detail?.title ?? t('portal.notifications_page.notification')}
        subtitle={detail?.subtitle}
        dialogId="notifications-detail"
        size="narrow"
        open={detail !== null}
        onClose={() => {
          setDetail(null);
          setViewingId(null);
        }}
        footer={(
          <div className="flex w-full flex-wrap items-center justify-end gap-2">
            <Button
              variant="secondary"
              type="button"
              onClick={() => {
                setDetail(null);
                setViewingId(null);
              }}
            >{t('portal.pages_shared_notifications_page.close')}</Button>
            {detail?.actionUrl && !detail.actionExpired ? (
              <ButtonAnchor href={detail.actionUrl} target="_blank" rel="noopener" icon={<Icon icon={DownloadIcon} />}>{t('portal.pages_shared_notifications_page.download')}</ButtonAnchor>
            ) : null}
          </div>
        )}
      >
        {detail ? (
          <Stack gap="3">
            <Text weight="medium">{t('portal.pages_shared_notifications_page.message')}</Text>
            <Text preWrap dir="auto">{detail.body !== '' ? detail.body : t('portal.notifications_page.no_additional_message_provided')}</Text>
            {detail.exportReady && detail.actionExpired ? <Alert tone="warning">{t('portal.pages_shared_notifications_page.this_download_link_has_expired_please')}</Alert> : null}
          </Stack>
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
  const exportRow = row.exportReady || row.exportFailed;

  return (
    <InboxRow
      from={row.from}
      subject={row.title}
      preview={row.preview}
      subjectIcon={exportRow ? <Icon icon={row.exportReady ? DownloadIcon : TriangleAlertIcon} size="sm" /> : undefined}
      dateLabel={row.dateLabel}
      dateTime={row.createdAt}
      dateTitle={row.fullDate}
      unread={row.unread}
      selected={picked || viewing}
      tone={row.exportReady ? 'export-ready' : row.exportFailed ? 'export-failed' : undefined}
      label={t(row.unread ? 'portal.notifications_page.unread_notification' : 'portal.notifications_page.read_notification', { title: row.title })}
      note={viewing ? t('portal.pages_shared_notifications_page.currently_viewing') : undefined}
      checkbox={<Checkbox size="md" aria-label={t('portal.pages_shared_notifications_page.select_notification')} checked={picked} onClick={(event) => event.stopPropagation()} onCheckedChange={onToggle} />}
      onOpen={onOpen}
    />
  );
}
