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
import { AdminNotificationRow } from '@/components/common/AdminNotificationRow';
import { formatCount } from '@/lib/admin/format';
import { DatePicker } from '@/components/common/DatePicker';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n/t';
import { cn } from '@/lib/cn';

// Filament .notif-page .tm-btn--compact: 32px, 12px padding, 13px / 600, 8px radius, 5.6px gap, 14px glyph.
const COMPACT = 'h-8 gap-[0.35rem] rounded-[0.5rem] px-3 py-0 text-[13px] font-semibold [&_svg]:size-3.5';
// Filament .fi-panel-physio .notif-page .tm-btn--secondary: primary text, 45% primary border, 12% tint.
const TINTED = `${COMPACT} border-primary/45 text-primary hover:border-primary hover:text-primary-ink`;
// Filament .notif-controls__search-field: 40.4px tall, 12px radius, grey border, 1px shadow, 24rem wide, 3px primary ring on focus.
/*
 * Patient production spacing (was styles/patient/notifications.css; CSS → Tailwind track, batch 4). The controls card sits 20px
 * above the first section label; the select-all bar is 45px (49px at <=1100); production's pagination strip (padding 8px 0 4px)
 * renders even on a single page, pulled up by the 4px difference to its column gap.
 */
const PATIENT_CONTROLS = 'mb-[-4px] [&_[data-pt=notif-filter-btn]]:w-10 [&_[data-pt=notif-filter-btn]]:min-w-10 [&_[data-pt=notif-filter-btn]]:h-11 [&_[data-pt=notif-filter-btn]]:min-h-11 upto-1100:[&>div>div:nth-child(3)>button]:h-8 upto-1100:[&>div>div:nth-child(3)>button]:min-h-8 md:[&>div]:flex-nowrap md:[&>div]:items-center md:[&>div]:gap-x-2 md:[&>div>div:nth-child(1)]:flex-[1_1_16rem] md:[&>div>div:nth-child(1)]:w-auto md:[&>div>div:nth-child(1)]:min-w-0 md:[&>div>div:nth-child(1)]:max-w-96 md:[&>div>div:nth-child(1)_div:has(>[data-slot=input-group])]:w-full md:[&>div>div:nth-child(2)]:shrink-0 md:[&>div>div:nth-child(3)]:flex-nowrap md:[&>div>div:nth-child(3)]:shrink-0 md:[&>div>div:nth-child(3)]:gap-[0.45rem] upto-767:[&>div]:grid upto-767:[&>div]:grid-cols-[minmax(0,1fr)_auto] upto-767:[&>div]:gap-[0.75rem_0.5rem] upto-767:[&>div]:items-center upto-767:[&>div>div:nth-child(3)]:col-span-full upto-767:[&>div>div:nth-child(3)]:flex-wrap upto-767:[&>div>div:nth-child(3)]:gap-[0.45rem] upto-767:[&>div>div:nth-child(3)>button]:flex-[1_1_100%] upto-767:[&>div>div:nth-child(3)>button]:min-w-0 dark:bg-[#111c34] dark:border-[rgba(255,255,255,0.28)] dark:[box-shadow:none] dark:text-white dark:[&_[data-slot=input-group]]:bg-[#111c34] dark:[&_[data-slot=input-group]]:border-[rgba(255,255,255,0.28)] dark:[&_[data-slot=input-group]]:[box-shadow:none] dark:[&_[data-slot=input-group]]:text-white dark:[&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:border-[rgba(255,255,255,0.28)] dark:[&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:[box-shadow:none] dark:[&_[data-slot=input-group]_:is(input,svg)]:text-white dark:[&_input::placeholder]:text-[rgba(255,255,255,0.74)] dark:[&_[data-pt=notif-filter-btn]]:bg-[#111c34] dark:[&_[data-pt=notif-filter-btn]]:border-[rgba(255,255,255,0.28)] dark:[&_[data-pt=notif-filter-btn]]:[box-shadow:none] dark:[&_[data-pt=notif-filter-btn]]:text-white dark:[&_[data-pt=notif-filter-btn]_svg]:text-white dark:[&_[data-pt=notif-filter-btn]:hover]:bg-[#182744]! dark:[&_[data-pt=notif-filter-btn][aria-expanded=true]]:bg-[#182744]!';
/** The patient dark filter popover and phone drawer (portaled, so the classes travel through FilterBar's moreContentClassName). */
const PATIENT_FILTERS = 'dark:bg-[#111c34] dark:border-[rgba(255,255,255,0.28)] dark:[box-shadow:none] dark:text-white dark:[&_:is(span,p,label,h2,h3,legend,button,input)]:text-white dark:[&_[data-slot=toggle-group-item][data-slot=toggle-group-item]]:bg-[#111c34] dark:[&_[data-slot=toggle-group-item][data-slot=toggle-group-item]]:border-[rgba(255,255,255,0.28)] dark:[&_[data-slot=toggle-group-item][data-slot=toggle-group-item]:hover]:bg-[#182744] dark:[&_[data-slot=toggle-group-item][data-slot=toggle-group-item][data-state=on][data-state=on]]:bg-[#1f3354] dark:[&_[data-slot=toggle-group-item][data-slot=toggle-group-item][data-state=on][data-state=on]]:border-[rgba(255,255,255,0.32)] dark:[&_:is(input,[data-slot=input-group])]:bg-[#111c34] dark:[&_:is(input,[data-slot=input-group])]:border-[rgba(255,255,255,0.28)]';
const PATIENT_LIST = 'not-dark:[&_[data-pt=row]]:text-[#111827] [&_[data-pt=row-title]]:gap-[normal] [&_[data-pt=row-title]>span[aria-hidden=true]]:me-[6px] [&_[data-pt=row-title]]:leading-[1.35] [&_[data-pt=row-title]~span:not([aria-hidden])]:leading-[1.35] upto-1100:[&_[data-pt=row]]:items-start upto-1100:[&_[data-pt=row]]:gap-y-[0.35rem] upto-1100:[&_[data-pt=row]]:gap-x-2 upto-1100:[&_[data-pt=row]>div:nth-of-type(2)]:grid upto-1100:[&_[data-pt=row]>div:nth-of-type(2)]:grid-cols-[minmax(0,1fr)] upto-1100:[&_[data-pt=row]>div:nth-of-type(2)]:gap-[0.2rem] upto-1100:[&_[data-pt=row]>div:nth-of-type(2)]:items-start upto-1100:[&_[data-pt=row-title]]:block upto-1100:[&_[data-pt=row-title]]:max-w-none upto-1100:[&_[data-pt=row-title]]:overflow-visible upto-1100:[&_[data-pt=row-title]]:text-clip upto-1100:[&_[data-pt=row-title]]:whitespace-normal upto-1100:[&_[data-pt=row-title]]:[overflow-wrap:anywhere] upto-1100:[&_[data-pt=row-title]~span:not([aria-hidden])]:block upto-1100:[&_[data-pt=row-title]~span:not([aria-hidden])]:max-w-none upto-1100:[&_[data-pt=row-title]~span:not([aria-hidden])]:overflow-visible upto-1100:[&_[data-pt=row-title]~span:not([aria-hidden])]:text-clip upto-1100:[&_[data-pt=row-title]~span:not([aria-hidden])]:whitespace-normal upto-1100:[&_[data-pt=row-title]~span:not([aria-hidden])]:[overflow-wrap:anywhere] upto-1100:[&_[data-pt=row-title]>span:not([aria-hidden])]:overflow-visible upto-1100:[&_[data-pt=row-title]>span:not([aria-hidden])]:text-clip upto-1100:[&_[data-pt=row-title]>span:not([aria-hidden])]:whitespace-normal min-[641px]:upto-1100:[&_[data-pt=row]]:grid-cols-[44px_minmax(0,1fr)_auto_auto] min-[641px]:upto-1100:[&_[data-pt=row]>div:nth-of-type(2)]:[grid-column:2] [&_[data-pt~=row-time]]:[unicode-bidi:isolate] [&_[data-pt~=row-time]]:[direction:ltr] rtl:[&_[data-pt~=row-time]]:[text-align:left] dark:bg-[#111c34] dark:border-[rgba(255,255,255,0.28)] dark:[box-shadow:none] dark:text-white dark:[&_[role=listitem]]:border-[rgba(255,255,255,0.28)] dark:[&_[role=button]_:is(div,span,time)]:text-white dark:[&_[role=button]]:bg-[#111c34]! dark:[&_[role=button]]:[border-inline-start-color:rgba(255,255,255,0.28)] dark:[&_[role=button]:hover]:bg-[#182744]! dark:[&_[role=button]:is([data-unread=true],[data-selected=true]):hover]:bg-[#284268]! dark:[&_[role=checkbox]]:bg-[#0b1326] dark:[&_[role=checkbox]]:border-[rgba(255,255,255,0.42)]';
const PATIENT_SELECT_ALL = 'h-[45px] min-h-[45px] upto-1100:h-[49px] upto-1100:min-h-[49px] dark:bg-[#111c34] dark:border-[rgba(255,255,255,0.28)] dark:[box-shadow:none] dark:text-white dark:[&_[role=checkbox]]:bg-[#0b1326] dark:[&_[role=checkbox]]:border-[rgba(255,255,255,0.42)]';
const PATIENT_PAGINATION = 'flex justify-stretch [margin-block-start:-0.25rem] pt-[8px] px-0 pb-[4px] [&>nav]:w-full dark:[&_:is(p,strong,span,button)]:text-white';
const SEARCH_GROUP = '[&_[data-slot=input-group]]:h-[2.525rem] [&_[data-slot=input-group]]:rounded-xl [&_[data-slot=input-group]]:border-[#e5e7eb] [&_[data-slot=input-group]]:shadow-[0_1px_2px_rgba(15,23,42,0.04)] [&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:border-primary/22 [&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:ring-[3px] [&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:ring-primary/8 [&_div:has(>[data-slot=input-group])]:sm:w-96';
const SEARCH_GROUP_DARK = 'dark:[&_[data-slot=input-group]]:border-border dark:[&_[data-slot=input-group]]:shadow-none dark:[&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:border-primary/28 dark:[&_[data-slot=input-group]:has([data-slot=input-group-control]:focus-visible)]:ring-primary/18';
// Filament .notif-section-label: 0.72rem / 700, 0.08em tracking, uppercase, 0.75rem above and 0.5rem below.
// Admin: the same label from the admin tokens.
const ADMIN_SECTION_LABEL = 'mb-2 mt-3 text-xs font-semibold uppercase tracking-wide text-muted-foreground';
const SECTION_LABEL = 'mb-2 mt-3 text-[0.72rem] font-bold uppercase tracking-[0.08em] text-[#6b7280]';
const SECTION_LABEL_DARK = 'dark:text-muted-foreground';
const PATIENT_SECTION_LABEL_DARK = 'dark:text-white';

