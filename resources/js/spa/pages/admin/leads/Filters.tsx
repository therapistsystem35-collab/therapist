import { useEffect, useRef, useState } from 'react';
import { ChevronDownIcon, FunnelIcon, SearchIcon, SlidersHorizontalIcon, XIcon } from '@/components/common/icons';
import type { LeadList } from '@/lib/api/admin/leads';
import type { Option } from '@/lib/api/types';

export type FilterValues = {
  search: string;
  status: string;
  source: string;
  type: string;
  region: string;
  batch: string;
  contact: string;
  overdue: boolean;
  newThisWeek: boolean;
};

export const NO_FILTERS: FilterValues = { search: '', status: 'all', source: 'all', type: 'all', region: 'all', batch: 'all', contact: 'all', overdue: false, newThisWeek: false };

type Options = LeadList['data'] | undefined;

/** One removable chip per active filter, in filter bar order. */
export function filterChips(values: FilterValues, options: Options): { key: keyof FilterValues; label: string }[] {
  const label = (list: Option[] | undefined, value: string) => list?.find((option) => option.value === value)?.label ?? value;
  const chips: { key: keyof FilterValues; label: string }[] = [];

  if (values.search !== '') chips.push({ key: 'search', label: `Search: ${values.search}` });
  if (values.status !== 'all') chips.push({ key: 'status', label: `Status: ${label(options?.status_options, values.status)}` });
  if (values.source !== 'all') chips.push({ key: 'source', label: `Source: ${label(options?.source_options, values.source)}` });
  if (values.type !== 'all') chips.push({ key: 'type', label: `Type: ${label(options?.type_options, values.type)}` });
  if (values.region !== 'all') chips.push({ key: 'region', label: `Region: ${values.region}` });
  if (values.batch !== 'all') chips.push({ key: 'batch', label: `Batch: ${values.batch}` });
  if (values.contact !== 'all') chips.push({ key: 'contact', label: `Contact: ${label(options?.contact_options, values.contact)}` });
  if (values.overdue) chips.push({ key: 'overdue', label: 'Overdue only' });
  if (values.newThisWeek) chips.push({ key: 'newThisWeek', label: 'New this week' });

  return chips;
}

/** Search, Status, Source, the More filters panel (folded behind "Filters (N)" on a phone) and the chips. */
export function Filters({ values, options, onChange, onClear }: { values: FilterValues; options: Options; onChange: (change: Partial<FilterValues>) => void; onClear: () => void }) {
  const more = [values.type, values.region, values.batch, values.contact].filter((value) => value !== 'all').length + (values.overdue ? 1 : 0);
  const panel = more + (values.status !== 'all' ? 1 : 0) + (values.source !== 'all' ? 1 : 0);
  const [moreOpen, setMoreOpen] = useState(more > 0);
  const [panelOpen, setPanelOpen] = useState(false);
  const [text, setText] = useState(values.search);
  const chips = filterChips(values, options);

  // The timer must call the latest handler, not the one from the keystroke that started it.
  const change = useRef(onChange);
  useEffect(() => {
    change.current = onChange;
  });

  // The applied search changed from outside (a chip, Clear all): show it, keeping typed spaces otherwise.
  const [applied, setApplied] = useState(values.search);
  if (applied !== values.search) {
    setApplied(values.search);
    if (text.trim() !== values.search) setText(values.search);
  }

  useEffect(() => {
    if (text.trim() === values.search) return;
    const timer = window.setTimeout(() => change.current({ search: text.trim() }), 300);
    return () => window.clearTimeout(timer);
  }, [text, values.search]);

  const select = (key: 'status' | 'source' | 'type' | 'region' | 'batch' | 'contact', id: string, label: string, all: string, list: Option[] | undefined) => (
    <div className="leads-page__filter">
      <label className="leads-page__label" htmlFor={id}>{label}</label>
      <select id={id} className="leads-page__select" value={values[key]} onChange={(event) => onChange({ [key]: event.target.value })}>
        <option value="all">{all}</option>
        {(list ?? []).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
      </select>
    </div>
  );

  return (
    <div className={`leads-page__filterbar${panelOpen ? ' leads-page__filterbar--panel-open' : ''}`} role="search" aria-label="Lead filters">
      <div className="leads-page__filter-main">
        <div className="leads-page__search">
          <label className="leads-page__sr-only" htmlFor="leads-search">Search leads</label>
          <SearchIcon className="leads-page__search-icon" aria-hidden="true" />
          <input
            id="leads-search"
            type="search"
            className="leads-page__input leads-page__input--search"
            placeholder="Name, phone, Instagram, email or city"
            maxLength={120}
            value={text}
            onChange={(event) => setText(event.target.value)}
          />
        </div>

        <button type="button" className="leads-page__toggle leads-page__toggle--panel" onClick={() => setPanelOpen(!panelOpen)} aria-expanded={panelOpen} aria-controls="leads-filter-panel">
          <FunnelIcon className="leads-page__toggle-icon" aria-hidden="true" />
          <span>Filters{panel > 0 ? ` (${panel})` : ''}</span>
        </button>

        <div className="leads-page__filter-panel" id="leads-filter-panel">
          <div className="leads-page__filter-primary">
            {select('status', 'leads-status', 'Status', 'All statuses', options?.status_options)}
            {select('source', 'leads-source', 'Source', 'All sources', options?.source_options)}
            <button type="button" className="leads-page__toggle leads-page__toggle--more" onClick={() => setMoreOpen(!moreOpen)} aria-expanded={moreOpen} aria-controls="leads-more-filters">
              <SlidersHorizontalIcon className="leads-page__toggle-icon" aria-hidden="true" />
              <span>More filters{more > 0 ? ` (${more})` : ''}</span>
              <ChevronDownIcon className="leads-page__toggle-chevron" aria-hidden="true" />
            </button>
          </div>

          <div id="leads-more-filters" className={`leads-page__more-filters${moreOpen ? ' leads-page__more-filters--open' : ''}`}>
            {select('type', 'leads-type', 'Type', 'All types', options?.type_options)}
            {select('region', 'leads-region', 'Region', 'All regions', options?.region_options)}
            {select('batch', 'leads-import-batch', 'Import batch', 'All batches', options?.batch_options)}
            {select('contact', 'leads-contact-method', 'Contact', 'Any contact', options?.contact_options)}
            <div className="leads-page__filter">
              <span className="leads-page__label" aria-hidden="true">Follow-up</span>
              <label className="leads-page__checkbox-control" htmlFor="leads-overdue">
                <input id="leads-overdue" type="checkbox" checked={values.overdue} onChange={(event) => onChange({ overdue: event.target.checked })} />
                <span>Overdue only</span>
              </label>
            </div>
          </div>
        </div>
      </div>

      {chips.length > 0 ? (
        <ul className="leads-page__chips" aria-label="Active filters">
          {chips.map((chip) => (
            <li key={chip.key}>
              <button type="button" className="leads-page__chip" onClick={() => onChange({ [chip.key]: NO_FILTERS[chip.key] })} aria-label={`Remove filter ${chip.label}`}>
                <span className="leads-page__chip-label">{chip.label}</span>
                <XIcon className="leads-page__chip-icon" aria-hidden="true" />
              </button>
            </li>
          ))}
          <li>
            <button type="button" className="leads-page__chip-clear" onClick={onClear}>Clear all</button>
          </li>
        </ul>
      ) : null}
    </div>
  );
}
