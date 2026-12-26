import { ChevronDownIcon, ChevronUpIcon, ChevronsUpDownIcon, EyeIcon, GlobeIcon, MailIcon, MessagesSquareIcon, PencilIcon, Trash2Icon } from '@/components/common/icons';
import type { Lead } from '@/lib/api/admin/leads';
import type { Option } from '@/lib/api/types';
import { CameraIcon } from './icons';
import { contactText, formatCount, leadKey, pageWindow, plural, sourceMeta, tableMeta } from './leadFormat';

export type SortState = { sort: string; direction: string };

export type RowHandlers = {
  onView: (lead: Lead) => void;
  onEdit: (lead: Lead) => void;
  onDelete: (lead: Lead) => void;
  onStatus: (lead: Lead, status: string) => void;
  onFollowUp: (lead: Lead, date: string) => void;
};

export function LeadsTable({
  rows,
  firstNumber,
  statusOptions,
  sorting,
  onSort,
  selected,
  onSelect,
  busy,
  ...handlers
}: RowHandlers & {
  rows: Lead[];
  firstNumber: number;
  statusOptions: Option[];
  sorting: SortState;
  onSort: (column: string) => void;
  selected: string[];
  onSelect: (keys: string[]) => void;
  busy: boolean;
}) {
  const keys = rows.map(leadKey);
  const allSelected = keys.length > 0 && keys.every((key) => selected.includes(key));
  const header = (column: string, label: string, className: string) => {
    const active = sorting.sort === column;
    const descending = active && sorting.direction === 'desc';
    const SortIcon = !active ? ChevronsUpDownIcon : descending ? ChevronDownIcon : ChevronUpIcon;

    return (
      <th scope="col" className={`${className} leads-page__col-sortable${active ? ' leads-page__col-sortable--active' : ''}`} aria-sort={active ? (descending ? 'descending' : 'ascending') : undefined}>
        <button type="button" className="leads-page__sort" onClick={() => onSort(column)}>
          <span>{label}</span>
          <SortIcon className="leads-page__sort-icon" aria-hidden="true" />
          <span className="leads-page__sr-only">{!active ? ', sort ascending' : descending ? ', sorted descending. Sort ascending' : ', sorted ascending. Sort descending'}</span>
        </button>
      </th>
    );
  };

  return (
    <div className={`leads-page__table-wrap${busy ? ' leads-page__table-wrap--busy' : ''}`} aria-busy={busy}>
      <table className="leads-page__table">
        <caption className="leads-page__sr-only">Therapist leads. Column headers with buttons sort the list.</caption>
        <thead>
          <tr>
            <th scope="col" className="leads-page__col-select">
              <label className="leads-page__check" htmlFor="leads-select-page">
                <input id="leads-select-page" type="checkbox" checked={allSelected} onChange={(event) => onSelect(event.target.checked ? keys : [])} />
                <span className="leads-page__sr-only">Select all leads on this page</span>
                <span className="leads-page__check-text" aria-hidden="true">Select all</span>
              </label>
            </th>
            {header('name', 'Lead', 'leads-page__col-lead')}
            <th scope="col" className="leads-page__col-contact">Contact</th>
            <th scope="col" className="leads-page__col-source">Source</th>
            {header('status', 'Status', 'leads-page__col-status')}
            {header('follow_up_date', 'Follow-up', 'leads-page__col-follow-up')}
            <th scope="col" className="leads-page__col-actions"><span className="leads-page__sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          {rows.map((lead, index) => {
            const key = leadKey(lead);
            return (
              <LeadRow
                key={key}
                lead={lead}
                number={firstNumber + index}
                statusOptions={statusOptions}
                selected={selected.includes(key)}
                onToggle={(checked) => onSelect(checked ? [...selected, key] : selected.filter((other) => other !== key))}
                {...handlers}
              />
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

function LeadRow({
  lead,
  number,
  statusOptions,
  selected,
  onToggle,
  onView,
  onEdit,
  onDelete,
  onStatus,
  onFollowUp,
}: RowHandlers & { lead: Lead; number: number; statusOptions: Option[]; selected: boolean; onToggle: (checked: boolean) => void }) {
  const id = leadKey(lead);
  const meta = tableMeta(lead);
  const source = sourceMeta(lead);
  const contact = contactText(lead);
  const links = lead.contact_links;
  const handle = `@${lead.instagram_handle}`;

  return (
    <tr className={`leads-page__row${lead.overdue ? ' leads-page__row--overdue' : ''}${selected ? ' leads-page__row--selected' : ''}`}>
      <td className="leads-page__col-select">
        <label className="leads-page__check" htmlFor={`lead-select-${id}`}>
          <input id={`lead-select-${id}`} type="checkbox" checked={selected} onChange={(event) => onToggle(event.target.checked)} />
          <span className="leads-page__sr-only">Select {lead.name}</span>
        </label>
      </td>
      <td className="leads-page__col-lead">
        <div className="leads-page__lead-line">
          <span className="leads-page__row-number">#{formatCount(number)}</span>
          <button type="button" className="leads-page__name" onClick={() => onView(lead)}>{lead.name}</button>
        </div>
        {meta !== '' ? <p className="leads-page__lead-meta">{meta}</p> : null}
        {lead.notes_preview ? <p className="leads-page__lead-notes" title={lead.notes}>{lead.notes_preview}</p> : null}
      </td>
      <td className="leads-page__col-contact">
        {contact !== '' ? <span className="leads-page__contact-text">{contact}</span> : null}
        {links.whatsapp || links.instagram || links.email || links.website ? (
          <span className="leads-page__contact-links">
            {links.whatsapp ? (
              <a className="leads-page__contact-link leads-page__contact-link--whatsapp" href={links.whatsapp} target="_blank" rel="noopener noreferrer" title="WhatsApp" aria-label={`Message ${lead.name} on WhatsApp (opens in a new tab)`}>
                <MessagesSquareIcon className="leads-page__contact-icon" aria-hidden="true" />
              </a>
            ) : null}
            {links.instagram ? (
              <a className="leads-page__contact-link" href={links.instagram} target="_blank" rel="noopener noreferrer" title={`Instagram ${handle}`} aria-label={`Instagram profile ${handle} of ${lead.name} (opens in a new tab)`}>
                <CameraIcon className="leads-page__contact-icon" />
              </a>
            ) : null}
            {links.email ? (
              <a className="leads-page__contact-link" href={links.email} title={`Email ${lead.email}`} aria-label={`Email ${lead.name}`}>
                <MailIcon className="leads-page__contact-icon" aria-hidden="true" />
              </a>
            ) : null}
            {links.website ? (
              <a className="leads-page__contact-link" href={links.website} target="_blank" rel="noopener noreferrer" title="Website" aria-label={`Website of ${lead.name} (opens in a new tab)`}>
                <GlobeIcon className="leads-page__contact-icon" aria-hidden="true" />
              </a>
            ) : null}
          </span>
        ) : null}
      </td>
      <td className="leads-page__col-source">
        {lead.source_label ? <span className="leads-page__source">{lead.source_label}</span> : null}
        {source !== '' ? <span className="leads-page__source-meta">{source}</span> : null}
      </td>
      <td className="leads-page__col-status">
        <label className="leads-page__sr-only" htmlFor={`lead-status-${id}`}>Status for {lead.name}</label>
        <select
          key={lead.status}
          id={`lead-status-${id}`}
          className={`leads-page__inline-select leads-page__inline-select--${lead.badge}`}
          defaultValue={lead.status}
          onChange={(event) => onStatus(lead, event.target.value)}
        >
          {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      </td>
      <td className="leads-page__col-follow-up">
        <label className="leads-page__follow-up-label" htmlFor={`lead-follow-up-${id}`}>
          <span aria-hidden="true">Follow-up</span>
          <span className="leads-page__sr-only">Follow-up date for {lead.name}</span>
        </label>
        {/* Uncontrolled, so a date typed part by part is not overwritten; a half typed year is not sent. */}
        <input
          key={lead.follow_up_date}
          id={`lead-follow-up-${id}`}
          type="date"
          className={`leads-page__inline-date${lead.overdue ? ' leads-page__inline-date--overdue' : ''}`}
          defaultValue={lead.follow_up_date}
          onChange={(event) => {
            const date = event.target.value;
            if (date === '' || /^[12]\d{3}-/.test(date)) onFollowUp(lead, date);
          }}
        />
        {lead.overdue ? <span className="leads-page__overdue-tag">Overdue</span> : null}
      </td>
      <td className="leads-page__col-actions">
        <div className="leads-page__row-actions" role="group" aria-label={`Actions for ${lead.name}`}>
          <button type="button" className="leads-page__icon-btn" onClick={() => onView(lead)} aria-label={`View details for ${lead.name}`} title="View details">
            <EyeIcon aria-hidden="true" />
          </button>
          <button type="button" className="leads-page__icon-btn leads-page__icon-btn--edit" onClick={() => onEdit(lead)} aria-label={`Edit ${lead.name}`} title="Edit">
            <PencilIcon aria-hidden="true" />
          </button>
          <button type="button" className="leads-page__icon-btn leads-page__icon-btn--danger" onClick={() => onDelete(lead)} aria-label={`Delete ${lead.name}`} title="Delete">
            <Trash2Icon aria-hidden="true" />
          </button>
        </div>
      </td>
    </tr>
  );
}

export function Pagination({ meta, onPage }: { meta: { total: number; per_page: number; current_page: number; last_page: number }; onPage: (page: number) => void }) {
  const current = meta.current_page;
  const last = meta.last_page;
  const first = (current - 1) * meta.per_page + 1;

  return (
    <nav className="leads-page__pagination" aria-label="Leads pagination">
      <p className="leads-page__pagination-summary" aria-live="polite">
        Showing {formatCount(first)} to {formatCount(Math.min(current * meta.per_page, meta.total))} of {formatCount(meta.total)} {plural(meta.total, 'lead')}
      </p>
      {last > 1 ? (
        <div className="leads-page__pagination-controls">
          <button type="button" onClick={() => onPage(current - 1)} disabled={current <= 1} aria-label="Previous page">Previous</button>
          {pageWindow(current, last).map((page) => (
            <button key={page} type="button" onClick={() => onPage(page)} aria-label={`Page ${page}`} aria-current={page === current ? 'page' : undefined}>{page}</button>
          ))}
          <button type="button" onClick={() => onPage(current + 1)} disabled={current >= last} aria-label="Next page">Next</button>
        </div>
      ) : null}
    </nav>
  );
}
