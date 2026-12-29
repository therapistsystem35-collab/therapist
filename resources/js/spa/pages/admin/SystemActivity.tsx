import { useTableView } from './useTableView';
import { useListState } from '@/lib/admin/listState';
import { useEffect, useRef, useState } from 'react';
import { FilterSlot, Stack } from '@/components/common/layout/layout';
import { Disclosure } from '@/components/common/Disclosure';
import { Text } from '@/components/common/Text';
import {
  ArrowUpRightIcon,
  BellIcon,
  CalendarDaysIcon,
  CircleAlertIcon,
  ClipboardListIcon,
  DownloadIcon,
  type IconComponent,
  ShieldCheckIcon,
  EyeIcon,
  Icon,
  SquarePenIcon,
  UploadIcon,
  UserPlusIcon,
} from '@/components/common/icons';
import { FilterSelect } from '@/components/common/FilterSelect';
import { DateRangeFilter } from '@/components/common/DateRangeFilter';
import { FilterBar } from '@/components/common/FilterBar';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { useSystemActivity, type ActivityRow } from '../../lib/api/admin/system';
import type { Option } from '../../lib/api/types';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { Combobox } from '@/components/common/Combobox';
import { t } from '@/lib/i18n/t';
import { emptyValue, formatCount } from '@/lib/admin/format';

const DATE_PRESETS: Option[] = [
  { value: 'all', get label() { return t('admin.system_activity.all_time'); } },
  { value: '24h', get label() { return t('admin.system_activity.24_hours'); } },
  { value: '7d', get label() { return t('admin.system_activity.7_days'); } },
  { value: '30d', get label() { return t('admin.system_activity.30_days'); } },
];

const PER_PAGE_OPTIONS = [100, 200, 500];

/** A link's 44px hit area without taller rows: a pseudo-element grows the target, not the layout. */
const HIT_LINK = 'relative inline-flex items-center gap-1 after:absolute after:inset-x-0 after:-inset-y-3 after:content-[\'\']';

type IconType = IconComponent;

/**
 * Ops activity feed. Custom From/To do not filter until Apply.
 * Actor and row ids from the API are EncryptedId strings.
 */
type ActivityChange = ActivityRow['changes'][number];

/** The event's field changes, in the admin table like every other admin table. */
function changeColumns(): DataTableColumn<ActivityChange>[] {
  return [
    { key: 'label', header: t('admin.system_activity.field'), primary: true },
    { key: 'before', header: t('admin.system_activity.before'), wrap: true },
    { key: 'after', header: t('admin.system_activity.after'), wrap: true },
  ];
}