const PORTAL = {
  activity: 'portal.notifications_page.activity',
  all: 'portal.notifications_page.all',
  all_2: 'portal.notifications_page.all_2',
  all_time: 'portal.notifications_page.all_time',
  all_value_selected: 'portal.notifications_page.all_value_selected',
  all_value_unread_notifications_will_be_marked_as: 'portal.notifications_page.all_value_unread_notifications_will_be_marked_as',
  are_you_sure_you_want_to_permanently_delete: 'portal.pages_shared_notifications_page.are_you_sure_you_want_to_permanently_delete',
  broadcast: 'portal.pages_shared_notifications_page.broadcast',
  cancel: 'portal.pages_shared_notifications_page.cancel',
  clear_range: 'portal.pages_shared_notifications_page.clear_range',
  close: 'portal.pages_shared_notifications_page.close',
  confirm_delete: 'portal.notifications_page.delete',
  confirm_mark_all: 'portal.notifications_page.mark_all_as_read',
  currently_viewing: 'portal.pages_shared_notifications_page.currently_viewing',
  custom: 'portal.notifications_page.custom',
  delete: 'portal.pages_shared_notifications_page.delete',
  delete_notifications: 'portal.pages_shared_notifications_page.delete_notifications',
  deleting: 'portal.notifications_page.deleting',
  download: 'portal.pages_shared_notifications_page.download',
  from: 'portal.pages_shared_notifications_page.from',
  from_date: 'portal.pages_shared_notifications_page.from_date',
  group_earlier: 'portal.notifications_page.group_earlier',
  group_this_week: 'portal.notifications_page.group_this_week',
  group_today: 'portal.notifications_page.group_today',
  mark_all_as_read: 'portal.pages_shared_notifications_page.mark_all_as_read',
  mark_all_as_read_2: 'portal.pages_shared_notifications_page.mark_all_as_read_2',
  mark_read: 'portal.pages_shared_notifications_page.mark_read',
  marking: 'portal.notifications_page.marking',
  message: 'portal.pages_shared_notifications_page.message',
  no_additional_message_provided: 'portal.notifications_page.no_additional_message_provided',
  no_notifications_in_this_period: 'portal.pages_shared_notifications_page.no_notifications_in_this_period',
  no_notifications_yet: 'portal.pages_shared_notifications_page.no_notifications_yet',
  notification: 'portal.notifications_page.notification',
  notification_s: 'portal.pages_shared_notifications_page.notification_s',
  notifications: 'portal.pages_shared_notifications_page.notifications',
  notifications_2: 'portal.pages_shared_notifications_page.notifications_2',
  notifications_will_appear_here_when_there_is: 'portal.pages_shared_notifications_page.notifications_will_appear_here_when_there_is',
  page_title: 'portal.notifications_page.notifications',
  period: 'portal.pages_shared_notifications_page.period',
  read_notification: 'portal.notifications_page.read_notification',
  search_notifications: 'portal.pages_shared_notifications_page.search_notifications',
  security_alerts: 'portal.pages_shared_notifications_page.security_alerts',
  select_all_notifications: 'portal.pages_shared_notifications_page.select_all_notifications',
  select_all_value_notifications: 'portal.notifications_page.select_all_value_notifications',
  select_notification: 'portal.pages_shared_notifications_page.select_notification',
  subtitle: 'portal.notifications_page.subtitle_admin',
  system: 'portal.notifications_page.system',
  this_action_cannot_be_undone: 'portal.notifications_page.this_action_cannot_be_undone',
  this_download_link_has_expired_please: 'portal.pages_shared_notifications_page.this_download_link_has_expired_please',
  this_month: 'portal.notifications_page.this_month',
  this_week: 'portal.notifications_page.this_week',
  this_will_mark_all: 'portal.pages_shared_notifications_page.this_will_mark_all',
  to: 'portal.pages_shared_notifications_page.to',
  to_date: 'portal.pages_shared_notifications_page.to_date',
  today: 'portal.notifications_page.today',
  type: 'portal.pages_shared_notifications_page.type',
  type_at_least_2_characters_to_search: 'portal.pages_shared_notifications_page.type_at_least_2_characters_to_search',
  unread: 'portal.notifications_page.unread',
  unread_notification: 'portal.notifications_page.unread_notification',
  unread_notification_s_as_read_this_cannot_be: 'portal.pages_shared_notifications_page.unread_notification_s_as_read_this_cannot_be',
  value_selected: 'portal.notifications_page.value_selected',
} as const;

