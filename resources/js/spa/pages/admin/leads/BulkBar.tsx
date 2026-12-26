import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { DownloadIcon, Icon, Trash2Icon } from '@/components/common/icons';
import type { LeadBulkChange } from '@/lib/api/admin/leads';
import type { Option } from '@/lib/api/types';
import { formatCount, plural } from './leadFormat';

/** Actions for the selected leads, stuck to the bottom of the viewport; on narrow screens behind an "Actions" toggle. */
export function BulkBar({
  count,
  statusOptions,
  updating,
  exporting,
  onUpdate,
  onExport,
  onDelete,
  onClear,
}: {
  count: number;
  statusOptions: Option[];
  updating: boolean;
  exporting: boolean;
  onUpdate: (change: Omit<LeadBulkChange, 'ids'>) => void;
  onExport: () => void;
  onDelete: () => void;
  onClear: () => void;
}) {
  const [open, setOpen] = useState(false);
  const [status, setStatus] = useState('');
  const [date, setDate] = useState('');
  const [statusError, setStatusError] = useState('');
  const [dateError, setDateError] = useState('');

  return (
    <section className={`leads-page__bulk-bar${open ? ' leads-page__bulk-bar--open' : ''}`} aria-label="Actions for selected leads">
      <div className="leads-page__bulk-head">
        <p className="leads-page__bulk-count" aria-live="polite">
          <strong>{formatCount(count)}</strong> {plural(count, 'lead')} selected
        </p>
        <span className="leads-page__bulk-toggle">
          <Button variant="secondary" type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-controls="leads-bulk-actions">
            {open ? 'Hide actions' : 'Actions'}
          </Button>
        </span>
        <Button variant="secondary" type="button" onClick={onClear} aria-label="Clear selection">Clear</Button>
      </div>

      <div className="leads-page__bulk-actions" id="leads-bulk-actions">
        <div className="leads-page__bulk-group">
          <label className="leads-page__sr-only" htmlFor="leads-bulk-status">New status for the selected leads</label>
          <select id="leads-bulk-status" className="leads-page__select" value={status} onChange={(event) => setStatus(event.target.value)}>
            <option value="">Change status</option>
            {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
          </select>
          <Button
            variant="secondary"
            type="button"
            disabled={updating}
            onClick={() => {
              setStatusError(status === '' ? 'Choose a status to apply.' : '');
              if (status !== '') onUpdate({ status });
            }}
          >
            Apply
          </Button>
          {statusError !== '' ? <span className="leads-page__bulk-error" role="alert">{statusError}</span> : null}
        </div>

        <div className="leads-page__bulk-group">
          <label className="leads-page__sr-only" htmlFor="leads-bulk-follow-up">Follow-up date for the selected leads</label>
          <input id="leads-bulk-follow-up" type="date" className="leads-page__input" value={date} onChange={(event) => setDate(event.target.value)} />
          <Button
            variant="secondary"
            type="button"
            disabled={updating}
            onClick={() => {
              setDateError(date === '' ? 'Choose a follow-up date, or use Clear date.' : '');
              if (date !== '') onUpdate({ change_follow_up: true, follow_up_date: date });
            }}
          >
            Set date
          </Button>
          <Button variant="secondary" type="button" disabled={updating} onClick={() => onUpdate({ change_follow_up: true, follow_up_date: null })}>Clear date</Button>
          {dateError !== '' ? <span className="leads-page__bulk-error" role="alert">{dateError}</span> : null}
        </div>

        <div className="leads-page__bulk-group">
          <Button variant="secondary" type="button" icon={<Icon icon={DownloadIcon} />} disabled={exporting} onClick={onExport}>Export to Excel</Button>
          <span className="leads-page__bulk-delete">
            <Button variant="secondary" type="button" icon={<Icon icon={Trash2Icon} />} onClick={onDelete}>Delete</Button>
          </span>
        </div>
      </div>
    </section>
  );
}