export function SystemActivityPage() {
  usePageMeta({ title: t('admin.system_activity.system_activity'), breadcrumbs: [{ url: null, label: t('admin.system_activity.system_activity') }] });

  const feedRef = useRef<HTMLDivElement>(null);
  const [search, setSearch] = useListState('search', '');
  const [panel, setPanel] = useListState('panel', 'all');
  const [action, setAction] = useListState('action', 'all');
  const [actor, setActor] = useListState('actor', 'all');
  const [entity, setEntity] = useListState('entity', 'all');
  const [datePreset, setDatePreset] = useListState('datePreset', 'all');
  const [appliedFrom, setAppliedFrom] = useListState('appliedFrom', '');
  const [appliedTo, setAppliedTo] = useListState('appliedTo', '');
  const [perPage, setPerPage] = useListState('perPage', 100);
  const [cursor, setCursor] = useListState<string | null>('cursor', null);
  const [offset, setOffset] = useListState('offset', 0);
  const [viewing, setViewing] = useState<ActivityRow | null>(null);

  const resetCursor = () => {
    setCursor(null);
    setOffset(0);
  };
  const query = search.trim();

  useEffect(() => {
    const close = (event: MouseEvent) => {
      document.querySelectorAll('[data-ops-activity] details[open]').forEach((node) => {
        if (node instanceof HTMLElement && !node.contains(event.target as Node)) {
          node.removeAttribute('open');
        }
      });
    };
    document.addEventListener('click', close);
    return () => document.removeEventListener('click', close);
  }, []);

  const list = useSystemActivity({
    search: query,
    panel,
    action,
    actor,
    entity,
    datePreset,
    dateFrom: datePreset === 'custom' ? appliedFrom : '',
    dateTo: datePreset === 'custom' ? appliedTo : '',
    perPage,
    cursor: cursor ?? '',
  });

  const [fellBackAt, setFellBackAt] = useState(0);
  if (list.data?.fell_back && !list.isPlaceholderData && list.dataUpdatedAt !== fellBackAt) {
    setFellBackAt(list.dataUpdatedAt);
    setCursor(null);
    setOffset(0);
  }

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const options = list.data?.options;
  const panels = options?.panels ?? [];
  const actions = options?.actions ?? [];
  const actors = options?.actors ?? [];
  const entities = options?.entities ?? [];
  const rowOffset = list.data?.fell_back ? 0 : offset;
  const activeCount = [query !== '', panel !== 'all', action !== 'all', actor !== 'all', entity !== 'all', hasDateFilter(datePreset, appliedFrom, appliedTo)].filter(Boolean).length;
  const active = hasActiveFilters({ search: query, panel, action, actor, entity, datePreset, appliedFrom, appliedTo });

  if (action !== 'all' && actions.length > 0 && !list.isPlaceholderData && !actions.some((option) => option.value === action)) {
    setAction('all');
  }

  const choosePanel = (value: string) => {
    setPanel(value);
    resetCursor();
  };

  const choosePreset = (value: string) => {
    setDatePreset(value);
    setAppliedFrom('');
    setAppliedTo('');
    resetCursor();
  };

  const applyDates = (range: { from: string; to: string }) => {
    setDatePreset('custom');
    setAppliedFrom(range.from);
    setAppliedTo(range.to);
    resetCursor();
  };

  const clearFilters = () => {
    setSearch('');
    setPanel('all');
    setAction('all');
    setActor('all');
    setEntity('all');
    setDatePreset('all');
    setAppliedFrom('');
    setAppliedTo('');
    resetCursor();
  };

  const scrollFeed = () => {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    feedRef.current?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
  };

  const actionsFor = (row: ActivityRow) => (
    <RowActions label={row.description} primary={{ label: t('admin.system_activity.view_details'), icon: <Icon icon={EyeIcon} />, onSelect: () => setViewing(row) }} />
  );

  const columns: DataTableColumn<ActivityRow>[] = [
    {
      key: 'no',
      header: t('admin.system_activity.no'),
      render: (row) => formatCount(rowOffset + rows.findIndex((item) => item.id === row.id) + 1),
    },
    {
      key: 'time',
      header: t('admin.system_activity.time'),
      render: (row) => (
        <span className="flex flex-col gap-1">
          {row.timestamp !== '-' && row.time_iso ? (
            <>
              <time dateTime={row.time_iso} title={`${row.timestamp} ${list.data?.timezone ?? ''}`}>{row.time_ago}</time>
              <Text as="span" tone="inherit">{row.time_exact}</Text>
            </>
          ) : (
            <Text as="span" tone="inherit">{t('admin.system_activity.time_not_recorded')}</Text>
          )}
        </span>
      ),
    },
    {
      key: 'who',
      primary: true,
      header: t('admin.system_activity.who'),
      render: (row) => <IdentityCell name={row.actor} subtitle={row.actor_role} initials={initial(row.actor)} />,
    },
    {
      key: 'what',
      header: t('admin.system_activity.what_happened'),
      truncate: true,
      titleOf: (row) => row.description,
      render: (row) => <ActivityEvent row={row} />,
    },
    {
      key: 'about',
      header: t('admin.system_activity.about'),
      wrap: true,
      render: (row) => (row.about.trim() === '' ? emptyValue() : <ActivityEvent row={row} mode="entity" />),
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.system_activity.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('SystemActivity', columns, 'xl');

  return (
    <Page>
      <div data-ops-activity="" className="flex flex-col gap-4">
        <PageHeader actions={tableView.control} layout="admin" title={t('admin.system_activity.system_activity')} subtitle={t('admin.system_activity.readable_business_and_security_events_with_technical_audit')} />

        <div className="flex flex-col gap-4" ref={feedRef}>
          {list.data ? (
            <FilterBar
              search={{ value: search, onChange: (value) => { setSearch(value); resetCursor(); }, placeholder: t('admin.system_activity.search_action_actor_entity_or_email'), debounceMs: 300 }}
              filters={
                <>
                  <FilterSlot>
                    <FilterSelect
                      label={t('admin.system_activity.panel')}
                      value={panel}
                      options={panels.map((option) => ({ value: option.value, label: option.label }))}
                      onChange={choosePanel}
                    />
                  </FilterSlot>
                  <FilterSlot><ActorFilter actors={actors} value={actor} onChange={(value) => { setActor(value); resetCursor(); }} /></FilterSlot>
                  <FilterSlot><OptionFilter label={t('admin.system_activity.action_type')} allLabel={t('admin.system_activity.all_action_types')} options={actions} value={action} searchPlaceholder={t('admin.system_activity.find_an_action_type')} emptyText={t('admin.system_activity.no_action_types_match')} onChange={(value) => { setAction(value); resetCursor(); }} /></FilterSlot>
                  <FilterSlot><OptionFilter label={t('admin.system_activity.entity')} allLabel={t('admin.system_activity.all_entities')} options={entities} value={entity} searchPlaceholder={t('admin.system_activity.find_an_entity')} emptyText={t('admin.system_activity.no_entities_match')} onChange={(value) => { setEntity(value); resetCursor(); }} /></FilterSlot>
                  <DateRangeFilter
                    value={datePreset}
                    options={DATE_PRESETS.map((option) => ({ value: option.value, label: option.label }))}
                    onChange={(value) => {
                      if (value === 'custom') {
                        setDatePreset('custom');
                        return;
                      }
                      choosePreset(value);
                    }}
                    range={{ from: appliedFrom, to: appliedTo }}
                    onRange={applyDates}
                    onClear={() => choosePreset('all')}
                  />
                </>
              }
              appearance="admin"
              activeCount={activeCount}
              active={active}
              onClear={clearFilters}
              busy={list.isFetching}
            />
          ) : null}

          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2>{t('admin.system_activity.activity_feed')}</h2>
            <Text as="span" tone="inherit">{t('admin.system_activity.newest_first')}</Text>
          </div>
          {list.isFetching && !list.isPending ? <output className="sr-only">{t('admin.system_activity.updating_activity')}</output> : null}

          <DataTable
            columns={tableView.columns} density={tableView.density}
            rows={rows}
            rowKey={(row) => row.id}
            appearance="admin"
            loading={list.isPending}
            refetching={list.isFetching && !list.isPending}
            pagination={{
              mode: 'cursor',
              currentPage: Math.floor(rowOffset / perPage) + 1,
              perPage,
              total: meta?.has_more ? undefined : rowOffset + rows.length,
              hasPrev: Boolean(meta?.prev_cursor),
              hasMore: Boolean(meta?.next_cursor),
              onPrev: () => { if (meta?.prev_cursor) { setCursor(meta.prev_cursor); setOffset(Math.max(0, offset - perPage)); } },
              onNext: () => { if (meta?.next_cursor) { setCursor(meta.next_cursor); setOffset(offset + perPage); } },
              perPageOptions: PER_PAGE_OPTIONS,
              onPerPage: (value) => { setPerPage(value); resetCursor(); scrollFeed(); },
            }}
            error={list.isError && list.data === undefined}
            onRetry={() => void list.refetch()}
            mobileBelow="xl"
            mobile={(row) => <ListRow title={row.description} meta={`${row.actor} · ${row.time_ago ?? row.timestamp}`} actions={actionsFor(row)} />}
            empty={
              active ? (
                <EmptyState title={t('admin.system_activity.no_activity_matches_your_filters')} description={t('admin.system_activity.try_another_search_or_clear_your_filters_to')} icon={ClipboardListIcon} action={<Button type="button" variant="secondary" onClick={clearFilters}>{t('admin.system_activity.clear_filters')}</Button>} />
              ) : (
                <EmptyState title={t('admin.system_activity.no_activity_recorded_yet')} description={t('admin.system_activity.events_will_appear_here_as_people_use_the')} icon={ClipboardListIcon} />
              )
            }
          />

        </div>

        <FormModal title={t('admin.system_activity.activity_details')} subtitle={t('admin.system_activity.a_plain_language_summary_of_this_event')} dialogId="ops-activity-details" open={viewing !== null} cancelLabel={t('admin.system_activity.close')} onClose={() => setViewing(null)}>
          {viewing ? (
            <div className="flex flex-col gap-4">
              <div className="flex items-center gap-3">
                <Badge tone="neutral">{viewing.action_label}</Badge>
                <Text as="span" tone="inherit">{viewing.description}</Text>
              </div>
              <Text>{viewing.timestamp}</Text>
              <DescriptionList
                items={[
                  { label: t('admin.system_activity.who'), value: `${viewing.actor} (${viewing.actor_role})` },
                  {
                    label: t('admin.system_activity.about'),
                    value: viewing.entity_url ? <a href={viewing.entity_url} className={HIT_LINK}>{viewing.about}</a> : viewing.about,
                  },
                  ...viewing.details.map((detail) => ({ label: detail.label, value: detail.value })),
                ]}
              />
              {viewing.changes.length > 0 ? (
                <div className="flex flex-col gap-2">
                  <h3>{t('admin.system_activity.changes')}</h3>
                  <DataTable
                    appearance="admin"
                    columns={changeColumns()}
                    rows={viewing.changes}
                    rowKey={(change) => change.label}
                  />
                </div>
              ) : null}
              <Disclosure summary={t('admin.system_activity.developer_details')}>
                <DescriptionList
                  items={[
                    { label: t('admin.system_activity.raw_action'), value: <code>{viewing.action}</code> },
                    { label: t('admin.system_activity.raw_entity'), value: <code>{viewing.entity_type}</code> },
                    { label: t('admin.system_activity.entity_id'), value: viewing.entity_id },
                  ]}
                />
              </Disclosure>
            </div>
          ) : null}
        </FormModal>
      </div>
    </Page>
  );

}

function ActivityEvent({ row, mode = 'activity' }: { row: ActivityRow; mode?: 'activity' | 'entity' }) {
  if (mode === 'entity') {
    return (
      <Stack gap="2">
        {row.entity_url ? (
          <a href={row.entity_url} className={HIT_LINK}>{row.about}<ArrowUpRightIcon aria-hidden="true" /></a>
        ) : (
          <Text as="span" tone="inherit">{row.about}</Text>
        )}
      </Stack>
    );
  }

  return (
    <span className="flex items-center gap-2">
      <Icon icon={iconFor(row.action)} size="sm" />
      <span className="flex min-w-0 flex-col gap-1">
        <Text as="span" tone="inherit" truncate title={row.description}>{row.description}</Text>
        <Badge tone="neutral">{row.action_label}</Badge>
      </span>
    </span>
  );
}

/** One "search, then pick one" filter (action type, entity, actor), on the kit Combobox. */
function OptionFilter({ label, allLabel, options, value, searchPlaceholder, emptyText, onChange }: {
  label: string;
  allLabel: string;
  options: Option[];
  value: string;
  searchPlaceholder: string;
  emptyText: string;
  onChange: (value: string) => void;
}) {
  const items: Option[] = [{ value: 'all', label: allLabel }, ...options];

  return (
    <Combobox
      options={items}
      getKey={(item) => item.value}
      value={value === '' ? 'all' : value}
      onChange={(item) => onChange(item.value)}
      matches={(item, query) => item.label.toLocaleLowerCase().includes(query) || item.value.toLocaleLowerCase().includes(query)}
      renderValue={(item) => `${label}: ${item.label}`}
      renderOption={(item) => item.label}
      placeholder={`${label}: ${allLabel}`}
      searchPlaceholder={searchPlaceholder}
      emptyText={emptyText}
      aria-label={t('admin.system_activity.filter_by_label', { label: label.toLocaleLowerCase() })}
    />
  );
}

function ActorFilter({ actors, value, onChange }: { actors: Option[]; value: string; onChange: (value: string) => void }) {
  return (
    <OptionFilter
      label={t('admin.system_activity.actor')}
      allLabel={t('admin.system_activity.all_actors')}
      options={[{ value: 'system', label: t('admin.system_activity.system') }, { value: 'patient', label: t('admin.system_activity.patient') }, ...actors]}
      value={value}
      searchPlaceholder={t('admin.system_activity.search_all_actors')}
      emptyText={t('admin.system_activity.no_actors_match_try_another_name')}
      onChange={onChange}
    />
  );
}

function iconFor(action: string): IconType {
  const value = action.toLowerCase();
  const category = categoryFor(value);
  if ((category === 'security' || category === 'danger') && /auth|password|device|lockout/.test(value)) {
    return ShieldCheckIcon;
  }
  if (category === 'danger') {
    return CircleAlertIcon;
  }
  if (category === 'export') {
    return DownloadIcon;
  }
  if (category === 'automation') {
    return BellIcon;
  }
  if (value.includes('uploaded')) {
    return UploadIcon;
  }
  if (value.startsWith('appointment.')) {
    return CalendarDaysIcon;
  }
  if (value.includes('created')) {
    return UserPlusIcon;
  }
  if (category === 'update') {
    return SquarePenIcon;
  }
  return ClipboardListIcon;
}

function categoryFor(action: string): string {
  if (/failed|blocked|locked|deleted|removed|revoked|cancelled|unlinked/.test(action)) {
    return 'danger';
  }
  if (action.startsWith('auth.') || action.startsWith('device.') || action.includes('password') || action.includes('lockout')) {
    return 'security';
  }
  if (action.includes('backup') || action.includes('export')) {
    return 'export';
  }
  if (action.includes('reminder') || action.includes('auto_') || action.includes('skipped')) {
    return 'automation';
  }
  if (/created|uploaded|opened|added/.test(action)) {
    return 'create';
  }
  if (/updated|changed|\.set$|assigned|approved|transferred/.test(action)) {
    return 'update';
  }
  return 'neutral';
}

function hasDateFilter(datePreset: string, appliedFrom: string, appliedTo: string): boolean {
  return datePreset === 'all' ? false : datePreset === 'custom' ? appliedFrom !== '' && appliedTo !== '' : true;
}

function hasActiveFilters(filters: { search: string; panel: string; action: string; actor: string; entity: string; datePreset: string; appliedFrom: string; appliedTo: string }): boolean {
  const dateActive = filters.datePreset === 'all'
    ? false
    : filters.datePreset === 'custom'
      ? filters.appliedFrom !== '' && filters.appliedTo !== ''
      : true;
  return filters.search !== '' || filters.panel !== 'all' || filters.action !== 'all' || filters.actor !== 'all' || filters.entity !== 'all' || dateActive;
}

function initial(name: string): string {
  return (Array.from(name)[0] ?? '').toLocaleUpperCase();
}
