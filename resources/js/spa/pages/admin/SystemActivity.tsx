import { useEffect, useRef, useState } from 'react';
import {
  ArrowUpRightIcon,
  BellIcon,
  CalendarDaysIcon,
  CircleAlertIcon,
  ClipboardListIcon,
  DownloadIcon,
  type IconComponent,
  ShieldCheckIcon,
  SquarePenIcon,
  UploadIcon,
  UserPlusIcon,
} from '@/components/common/icons';
import { useQuery } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { SearchInput } from '@/components/common/SearchInput';
import { FormModal } from '@/components/common/modal/FormModal';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { customDateRangeCopy, customDateRangeIssue } from '../../lib/dates/customDateRange';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { Combobox } from '@/components/common/Combobox';
import { t } from '@/lib/i18n/t';

type Option = { value: string; label: string };
type DetailField = { label: string; value: string };
type ChangeField = { label: string; before: string; after: string };

type ActivityRow = {
  id: string;
  timestamp: string;
  time_ago: string | null;
  time_exact: string | null;
  time_iso: string | null;
  actor: string;
  actor_role: string;
  action: string;
  action_label: string;
  description: string;
  about: string;
  category: string;
  entity_type: string;
  entity_id: string;
  entity_url: string | null;
  details: DetailField[];
  changes: ChangeField[];
};

type ActivityPayload = {
  data: ActivityRow[];
  meta: {
    per_page: number;
    count: number;
    next_cursor: string | null;
    prev_cursor: string | null;
    has_more: boolean;
    fell_back: boolean;
    timezone: string;
  };
  options: { panels: Option[]; actions: Option[]; actors: Option[]; entities: Option[] };
};

const DATE_PRESETS: Option[] = [
  { value: 'all', get label() { return t('admin.system_activity.all_time'); } },
  { value: '24h', get label() { return t('admin.system_activity.24_hours'); } },
  { value: '7d', get label() { return t('admin.system_activity.7_days'); } },
  { value: '30d', get label() { return t('admin.system_activity.30_days'); } },
];

const PER_PAGE_OPTIONS = [100, 200, 500];

type IconType = IconComponent;

/**
 * Ops activity feed. Custom From/To do not filter until Apply.
 * Actor and row ids from the API are EncryptedId strings.
 */