type Copy = keyof typeof PORTAL;

/** The page's words: from `admin.notifications_page.*` on the admin panel (English), from `portal.*` on Patient and Physio (unchanged). */
function useCopy() {
  const admin = spaConfig().panel === 'admin';

  return (key: Copy, replace?: Parameters<typeof t>[1]) => t(admin ? `admin.notifications_page.${key}` : PORTAL[key], replace);
}

/**
 * Shared notifications inbox. One page for Patient, Physio and Admin. Admin broadcast stays BroadcastModal.
 */

const TABS = [
  { key: 'all', labelKey: 'all', count: 'total' },
  { key: 'unread', labelKey: 'unread', count: 'unread' },
  { key: 'system', labelKey: 'system', count: 'system' },
  { key: 'activity', labelKey: 'activity', count: 'activity' },
] as const;

const RANGES = [
  { key: 'today', labelKey: 'today' },
  { key: 'this_week', labelKey: 'this_week' },
  { key: 'this_month', labelKey: 'this_month' },
  { key: 'all_time', labelKey: 'all_time' },
  { key: 'custom', labelKey: 'custom' },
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
  const admin = panel === 'admin';
  const c = useCopy();
  usePageMeta({ title: c('page_title') });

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

  const filterCount = (filters.tab !== 'all' ? 1 : 0) + (filters.range !== 'all_time' ? 1 : 0);
  const rows = inbox?.rows ?? [];
  const pinned = rows.filter((row) => row.type === 'security' && row.unread);
  const pinnedIds = new Set(pinned.map((row) => row.id));
  const grouped = (['TODAY', 'THIS WEEK', 'EARLIER'] as const)
    .map((label) => ({ label, rows: rows.filter((row) => !pinnedIds.has(row.id) && row.group === label) }))
    .filter((group) => group.rows.length > 0);
  const groupLabel = { TODAY: c('group_today'), 'THIS WEEK': c('group_this_week'), EARLIER: c('group_earlier') };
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

  const subtitle = admin ? c('subtitle') : undefined;

  return (
    <Page>
      {panel === 'admin' ? (
        <PageHeader
          layout="admin"
          title={c('notifications')}
          subtitle={subtitle}
          actions={(
            <Button variant="secondary" type="button" data-panel-broadcast onClick={() => broadcast.openWith()}>
              <Icon icon={MegaphoneIcon} />{c('broadcast')}</Button>
          )}
        />
      ) : (
        <h1 className={panel === 'patient' ? undefined : 'sr-only'}>{c('notifications')}</h1>
      )}
      {panel === 'admin' ? <BroadcastModal form={broadcast} /> : null}

      <div ref={controlsRef} data-pt="notif-controls" className={admin ? 'rounded-xl border border-border bg-card px-4 py-3 shadow-card' : cn('pt-notif-controls rounded-xl border border-[#e5e7eb] bg-card px-3 py-2 shadow-[0_1px_2px_rgba(15,23,42,0.04)]', SEARCH_GROUP, panel === 'patient' ? PATIENT_CONTROLS : cn('dark:border-border dark:shadow-none', SEARCH_GROUP_DARK))}>
      <FilterBar
        {...(admin ? { appearance: 'admin' as const, activeCount: filterCount + (filters.search !== '' ? 1 : 0) } : { moreIconOnly: true, moreIcon: SlidersHorizontalIcon, moreLook: 'notif' as const })}
        search={{ value: searchInput, onChange: setSearchInput, placeholder: c('search_notifications') }}
        moreWidth="lg"
        moreContentClassName={panel === 'patient' ? PATIENT_FILTERS : undefined}
        more={(
          <div data-pt="notif-filters" className="flex flex-col gap-4">
            <Stack gap="2">
              <Text size="label" tone="muted" weight="medium">{c('type')}</Text>
              <FilterChips
                label={c('type')}
                value={filters.tab}
                onChange={(value) => changeFilters({ tab: value as Tab })}
                options={TABS.map((tab) => {
                  const count = inbox?.counts[tab.count] ?? 0;
                  return { value: tab.key, label: count > 0 ? `${c(tab.labelKey)} ${panel === 'patient' ? formatNumber(count) : count}` : c(tab.labelKey) };
                })}
              />
            </Stack>
            <Stack gap="2">
              <Text size="label" tone="muted" weight="medium">{c('period')}</Text>
              <FilterChips
                label={c('period')}
                value={filters.range}
                onChange={(value) =>
                  changeFilters({
                    range: value as Range,
                    from: value === 'custom' ? filters.from : '',
                    to: value === 'custom' ? filters.to : '',
                  })
                }
                options={RANGES.map((range) => ({ value: range.key, label: c(range.labelKey) }))}
              />
            </Stack>
            {filters.range === 'custom' ? (
              <Stack gap="3">
                <Field id="notifications-custom-from" label={c('from')}>
                  <DatePicker id="notifications-custom-from" aria-label={c('from_date')} value={filters.from} onChange={(value) => changeFilters({ range: 'custom', from: value })} />
                </Field>
                <Field id="notifications-custom-to" label={c('to')}>
                  <DatePicker id="notifications-custom-to" aria-label={c('to_date')} value={filters.to} onChange={(value) => changeFilters({ range: 'custom', to: value })} />
                </Field>
                <Button variant="secondary" type="button" onClick={() => changeFilters({ range: 'all_time', from: '', to: '' })}>{c('clear_range')}</Button>
              </Stack>
            ) : null}
            {filters.range !== 'all_time' && (inbox?.counts.total ?? 0) === 0 ? <Alert tone="neutral">{c('no_notifications_in_this_period')}</Alert> : null}
          </div>
        )}
        moreCount={filterCount}
        active={filters.tab !== 'all' || filters.range !== 'all_time' || filters.search !== ''}
        onClear={() => {
          setSearchInput('');
          changeFilters({ tab: 'all', range: 'all_time', from: '', to: '', search: '' });
        }}
        busy={inboxQuery.isFetching}
        actions={
          admin ? (
            <>
              <Button variant="secondary" type="button" icon={<Icon icon={CheckIcon} />} disabled={!hasSelection || markRead.isPending} onClick={markSelectedRead}>{c('mark_read')}</Button>
              {hasSelection ? (
                <>
                  <Badge tone="neutral">{selectAll ? c('all_value_selected', { value: inbox?.meta.total ?? 0 }) : c('value_selected', { value: selected.length })}</Badge>
                  <Button writes variant="danger-outline" type="button" onClick={() => setDeleteOpen(true)}>{c('delete')}</Button>
                  <Button variant="ghost" type="button" onClick={clearSelection}>{c('cancel')}</Button>
                </>
              ) : null}
              {(inbox?.globalUnread ?? 0) > 0 ? (
                <Button variant="secondary" type="button" icon={<Icon icon={CheckIcon} />} data-notifications-mark-all-read onClick={() => setMarkAllOpen(true)}>{c('mark_all_as_read')}</Button>
              ) : null}
            </>
          ) : (
          <>
            {(panel !== 'patient' || hasSelection) && <Button variant="soft" size="record" faceClassName={TINTED} type="button" icon={<Icon icon={CheckIcon} />} disabled={!hasSelection || markRead.isPending} onClick={markSelectedRead}>{c('mark_read')}</Button>}
            {hasSelection ? (
              <>
                <Badge tone="neutral">{selectAll ? c('all_value_selected', { value: inbox?.meta.total ?? 0 }) : c('value_selected', { value: selected.length })}</Badge>
                <Button writes variant="danger" size="record" faceClassName={COMPACT} type="button" onClick={() => setDeleteOpen(true)}>{c('delete')}</Button>
                <Button variant="ghost" size="record" faceClassName={COMPACT} type="button" onClick={clearSelection}>{c('cancel')}</Button>
              </>
            ) : null}
            {(inbox?.globalUnread ?? 0) > 0 ? (
              <Button variant="soft" size="record" faceClassName={TINTED} type="button" icon={<Icon icon={CheckIcon} />} data-notifications-mark-all-read onClick={() => setMarkAllOpen(true)}>{c('mark_all_as_read')}</Button>
            ) : null}
          </>
          )
        }
      />
      </div>
      {searchInput.trim().length === 1 ? <Text tone="muted">{c('type_at_least_2_characters_to_search')}</Text> : null}

      <div className="flex flex-col gap-2">
        {inboxQuery.isPending ? <NotificationRowSkeleton /> : null}

        {pinned.length > 0 ? (
          <div className="flex flex-col [&_[data-slot=item-separator]]:hidden">
            <h2 className={admin ? ADMIN_SECTION_LABEL : cn(SECTION_LABEL, SECTION_LABEL_DARK)}>{c('security_alerts')}</h2>
            <List label={c('security_alerts')}>
              {pinned.map((row) => (
                <NotificationRow key={row.id} row={row} picked={isPicked(row.id)} viewing={viewingId === row.id} onToggle={() => toggleRow(row.id)} onOpen={() => openRow(row)} />
              ))}
            </List>
          </div>
        ) : null}

        {grouped.map((group, index) => (
          <div key={group.label} className="flex flex-col">
            <h2 data-pt="group-label" className={admin ? ADMIN_SECTION_LABEL : cn(SECTION_LABEL, panel === 'patient' ? PATIENT_SECTION_LABEL_DARK : SECTION_LABEL_DARK)}>{groupLabel[group.label]}</h2>
            <div className={admin ? 'overflow-hidden rounded-lg border bg-card [&_[data-slot=item-separator]]:hidden' : cn('pt-notif-list overflow-hidden rounded-lg border bg-card [&_[data-slot=item-separator]]:hidden', panel === 'patient' && PATIENT_LIST)}>
              {index === 0 && rows.length > 0 ? (
                <div data-pt="select-all" className={admin ? 'flex min-h-11 cursor-pointer items-center gap-2 border-b border-border bg-muted/40 py-2 ps-4 pe-3 text-sm text-muted-foreground' : cn('pt-notif-selectall flex min-h-11 cursor-pointer items-center gap-2 border-b border-[#e5e7eb] bg-[#f9fafb] py-2 ps-4 pe-3 text-[13px] font-normal text-muted-foreground', panel === 'patient' ? PATIENT_SELECT_ALL : 'dark:border-border dark:bg-muted')} onClick={toggleSelectAll}>
                  <Checkbox id="notifications-select-all" size="md" aria-label={c('select_all_notifications')} checked={selectAll} onClick={(event) => event.stopPropagation()} onCheckedChange={toggleSelectAll} />
                  <span>{selectAll ? c('all_value_selected', { value: inbox?.meta.total ?? 0 }) : c('select_all_value_notifications', { value: inbox?.meta.total ?? 0 })}</span>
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
            {admin ? (
              <EmptyState appearance="admin" title={c('no_notifications_yet')} description={c('notifications_will_appear_here_when_there_is')} icon={BellIcon} />
            ) : panel === 'patient' ? (
              <EmptyState appearance="physio" title={c('no_notifications_yet')} description={c('notifications_will_appear_here_when_there_is')} icon={BellIcon} />
            ) : (
              <EmptyState title={c('no_notifications_yet')} description={c('notifications_will_appear_here_when_there_is')} iconSlot={<Icon icon={BellIcon} size="md" />} />
            )}
          </div>
        ) : null}
      </div>

      {inbox && inbox.meta.total > 0 ? (
        <div data-pt="pagination" className={panel === 'patient' ? PATIENT_PAGINATION : undefined}><Pagination
          variant="footer"
          look={admin ? 'admin' : undefined}
          total={inbox.meta.total}
          perPage={inbox.meta.per_page}
          currentPage={inbox.meta.current_page}
          hasMore={inbox.meta.current_page < inbox.meta.last_page}
          hasPrev={inbox.meta.current_page > 1}
          label={c('notifications_2')}
          onPrev={() => changeFilters({ page: Math.max(1, filters.page - 1) })}
          onNext={() => changeFilters({ page: filters.page + 1 })}
        /></div>
      ) : null}

      <ConfirmModal
        title={c('mark_all_as_read_2')}
        subtitle={c('all_value_unread_notifications_will_be_marked_as', { value: inbox?.globalUnread ?? 0 })}
        dialogId="notifications-mark-all-read"
        open={markAllOpen}
        locked={markAll.isPending}
        onClose={() => setMarkAllOpen(false)}
        onConfirm={confirmMarkAll}
        confirmLabel={c('confirm_mark_all')}
        busy={markAll.isPending}
        busyLabel={c('marking')}
        confirmDisabled={markAll.isPending}
      >
        <p>{c('this_will_mark_all')}<strong>{inbox?.globalUnread ?? 0}</strong>{c('unread_notification_s_as_read_this_cannot_be')}</p>
      </ConfirmModal>

      <ConfirmModal writes
        title={c('delete_notifications')}
        subtitle={c('this_action_cannot_be_undone')}
        dialogId="notifications-bulk-delete"
        open={deleteOpen}
        locked={remove.isPending}
        onClose={() => setDeleteOpen(false)}
        onConfirm={confirmDelete}
        confirmLabel={c('confirm_delete')}
        busy={remove.isPending}
        busyLabel={c('deleting')}
        confirmDisabled={remove.isPending}
        variant="danger"
        impact={admin ? <Text weight="medium">{t('admin.notifications_page.delete_impact', { count: formatCount(selectedCount) })}</Text> : undefined}
      >
        <p>{c('are_you_sure_you_want_to_permanently_delete')}{selectAll ? c('all_2') : ''}
          <strong>{panel === 'patient' ? formatNumber(selectedCount) : selectedCount}</strong>{c('notification_s')}</p>
      </ConfirmModal>

      <FormModal
        title={detail?.title ?? c('notification')}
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
            >{c('close')}</Button>
            {detail?.actionUrl && !detail.actionExpired ? (
              <ButtonAnchor href={detail.actionUrl} target="_blank" rel="noopener" icon={<Icon icon={DownloadIcon} />}>{c('download')}</ButtonAnchor>
            ) : null}
          </div>
        )}
      >
        {detail ? (
          <Stack gap="3">
            <Text weight="medium">{c('message')}</Text>
            <Text preWrap dir="auto">{detail.body !== '' ? detail.body : c('no_additional_message_provided')}</Text>
            {detail.exportReady && detail.actionExpired ? <Alert tone="warning">{c('this_download_link_has_expired_please')}</Alert> : null}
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
  const c = useCopy();
  const admin = spaConfig().panel === 'admin';
  const exportRow = row.exportReady || row.exportFailed;
  const subjectIcon = exportRow ? <Icon icon={row.exportReady ? DownloadIcon : TriangleAlertIcon} size="sm" /> : undefined;
  const label = c(row.unread ? 'unread_notification' : 'read_notification', { title: row.title });
  const note = viewing ? c('currently_viewing') : undefined;
  const selectLabel = spaConfig().panel === 'patient' ? c('select_notification') + ' · ' + row.title : c('select_notification');
  const checkbox = <Checkbox size="md" aria-label={selectLabel} checked={picked} onClick={(event) => event.stopPropagation()} onCheckedChange={onToggle} />;

  if (admin) {
    return (
      <AdminNotificationRow
        from={row.from}
        subject={row.title}
        preview={row.preview}
        subjectIcon={subjectIcon}
        dateLabel={row.dateLabel}
        dateTime={row.createdAt}
        dateTitle={row.fullDate}
        unread={row.unread}
        selected={picked || viewing}
        failed={row.exportFailed}
        ready={row.exportReady}
        label={label}
        note={note}
        checkbox={checkbox}
        onOpen={onOpen}
      />
    );
  }

  return (
    <InboxRow
      from={row.from}
      subject={row.title}
      preview={row.preview}
      subjectIcon={subjectIcon}
      dateLabel={row.dateLabel}
      dateTime={row.createdAt}
      dateTitle={row.fullDate}
      unread={row.unread}
      selected={picked || viewing}
      tone={row.exportReady ? 'export-ready' : row.exportFailed ? 'export-failed' : undefined}
      label={label}
      note={note}
      checkbox={checkbox}
      onOpen={onOpen}
    />
  );
}
