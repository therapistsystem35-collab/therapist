import { useEffect, useRef, useState, type ComponentType, type SVGProps } from 'react';
import {
  ArrowDownTrayIcon,
  ArrowUpRightIcon,
  ArrowUpTrayIcon,
  BellIcon,
  CalendarDaysIcon,
  ChevronDownIcon,
  ClipboardDocumentListIcon,
  ExclamationCircleIcon,
  PencilSquareIcon,
  ShieldCheckIcon,
  UserPlusIcon,
} from '@/components/common/icons';
import { useQuery } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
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
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { customDateRangeCopy, customDateRangeIssue } from '../../lib/dates/customDateRange';
import { toast } from '../../lib/toast/toast';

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
  { value: 'all', label: 'All time' },
  { value: '24h', label: '24 hours' },
  { value: '7d', label: '7 days' },
  { value: '30d', label: '30 days' },
];

const PER_PAGE_OPTIONS = [100, 200, 500];

type IconType = ComponentType<SVGProps<SVGSVGElement>>;

/**
 * Ops activity feed. Custom From/To do not filter until Apply.
 * Actor and row ids from the API are EncryptedId strings.
 */
export function SystemActivityPage() {
  usePageMeta({ title: 'System Activity', breadcrumbs: [{ url: null, label: 'System Activity' }] });

  const feedRef = useRef<HTMLDivElement>(null);
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [panel, setPanel] = useState('all');
  const [action, setAction] = useState('all');
  const [actionSearch, setActionSearch] = useState('');
  const [actor, setActor] = useState('all');
  const [entity, setEntity] = useState('all');
  const [entitySearch, setEntitySearch] = useState('');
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

  useEffect(() => {
    if (list.data?.meta.fell_back) {
      setCursor(null);
      setOffset(0);
    }
  }, [list.dataUpdatedAt, list.data?.meta.fell_back]);

  const loading = list.isPending;
  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const options = list.data?.options;
  const panels = options?.panels ?? [];
  const actions = options?.actions ?? [];
  const actors = options?.actors ?? [];
  const entities = options?.entities ?? [];
  const visibleActions = filterOptions(actions, actionSearch, 12);
  const visibleEntities = filterOptions(entities, entitySearch, 12);
  const rowOffset = meta?.fell_back ? 0 : offset;
  const active = hasActiveFilters({ search: debounced, panel, action, actor, entity, datePreset, appliedFrom, appliedTo });

  useEffect(() => {
    if (action !== 'all' && actions.length > 0 && !actions.some((option) => option.value === action)) {
      setAction('all');
    }
  }, [actions, action]);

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
    setActionSearch('');
    setActor('all');
    setEntity('all');
    setEntitySearch('');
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
      header: 'No.',
      render: (row) => formatCount(rowOffset + rows.findIndex((item) => item.id === row.id) + 1),
    },
    {
      key: 'time',
      header: 'Time',
      render: (row) => (
        <span className="flex flex-col gap-1">
          {row.timestamp !== '-' && row.time_iso ? (
            <>
              <time dateTime={row.time_iso} title={`${row.timestamp} ${meta?.timezone ?? ''}`}>{row.time_ago}</time>
              <span>{row.time_exact}</span>
            </>
          ) : (
            <span>Time not recorded</span>
          )}
        </span>
      ),
    },
    {
      key: 'who',
      header: 'Who',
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
      header: 'What happened',
      render: (row) => <ActivityEvent row={row} />,
    },
    {
      key: 'about',
      header: 'About',
      render: (row) => <ActivityEvent row={row} mode="entity" />,
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <Button type="button" variant="secondary" size="sm" aria-label="View activity details" onClick={() => setViewing(row)}>View details</Button>
      ),
    },
  ];

  return (
    <Page>
      <div data-ops-activity="" className="flex flex-col gap-4">
        <PageHeader title="System Activity" subtitle="Readable business and security events, with technical audit details one click away." />

        {loading ? (
          <SectionOverlay show message="Loading activity…" />
        ) : (
          <div className="flex flex-col gap-4" ref={feedRef}>
            <Toolbar
              search={<SearchInput value={search} placeholder="Search action, actor, entity, or email..." onChange={setSearch} />}
              filters={
                <>
                  <FilterSelect
                    label="Panel"
                    value={panel}
                    options={panels.map((option) => ({ value: option.value, label: option.label }))}
                    onChange={choosePanel}
                  />
                  <ActorFilter actors={actors} value={actor} onChange={(value) => { setActor(value); resetCursor(); }} />
                  <FilterDetails label="Action type" selected={action === 'all' ? 'All action types' : (actions.find((option) => option.value === action)?.label ?? 'All action types')} search={actionSearch} searchLabel="Search action types" placeholder="Find an action type..." empty="No action types match." allLabel="All action types" allActive={action === 'all'} options={visibleActions} selectedValue={action} onSearch={setActionSearch} onSelect={(value) => { setAction(value); setActionSearch(''); resetCursor(); }} />
                  <FilterDetails label="Entity" selected={entity === 'all' ? 'All entities' : (entities.find((option) => option.value === entity)?.label ?? 'All entities')} search={entitySearch} searchLabel="Search entity types" placeholder="Find an entity..." empty="No entities match." allLabel="All entities" allActive={entity === 'all'} options={visibleEntities} selectedValue={entity} onSearch={setEntitySearch} onSelect={(value) => { setEntity(value); setEntitySearch(''); resetCursor(); }} />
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
                        <Field id="ops-activity-date-from" label="From">
                          <Input id="ops-activity-date-from" type="date" aria-label="From date" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
                        </Field>
                        <Field id="ops-activity-date-to" label="To">
                          <Input id="ops-activity-date-to" type="date" aria-label="To date" value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
                        </Field>
                        <Button type="button" variant="secondary" disabled={dateFrom === '' || dateTo === ''} onClick={applyDates}>Apply</Button>
                        <Button type="button" variant="secondary" onClick={() => choosePreset('all')}>Clear dates</Button>
                      </div>
                    )}
                  />
                  {active ? <Button type="button" variant="secondary" onClick={clearFilters}>Clear filters</Button> : null}
                  <FilterSelect
                    label="Per page"
                    value={String(perPage)}
                    options={PER_PAGE_OPTIONS.map((option) => ({ value: String(option), label: String(option) }))}
                    onChange={(value) => { setPerPage(Number(value)); resetCursor(); scrollFeed(); }}
                  />
                </>
              }
            />

            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2>Activity feed</h2>
              <span>Newest first</span>
            </div>
            {list.isFetching && !list.isPending ? <p role="status">Updating activity…</p> : null}

            <DataTable
              columns={columns}
              rows={rows}
              rowKey={(row) => row.id}
              loading={list.isFetching}
              empty={
                active ? (
                  <EmptyState title="No activity matches your filters" description="Try another search or clear your filters to see more events." icon={ClipboardDocumentListIcon} actions={<Button type="button" variant="secondary" onClick={clearFilters}>Clear filters</Button>} />
                ) : (
                  <EmptyState title="No activity recorded yet" description="Events will appear here as people use the app and scheduled tasks run." icon={ClipboardDocumentListIcon} />
                )
              }
            />

            <nav className="flex flex-wrap items-center justify-between gap-3" aria-label="Activity pagination">
              <p aria-live="polite">
                {(meta?.count ?? 0) > 0 ? (
                  <>
                    Showing {formatCount(rowOffset + 1)} to {formatCount(rowOffset + (meta?.count ?? 0))} events
                    {meta?.has_more ? ' · more available' : ''}
                  </>
                ) : 'Showing 0 events'}
              </p>
              {(meta?.prev_cursor || meta?.has_more) ? (
                <span className="flex items-center gap-2">
                  <Button type="button" variant="secondary" aria-label="Previous page" disabled={!meta?.prev_cursor} onClick={() => { if (meta?.prev_cursor) { setCursor(meta.prev_cursor); setOffset(Math.max(0, offset - perPage)); } }}>Previous</Button>
                  <Button type="button" variant="secondary" aria-label="Next page" disabled={!meta?.next_cursor} onClick={() => { if (meta?.next_cursor) { setCursor(meta.next_cursor); setOffset(offset + perPage); } }}>Next</Button>
                </span>
              ) : null}
            </nav>
          </div>
        )}

        <FormModal title="Activity details" subtitle="A plain-language summary of this event." dialogId="ops-activity-details" open={viewing !== null} cancelLabel="Close" onClose={() => setViewing(null)}>
          {viewing ? (
            <div className="flex flex-col gap-4">
              <div className="flex items-center gap-3">
                <Badge tone="neutral">{viewing.action_label}</Badge>
                <span>{viewing.description}</span>
              </div>
              <p>{viewing.timestamp}</p>
              <DescriptionList
                items={[
                  { label: 'Who', value: `${viewing.actor} (${viewing.actor_role})` },
                  {
                    label: 'About',
                    value: viewing.entity_url ? <a href={viewing.entity_url}>{viewing.about}</a> : viewing.about,
                  },
                  ...viewing.details.map((detail) => ({ label: detail.label, value: detail.value })),
                ]}
              />
              {viewing.changes.length > 0 ? (
                <div className="flex flex-col gap-2">
                  <h3>Changes</h3>
                  <table>
                    <thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                    <tbody>
                      {viewing.changes.map((change) => (
                        <tr key={change.label}><th scope="row">{change.label}</th><td>{change.before}</td><td>{change.after}</td></tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ) : null}
              <details>
                <summary>Developer details</summary>
                <DescriptionList
                  items={[
                    { label: 'Raw action', value: <code>{viewing.action}</code> },
                    { label: 'Raw entity', value: <code>{viewing.entity_type}</code> },
                    { label: 'Entity ID', value: viewing.entity_id },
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

function FilterDetails({ label, selected, search, searchLabel, placeholder, empty, allLabel, allActive, options, selectedValue, onSearch, onSelect }: {
  label: string;
  selected: string;
  search: string;
  searchLabel: string;
  placeholder: string;
  empty: string;
  allLabel: string;
  allActive: boolean;
  options: Option[];
  selectedValue: string;
  onSearch: (value: string) => void;
  onSelect: (value: string) => void;
}) {
  return (
    <details onKeyDown={(event) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        event.currentTarget.open = false;
        event.currentTarget.querySelector('summary')?.focus();
      }
    }}>
      <summary>
        <span>{label}</span>
        <strong>{selected}</strong>
        <ChevronDownIcon aria-hidden="true" />
      </summary>
      <div>
        <Input type="search" placeholder={placeholder} aria-label={searchLabel} value={search} onChange={(event) => onSearch(event.target.value)} />
        <Button type="button" variant={allActive ? 'primary' : 'secondary'} onClick={(event) => { onSelect('all'); closeDetails(event.currentTarget); }}>{allLabel}</Button>
        {options.length === 0 ? (
          <span>{empty}</span>
        ) : options.map((option) => (
          <Button key={option.value} type="button" variant={selectedValue === option.value ? 'primary' : 'secondary'} onClick={(event) => { onSelect(option.value); closeDetails(event.currentTarget); }}>{option.label}</Button>
        ))}
      </div>
    </details>
  );
}

function ActorFilter({ actors, value, onChange }: { actors: Option[]; value: string; onChange: (value: string) => void }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [active, setActive] = useState(0);
  const rootRef = useRef<HTMLDivElement>(null);
  const searchRef = useRef<HTMLInputElement>(null);
  const items: Option[] = [
    { value: 'all', label: 'All actors' },
    { value: 'system', label: 'System' },
    { value: 'patient', label: 'Patient' },
    ...actors,
  ];
  const matches = items.filter((item) => item.label.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()));
  const label = items.find((item) => item.value === value)?.label ?? 'All actors';

  useEffect(() => {
    if (!open) {
      return;
    }
    const close = (event: MouseEvent) => {
      if (rootRef.current && !rootRef.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', close);
    return () => document.removeEventListener('mousedown', close);
  }, [open]);

  const show = () => {
    setQuery('');
    setActive(0);
    setOpen(true);
    window.setTimeout(() => searchRef.current?.focus(), 0);
  };

  const choose = (item: Option | undefined) => {
    if (!item) {
      return;
    }
    onChange(item.value);
    setOpen(false);
  };

  return (
    <div ref={rootRef} onKeyDown={(event) => { if (event.key === 'Escape') { event.stopPropagation(); event.preventDefault(); setOpen(false); } }}>
      <Button type="button" variant="secondary" aria-expanded={open} aria-controls="sa-actor-menu" aria-label="Filter by actor" icon={<ChevronDownIcon aria-hidden="true" />} onClick={() => (open ? setOpen(false) : show())}>
        <span>Actor</span>
        <strong>{label}</strong>
      </Button>
      {open && (
        <div id="sa-actor-menu">
          <Input ref={searchRef} type="search" placeholder="Search all actors…" aria-label="Search actors" role="combobox" aria-autocomplete="list" aria-controls="sa-actor-options" aria-expanded={open} value={query} onChange={(event) => { setQuery(event.target.value); setActive(0); }} onKeyDown={(event) => {
            if (event.key === 'ArrowDown') {
              event.preventDefault();
              setActive((current) => (matches.length === 0 ? 0 : (current + 1) % matches.length));
            } else if (event.key === 'ArrowUp') {
              event.preventDefault();
              setActive((current) => (matches.length === 0 ? 0 : (current - 1 + matches.length) % matches.length));
            } else if (event.key === 'Enter') {
              event.preventDefault();
              choose(matches[active]);
            }
          }} />
          <div id="sa-actor-options" role="listbox" aria-label="Actors">
            {matches.map((item, index) => (
              <Button key={item.value} type="button" tabIndex={-1} id={`sa-actor-option-${index}`} variant={index === active ? 'primary' : 'secondary'} aria-pressed={item.value === value} onClick={() => choose(item)}>{item.label}</Button>
            ))}
          </div>
          {matches.length === 0 && <p role="status">No actors match. Try another name.</p>}
        </div>
      )}
    </div>
  );
}

function iconFor(action: string): IconType {
  const value = action.toLowerCase();
  const category = categoryFor(value);
  if ((category === 'security' || category === 'danger') && /auth|password|device|lockout/.test(value)) {
    return ShieldCheckIcon;
  }
  if (category === 'danger') {
    return ExclamationCircleIcon;
  }
  if (category === 'export') {
    return ArrowDownTrayIcon;
  }
  if (category === 'automation') {
    return BellIcon;
  }
  if (value.includes('uploaded')) {
    return ArrowUpTrayIcon;
  }
  if (value.startsWith('appointment.')) {
    return CalendarDaysIcon;
  }
  if (value.includes('created')) {
    return UserPlusIcon;
  }
  if (category === 'update') {
    return PencilSquareIcon;
  }
  return ClipboardDocumentListIcon;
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

function filterOptions(options: Option[], search: string, limit: number): Option[] {
  const term = search.trim().toLocaleLowerCase();
  const source = term === ''
    ? options
    : options.filter((option) => option.label.toLocaleLowerCase().includes(term) || option.value.toLocaleLowerCase().includes(term));
  return source.slice(0, limit);
}

function hasActiveFilters(filters: { search: string; panel: string; action: string; actor: string; entity: string; datePreset: string; appliedFrom: string; appliedTo: string }): boolean {
  const dateActive = filters.datePreset === 'all'
    ? false
    : filters.datePreset === 'custom'
      ? filters.appliedFrom !== '' && filters.appliedTo !== ''
      : true;
  return filters.search !== '' || filters.panel !== 'all' || filters.action !== 'all' || filters.actor !== 'all' || filters.entity !== 'all' || dateActive;
}

function closeDetails(button: HTMLButtonElement): void {
  const details = button.closest('details');
  if (details) {
    details.open = false;
    details.querySelector('summary')?.focus();
  }
}

function initial(name: string): string {
  return (Array.from(name)[0] ?? '').toLocaleUpperCase();
}

function formatCount(value: number): string {
  return new Intl.NumberFormat('en-US').format(value);
}
