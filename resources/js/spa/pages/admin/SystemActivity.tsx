import { useEffect, useRef, useState, type ComponentType, type SVGProps } from 'react';
import {
  ArrowDownTrayIcon,
  ArrowUpRightIcon,
  ArrowUpTrayIcon,
  BarsArrowDownIcon,
  BellIcon,
  CalendarDaysIcon,
  ChevronDownIcon,
  ClipboardDocumentListIcon,
  ExclamationCircleIcon,
  MagnifyingGlassIcon,
  PencilSquareIcon,
  ShieldCheckIcon,
  UserPlusIcon,
} from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { FormModal } from '../../components/modal/FormModal';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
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
 * System activity. Markup matches system-activity.blade.php, the actor filter, the event cell, and the details modal.
 * Custom From/To do not filter until Apply. Actor and row ids from the API are EncryptedId strings.
 */
export function SystemActivityPage() {
  const stylesReady = usePageStyles({
    page: ['css/filament/Admin/Pages/system-activity.css'],
    bundles: adminBundleStyles('SystemActivity'),
  });
  usePageMeta({ title: 'System Activity', breadcrumbs: [{ url: null, label: 'System Activity' }] });

  const feedRef = useRef<HTMLElement>(null);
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
      document.querySelectorAll('.system-activity-page details[open]').forEach((node) => {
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

  const loading = !stylesReady || list.isPending;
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

  return (
    <PageFrame>
      <div className="system-activity-page">
        <AdminPageHeader title="System Activity" subtitle="Readable business and security events, with technical audit details one click away." />

        <section className="system-activity-page__panel" aria-label="System activity" ref={feedRef}>
          {loading ? (
            <SectionOverlay show message="Loading activity…" />
          ) : (
            <>
              <div className="system-activity-page__toolbar" role="search" aria-label="System activity filters">
                <div className="system-activity-page__search">
                  <label htmlFor="system-activity-search">Search activity</label>
                  <div className="system-activity-page__search-field">
                    <MagnifyingGlassIcon aria-hidden="true" />
                    <input id="system-activity-search" type="search" placeholder="Search action, actor, entity, or email..." value={search} onChange={(event) => setSearch(event.target.value)} />
                  </div>
                </div>

                <div className="system-activity-page__filter-card">
                  <span className="system-activity-page__filter-label">Panel</span>
                  <div className="system-activity-page__pill-row" role="group" aria-label="Panel">
                    {panels.map((option) => (
                      <button key={option.value} type="button" className={panel === option.value ? 'system-activity-page__pill system-activity-page__pill--active' : 'system-activity-page__pill'} aria-pressed={panel === option.value} onClick={() => choosePanel(option.value)}>
                        {option.label}
                      </button>
                    ))}
                  </div>
                </div>

                <div className="system-activity-page__filter-grid">
                  <ActorFilter actors={actors} value={actor} onChange={(value) => { setActor(value); resetCursor(); }} />
                  <FilterDetails label="Action type" selected={action === 'all' ? 'All action types' : (actions.find((option) => option.value === action)?.label ?? 'All action types')} search={actionSearch} searchLabel="Search action types" placeholder="Find an action type..." empty="No action types match." allLabel="All action types" allActive={action === 'all'} options={visibleActions} selectedValue={action} onSearch={setActionSearch} onSelect={(value) => { setAction(value); setActionSearch(''); resetCursor(); }} />
                  <FilterDetails label="Entity" selected={entity === 'all' ? 'All entities' : (entities.find((option) => option.value === entity)?.label ?? 'All entities')} search={entitySearch} searchLabel="Search entity types" placeholder="Find an entity..." empty="No entities match." allLabel="All entities" allActive={entity === 'all'} options={visibleEntities} selectedValue={entity} onSearch={setEntitySearch} onSelect={(value) => { setEntity(value); setEntitySearch(''); resetCursor(); }} />
                </div>

                <div className="system-activity-page__filter-card">
                  <span className="system-activity-page__filter-label">Date range</span>
                  <div className="system-activity-page__pill-row" role="group" aria-label="Date range">
                    {DATE_PRESETS.map((option) => (
                      <button key={option.value} type="button" className={datePreset === option.value ? 'system-activity-page__pill system-activity-page__pill--active' : 'system-activity-page__pill'} aria-pressed={datePreset === option.value} onClick={() => choosePreset(option.value)}>
                        {option.label}
                      </button>
                    ))}
                    <button type="button" className={datePreset === 'custom' ? 'system-activity-page__pill system-activity-page__pill--active' : 'system-activity-page__pill'} aria-pressed={datePreset === 'custom'} onClick={() => setDatePreset('custom')}>
                      Custom
                    </button>
                  </div>
                  {datePreset === 'custom' && (
                    <div className="system-activity-page__range-controls">
                      <input id="system-activity-date-from" type="date" aria-label="From date" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
                      <span className="system-activity-page__range-separator" aria-hidden="true">to</span>
                      <input id="system-activity-date-to" type="date" aria-label="To date" value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
                      <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit system-activity-page__apply-btn" disabled={dateFrom === '' || dateTo === ''} onClick={applyDates}>Apply</button>
                      <button type="button" className="system-activity-page__clear-range" onClick={() => choosePreset('all')}>Clear dates</button>
                    </div>
                  )}
                </div>

                {active && (
                  <div className="system-activity-page__filter-actions">
                    <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit system-activity-page__clear-filters-btn" onClick={clearFilters}>
                      <span className="pcd-btn__label">Clear filters</span>
                    </button>
                  </div>
                )}
              </div>

              <div className="system-activity-page__feed-heading">
                <h2>Activity feed</h2>
                <div className="system-activity-page__feed-controls">
                  <span className="system-activity-page__feed-order"><BarsArrowDownIcon aria-hidden="true" />Newest first</span>
                  <label className="system-activity-page__per-page">
                    <span>Per page</span>
                    <select aria-label="Events per page" value={perPage} onChange={(event) => { setPerPage(Number(event.target.value)); resetCursor(); scrollFeed(); }}>
                      {PER_PAGE_OPTIONS.map((option) => <option key={option} value={option}>{option}</option>)}
                    </select>
                  </label>
                </div>
              </div>
              {list.isFetching && !list.isPending && <div className="system-activity-page__loading" role="status">Updating activity…</div>}

              {rows.length === 0 ? (
                active ? (
                  <EmptyState title="No activity matches your filters" description="Try another search or clear your filters to see more events." icon={ClipboardDocumentListIcon} actions={<button type="button" className="system-activity-page__details-button" onClick={clearFilters}>Clear filters</button>} />
                ) : (
                  <EmptyState title="No activity recorded yet" description="Events will appear here as people use the app and scheduled tasks run." icon={ClipboardDocumentListIcon} />
                )
              ) : (
                <>
                  <div className="system-activity-page__table-wrap" role="region" aria-label="Activity feed" tabIndex={0}>
                    <table className="system-activity-page__table" role="table">
                      <caption className="system-activity-page__sr-only">System activity, newest first. Open View details to compare recorded values.</caption>
                      <thead>
                        <tr>
                          <th scope="col">No.</th>
                          <th scope="col">Time</th>
                          <th scope="col">Who</th>
                          <th scope="col">What happened</th>
                          <th scope="col">About</th>
                          <th scope="col"><span className="system-activity-page__sr-only">Actions</span></th>
                        </tr>
                      </thead>
                      <tbody>
                        {rows.map((row, index) => {
                          const rowNumber = rowOffset + index + 1;
                          return (
                            <tr key={row.id}>
                              <td data-label="No." data-row-number={rowNumber} className="system-activity-page__row-number">{formatCount(rowNumber)}</td>
                              <td data-label="Time">
                                <div className="system-activity-page__time">
                                  {row.timestamp !== '-' && row.time_iso ? (
                                    <>
                                      <time dateTime={row.time_iso} title={`${row.timestamp} ${meta?.timezone ?? ''}`}>{row.time_ago}</time>
                                      <span className="system-activity-page__metadata">{row.time_exact}</span>
                                    </>
                                  ) : (
                                    <span className="system-activity-page__metadata">Time not recorded</span>
                                  )}
                                </div>
                              </td>
                              <td data-label="Who">
                                <div className="system-activity-page__actor-wrap">
                                  <span className="system-activity-page__avatar" aria-hidden="true">{initial(row.actor)}</span>
                                  <span className="system-activity-page__actor">{row.actor}<small className="system-activity-page__metadata">{row.actor_role}</small></span>
                                </div>
                              </td>
                              <td data-label="Sentence"><ActivityEvent row={row} /></td>
                              <td data-label="About"><ActivityEvent row={row} mode="entity" /></td>
                              <td data-label="View details" className="system-activity-page__row-action">
                                <button type="button" className="system-activity-page__details-button" aria-label="View activity details" onClick={() => setViewing(row)}>
                                  <span className="pcd-btn__label">View details</span>
                                </button>
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                  <nav className="system-activity-page__pagination" aria-label="Activity pagination">
                    <p className="system-activity-page__pagination-summary" aria-live="polite">
                      {(meta?.count ?? 0) > 0 ? (
                        <>
                          Showing {formatCount(rowOffset + 1)} to {formatCount(rowOffset + (meta?.count ?? 0))} events
                          {meta?.has_more && <span className="system-activity-page__pagination-more">· more available</span>}
                        </>
                      ) : 'Showing 0 events'}
                    </p>
                    {(meta?.prev_cursor || meta?.has_more) && (
                      <div className="system-activity-page__pagination-controls">
                        <button type="button" aria-label="Previous page" disabled={!meta?.prev_cursor} onClick={() => { if (meta?.prev_cursor) { setCursor(meta.prev_cursor); setOffset(Math.max(0, offset - perPage)); } }}>Previous</button>
                        <button type="button" aria-label="Next page" disabled={!meta?.next_cursor} onClick={() => { if (meta?.next_cursor) { setCursor(meta.next_cursor); setOffset(offset + perPage); } }}>Next</button>
                      </div>
                    )}
                  </nav>
                </>
              )}
            </>
          )}
        </section>

        <FormModal title="Activity details" subtitle="A plain-language summary of this event." dialogId="system-activity-details" overlayClass="tm-overlay--bounded" modalClass="tm-modal--bounded system-activity-page__details-modal" open={viewing !== null} onClose={() => setViewing(null)}>
          {viewing && (
            <div className="system-activity-page__details">
              <div className="system-activity-page__details-body">
                <section className="system-activity-page__details-section" aria-label="Activity summary">
                  <div className="system-activity-page__event">
                    <span className={`system-activity-page__event-icon system-activity-page__badge--${viewing.category}`} aria-hidden="true">
                      <ClipboardDocumentListIcon />
                    </span>
                    <div className="system-activity-page__event-content">
                      <span className="system-activity-page__activity">{viewing.description}</span>
                      <span className={`system-activity-page__badge system-activity-page__badge--${viewing.category}`}>{viewing.action_label}</span>
                    </div>
                  </div>
                  <div className="system-activity-page__details-meta-row"><span>{viewing.timestamp}</span></div>
                </section>
                <section className="system-activity-page__details-section" aria-label="Summary">
                  <h3 className="system-activity-page__details-section-title">Summary</h3>
                  <dl className="system-activity-page__details-grid">
                    <div className="system-activity-page__details-field">
                      <dt>Who</dt>
                      <dd><span>{viewing.actor}</span> <span className="system-activity-page__metadata">{viewing.actor_role}</span></dd>
                    </div>
                    <div className="system-activity-page__details-field">
                      <dt>About</dt>
                      <dd>
                        {viewing.entity_url ? (
                          <a className="system-activity-page__entity-link" href={viewing.entity_url}>{viewing.about}<ArrowUpRightIcon aria-hidden="true" /></a>
                        ) : viewing.about}
                      </dd>
                    </div>
                    {viewing.details.map((detail) => (
                      <div className="system-activity-page__details-field" key={detail.label}>
                        <dt>{detail.label}</dt>
                        <dd>{detail.value}</dd>
                      </div>
                    ))}
                  </dl>
                </section>
                {viewing.changes.length > 0 && (
                  <section className="system-activity-page__details-section" aria-label="Changes">
                    <h3 className="system-activity-page__details-section-title">Changes</h3>
                    <div className="system-activity-page__diff-wrap" role="region" aria-label="Before and after values" tabIndex={0}>
                      <table className="system-activity-page__diff">
                        <thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                        <tbody>
                          {viewing.changes.map((change) => (
                            <tr key={change.label}><th scope="row">{change.label}</th><td>{change.before}</td><td>{change.after}</td></tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </section>
                )}
                <details className="system-activity-page__details-section system-activity-page__details-section--technical">
                  <summary className="system-activity-page__details-section-title">Developer details</summary>
                  <dl className="system-activity-page__details-grid">
                    <div className="system-activity-page__details-field"><dt>Raw action</dt><dd><code>{viewing.action}</code></dd></div>
                    <div className="system-activity-page__details-field"><dt>Raw entity</dt><dd><code>{viewing.entity_type}</code></dd></div>
                    <div className="system-activity-page__details-field"><dt>Entity ID</dt><dd>{viewing.entity_id}</dd></div>
                  </dl>
                </details>
              </div>
              <div className="tm-footer system-activity-page__details-footer">
                <button type="button" className="tm-btn tm-btn--primary" onClick={() => setViewing(null)}>Close</button>
              </div>
            </div>
          )}
        </FormModal>
      </div>
    </PageFrame>
  );
}

function ActivityEvent({ row, mode = 'activity' }: { row: ActivityRow; mode?: 'activity' | 'entity' }) {
  if (mode === 'entity') {
    return (
      <div className="system-activity-page__entity">
        {row.entity_url ? (
          <a className="system-activity-page__entity-link" href={row.entity_url}>{row.about}<ArrowUpRightIcon aria-hidden="true" /></a>
        ) : (
          <span className="system-activity-page__entity-type">{row.about}</span>
        )}
      </div>
    );
  }

  const Icon = iconFor(row.action);
  return (
    <div className="system-activity-page__event">
      <span className={`system-activity-page__event-icon system-activity-page__badge--${row.category}`} aria-hidden="true"><Icon /></span>
      <div className="system-activity-page__event-content">
        <span className="system-activity-page__activity">{row.description}</span>
        <span className={`system-activity-page__badge system-activity-page__badge--${row.category}`}>{row.action_label}</span>
      </div>
    </div>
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
    <details className="system-activity-page__combobox" onKeyDown={(event) => {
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
      <div className="system-activity-page__combobox-menu">
        <input type="search" placeholder={placeholder} aria-label={searchLabel} value={search} onChange={(event) => onSearch(event.target.value)} />
        <button type="button" className={allActive ? 'system-activity-page__option system-activity-page__option--active' : 'system-activity-page__option'} onClick={(event) => { onSelect('all'); closeDetails(event.currentTarget); }}>{allLabel}</button>
        {options.length === 0 ? (
          <span className="system-activity-page__empty-option">{empty}</span>
        ) : options.map((option) => (
          <button key={option.value} type="button" className={selectedValue === option.value ? 'system-activity-page__option system-activity-page__option--active' : 'system-activity-page__option'} onClick={(event) => { onSelect(option.value); closeDetails(event.currentTarget); }}>{option.label}</button>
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
    <div className="system-activity-page__combobox system-activity-page__actor-filter" ref={rootRef} onKeyDown={(event) => { if (event.key === 'Escape') { event.stopPropagation(); event.preventDefault(); setOpen(false); } }}>
      <button type="button" className="system-activity-page__filter-trigger" aria-expanded={open} aria-controls="sa-actor-menu" aria-label="Filter by actor" onClick={() => (open ? setOpen(false) : show())}>
        <span>Actor</span>
        <strong>{label}</strong>
        <ChevronDownIcon aria-hidden="true" />
      </button>
      {open && (
        <div id="sa-actor-menu" className="system-activity-page__combobox-menu">
          <input ref={searchRef} type="search" placeholder="Search all actors…" aria-label="Search actors" role="combobox" aria-autocomplete="list" aria-controls="sa-actor-options" aria-expanded={open} value={query} onChange={(event) => { setQuery(event.target.value); setActive(0); }} onKeyDown={(event) => {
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
          <div id="sa-actor-options" role="listbox" aria-label="Actors" className="system-activity-page__actor-options">
            {matches.map((item, index) => (
              <button key={item.value} type="button" role="option" tabIndex={-1} id={`sa-actor-option-${index}`} className={index === active ? 'system-activity-page__option system-activity-page__option--active' : 'system-activity-page__option'} aria-selected={item.value === value} onMouseDown={(event) => event.preventDefault()} onClick={() => choose(item)}>{item.label}</button>
            ))}
          </div>
          {matches.length === 0 && <p className="system-activity-page__empty-option" role="status">No actors match. Try another name.</p>}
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