export function SystemActivityPage() {
  usePageMeta({ title: t('admin.system_activity.system_activity'), breadcrumbs: [{ url: null, label: t('admin.system_activity.system_activity') }] });

  const feedRef = useRef<HTMLDivElement>(null);
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [panel, setPanel] = useState('all');
  const [action, setAction] = useState('all');
  const [actor, setActor] = useState('all');
  const [entity, setEntity] = useState('all');
  const [datePreset, setDatePreset] = useState('all');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [perPage, setPerPage] = useState(100);
  const [cursor, setCursor] = useState<string | null>(null);
  const [offset, setOffset] = useState(0);
  const [viewing, setViewing] = useState<ActivityRow | null>(null);

  const resetCursor = () => {
    setCursor(null);
    setOffset(0);
  };

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const next = search.trim();
      setDebounced((current) => {
        if (current !== next) {
          resetCursor();
        }
        return next;
      });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [search]);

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

  const list = useQuery({
    queryKey: queryKeys.admin.systemActivity({
      search: debounced,
      panel,
      action,
      actor,
      entity,
      datePreset,
      dateFrom: datePreset === 'custom' ? appliedFrom : '',
      dateTo: datePreset === 'custom' ? appliedTo : '',
      perPage,
      cursor: cursor ?? '',
    }),
    queryFn: async () => (await api.get<ActivityPayload>('/admin/system-activity', {
      params: {
        search: debounced || undefined,
        panel,
        action,
        actor,
        entity,
        date_preset: datePreset,
        date_from: datePreset === 'custom' && appliedFrom ? appliedFrom : undefined,
        date_to: datePreset === 'custom' && appliedTo ? appliedTo : undefined,
        per_page: perPage,
        cursor: cursor || undefined,
      },
    })).data,
  });

  const [fellBackAt, setFellBackAt] = useState(0);
  if (list.data?.meta.fell_back && list.dataUpdatedAt !== fellBackAt) {
    setFellBackAt(list.dataUpdatedAt);
    setCursor(null);
    setOffset(0);
  }

  const loading = list.isPending;
  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const options = list.data?.options;
  const panels = options?.panels ?? [];
  const actions = options?.actions ?? [];
  const actors = options?.actors ?? [];
  const entities = options?.entities ?? [];
  const rowOffset = meta?.fell_back ? 0 : offset;
  const active = hasActiveFilters({ search: debounced, panel, action, actor, entity, datePreset, appliedFrom, appliedTo });

  if (action !== 'all' && actions.length > 0 && !actions.some((option) => option.value === action)) {
    setAction('all');
  }

  const choosePanel = (value: string) => {
    setPanel(value);
    resetCursor();
  };

  const choosePreset = (value: string) => {
    setDatePreset(value);
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    resetCursor();
  };

  const applyDates = () => {
    const issue = customDateRangeIssue(dateFrom, dateTo);
    if (dateFrom.trim() === '' && dateTo.trim() === '') {
      return;
    }
    if (issue !== null) {
      setDateFrom('');
      setDateTo('');
      toast({
        title: issue === 'incomplete' ? customDateRangeCopy.incompleteTitle : customDateRangeCopy.invertedTitle,
        body: issue === 'incomplete' ? customDateRangeCopy.incomplete : customDateRangeCopy.inverted,
        status: 'danger',
      });
      return;
    }
    setDatePreset('custom');
    setAppliedFrom(dateFrom);
    setAppliedTo(dateTo);
    resetCursor();
  };

  const clearFilters = () => {
    setSearch('');
    setDebounced('');
    setPanel('all');
    setAction('all');
    setActor('all');
    setEntity('all');
    setDatePreset('all');
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    resetCursor();
  };

  const scrollFeed = () => {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    feedRef.current?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
  };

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
              <time dateTime={row.time_iso} title={`${row.timestamp} ${meta?.timezone ?? ''}`}>{row.time_ago}</time>
              <span>{row.time_exact}</span>
            </>
          ) : (
            <span>{t('admin.system_activity.time_not_recorded')}</span>
          )}
        </span>
      ),
    },
    {
      key: 'who',
      header: t('admin.system_activity.who'),
      render: (row) => (
        <span className="flex items-center gap-2">
          <Avatar alt={row.actor} fallback={initial(row.actor)} />
          <span className="flex min-w-0 flex-col gap-1">
            <span>{row.actor}</span>
            <span>{row.actor_role}</span>
          </span>
        </span>
      ),
    },
    {
      key: 'what',
      header: t('admin.system_activity.what_happened'),
      render: (row) => <ActivityEvent row={row} />,
    },
    {
      key: 'about',
      header: t('admin.system_activity.about'),
      render: (row) => <ActivityEvent row={row} mode="entity" />,
    },
    {
      key: 'actions',
      header: t('admin.system_activity.actions'),
      render: (row) => (
        <Button type="button" variant="secondary" size="sm" aria-label={t('admin.system_activity.view_activity_details')} onClick={() => setViewing(row)}>{t('admin.system_activity.view_details')}</Button>
      ),
    },
  ];

  return (
    <Page>
      <div data-ops-activity="" className="flex flex-col gap-4">
        <PageHeader title={t('admin.system_activity.system_activity')} subtitle={t('admin.system_activity.readable_business_and_security_events_with_technical_audit')} />

        {list.isError && list.data === undefined ? (
          <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
        ) : loading ? (
          <SectionOverlay show message={t('admin.system_activity.loading_activity')} />
        ) : (
          <div className="flex flex-col gap-4" ref={feedRef}>
            <Toolbar
              search={<SearchInput value={search} placeholder={t('admin.system_activity.search_action_actor_entity_or_email')} onChange={setSearch} />}
              filters={
                <>
                  <FilterSelect
                    label={t('admin.system_activity.panel')}
                    value={panel}
                    options={panels.map((option) => ({ value: option.value, label: option.label }))}
                    onChange={choosePanel}
                  />
                  <ActorFilter actors={actors} value={actor} onChange={(value) => { setActor(value); resetCursor(); }} />
                  <OptionFilter label={t('admin.system_activity.action_type')} allLabel={t('admin.system_activity.all_action_types')} options={actions} value={action} searchPlaceholder="Find an action type…" emptyText={t('admin.system_activity.no_action_types_match')} onChange={(value) => { setAction(value); resetCursor(); }} />
                  <OptionFilter label={t('admin.system_activity.entity')} allLabel={t('admin.system_activity.all_entities')} options={entities} value={entity} searchPlaceholder="Find an entity…" emptyText={t('admin.system_activity.no_entities_match')} onChange={(value) => { setEntity(value); resetCursor(); }} />
                  <PeriodPicker
                    value={datePreset}
                    onChange={(value) => {
                      if (value === 'custom') {
                        setDatePreset('custom');
                        return;
                      }
                      choosePreset(value);
                    }}
                    options={DATE_PRESETS.map((option) => ({ value: option.value, label: option.label }))}
                    custom={(
                      <div className="flex flex-wrap items-end gap-3">
                        <Field id="ops-activity-date-from" label={t('admin.system_activity.from')}>
                          <DatePicker id="ops-activity-date-from" aria-label={t('admin.system_activity.from_date')} value={dateFrom} onChange={(value) => setDateFrom(value)} />
                        </Field>
                        <Field id="ops-activity-date-to" label={t('admin.system_activity.to')}>
                          <DatePicker id="ops-activity-date-to" aria-label={t('admin.system_activity.to_date')} value={dateTo} onChange={(value) => setDateTo(value)} />
                        </Field>
                        <Button type="button" variant="secondary" disabled={dateFrom === '' || dateTo === ''} onClick={applyDates}>{t('admin.system_activity.apply')}</Button>
                        <Button type="button" variant="secondary" onClick={() => choosePreset('all')}>{t('admin.system_activity.clear_dates')}</Button>
                      </div>
                    )}
                  />
                  {active ? <Button type="button" variant="secondary" onClick={clearFilters}>{t('admin.system_activity.clear_filters')}</Button> : null}
                  <FilterSelect
                    label={t('admin.system_activity.per_page')}
                    value={String(perPage)}
                    options={PER_PAGE_OPTIONS.map((option) => ({ value: String(option), label: String(option) }))}
                    onChange={(value) => { setPerPage(Number(value)); resetCursor(); scrollFeed(); }}
                  />
                </>
              }
            />

            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2>{t('admin.system_activity.activity_feed')}</h2>
              <span>{t('admin.system_activity.newest_first')}</span>
            </div>
            {list.isFetching && !list.isPending ? <p role="status">{t('admin.system_activity.updating_activity')}</p> : null}

            <DataTable
              columns={columns}
              rows={rows}
              rowKey={(row) => row.id}
              loading={list.isFetching}
              empty={
                active ? (
                  <EmptyState title={t('admin.system_activity.no_activity_matches_your_filters')} description={t('admin.system_activity.try_another_search_or_clear_your_filters_to')} icon={ClipboardListIcon} actions={<Button type="button" variant="secondary" onClick={clearFilters}>{t('admin.system_activity.clear_filters')}</Button>} />
                ) : (
                  <EmptyState title={t('admin.system_activity.no_activity_recorded_yet')} description={t('admin.system_activity.events_will_appear_here_as_people_use_the')} icon={ClipboardListIcon} />
                )
              }
            />

            <nav className="flex flex-wrap items-center justify-between gap-3" aria-label={t('admin.system_activity.activity_pagination')}>
              <p aria-live="polite">
                {(meta?.count ?? 0) > 0 ? (
                  <>{t('admin.system_activity.showing')}{formatCount(rowOffset + 1)}{t('admin.system_activity.to_2')}{formatCount(rowOffset + (meta?.count ?? 0))}{t('admin.system_activity.events')}{meta?.has_more ? t('admin.system_activity.more_available') : ''}
                  </>
                ) : t('admin.system_activity.showing_0_events')}
              </p>
              {(meta?.prev_cursor || meta?.has_more) ? (
                <span className="flex items-center gap-2">
                  <Button type="button" variant="secondary" aria-label={t('admin.system_activity.previous_page')} disabled={!meta?.prev_cursor} onClick={() => { if (meta?.prev_cursor) { setCursor(meta.prev_cursor); setOffset(Math.max(0, offset - perPage)); } }}>{t('admin.system_activity.previous')}</Button>
                  <Button type="button" variant="secondary" aria-label={t('admin.system_activity.next_page')} disabled={!meta?.next_cursor} onClick={() => { if (meta?.next_cursor) { setCursor(meta.next_cursor); setOffset(offset + perPage); } }}>{t('admin.system_activity.next')}</Button>
                </span>
              ) : null}
            </nav>
          </div>
        )}

        <FormModal title={t('admin.system_activity.activity_details')} subtitle={t('admin.system_activity.a_plain_language_summary_of_this_event')} dialogId="ops-activity-details" open={viewing !== null} cancelLabel={t('admin.system_activity.close')} onClose={() => setViewing(null)}>
          {viewing ? (
            <div className="flex flex-col gap-4">
              <div className="flex items-center gap-3">
                <Badge tone="neutral">{viewing.action_label}</Badge>
                <span>{viewing.description}</span>
              </div>
              <p>{viewing.timestamp}</p>
              <DescriptionList
                items={[
                  { label: t('admin.system_activity.who'), value: `${viewing.actor} (${viewing.actor_role})` },
                  {
                    label: t('admin.system_activity.about'),
                    value: viewing.entity_url ? <a href={viewing.entity_url}>{viewing.about}</a> : viewing.about,
                  },
                  ...viewing.details.map((detail) => ({ label: detail.label, value: detail.value })),
                ]}
              />
              {viewing.changes.length > 0 ? (
                <div className="flex flex-col gap-2">
                  <h3>{t('admin.system_activity.changes')}</h3>
                  <table>
                    <thead><tr><th scope="col">{t('admin.system_activity.field')}</th><th scope="col">{t('admin.system_activity.before')}</th><th scope="col">{t('admin.system_activity.after')}</th></tr></thead>
                    <tbody>
                      {viewing.changes.map((change) => (
                        <tr key={change.label}><th scope="row">{change.label}</th><td>{change.before}</td><td>{change.after}</td></tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ) : null}
              <details>
                <summary>{t('admin.system_activity.developer_details')}</summary>
                <DescriptionList
                  items={[
                    { label: t('admin.system_activity.raw_action'), value: <code>{viewing.action}</code> },
                    { label: t('admin.system_activity.raw_entity'), value: <code>{viewing.entity_type}</code> },
                    { label: t('admin.system_activity.entity_id'), value: viewing.entity_id },
                  ]}
                />
              </details>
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
      <div>
        {row.entity_url ? (
          <a href={row.entity_url}>{row.about}<ArrowUpRightIcon aria-hidden="true" /></a>
        ) : (
          <span>{row.about}</span>
        )}
      </div>
    );
  }

  const Icon = iconFor(row.action);
  return (
    <span className="flex items-center gap-2">
      <span aria-hidden="true"><Icon width={16} height={16} /></span>
      <span className="flex min-w-0 flex-col gap-1">
        <span>{row.description}</span>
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
      searchPlaceholder="Search all actors…"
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

function formatCount(value: number): string {
  return new Intl.NumberFormat('en-US').format(value);
}
