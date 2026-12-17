import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Icon, PhoneOutgoingIcon, PlusIcon, UploadIcon } from '@/components/common/icons';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import {
  useBulkDeleteLeads,
  useBulkUpdateLeads,
  useCreateLead,
  useDeleteLead,
  useExportLeads,
  useLeads,
  useUpdateLead,
  useUpdateLeadFollowUp,
  useUpdateLeadStatus,
  type Lead,
} from '@/lib/api/admin/leads';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { LeadDrawer } from './LeadDrawer';
import { emptyLead, fieldsOf, LeadForm } from './LeadForm';
import { LeadImport } from './LeadImport';
import { BulkBar } from './leads/BulkBar';
import { filterChips, Filters, NO_FILTERS, type FilterValues } from './leads/Filters';
import { SortAscendingIcon, SortDescendingIcon } from './leads/icons';
import { formatCount, leadKey, plural } from './leads/leadFormat';
import { LeadsTable, Pagination } from './leads/LeadsTable';
import { StatCards, type Card } from './leads/StatCards';
import './leads/leads.css';

const SORT_OPTIONS = [
  { value: '', label: 'Default' },
  { value: 'name', label: 'Name' },
  { value: 'followers', label: 'Followers' },
  { value: 'found_at', label: 'Found date' },
  { value: 'follow_up_date', label: 'Follow-up' },
  { value: 'status', label: 'Status' },
];
const PER_PAGE = [25, 50, 100];

/** Which card describes the current status, overdue and new-this-week filters. */
function activeCard({ status, overdue, newThisWeek }: FilterValues): Card | '' {
  if (newThisWeek) return !overdue && status === 'all' ? 'new_this_week' : '';
  if (overdue) return status === 'all' ? 'overdue' : '';
  if (status === 'all') return 'total';
  return status === 'contacted' || status === 'interested' || status === 'subscribed' ? status : '';
}

/**
 * Admin Leads (/admin-dashboard/leads): the React port of main's Filament page. The URL keeps the sort, direction and
 * page size. Selection lasts until the page, a filter or the sort changes, or anything is written.
 */
export function LeadsPage() {
  usePageMeta({ title: 'Leads', breadcrumbs: [{ url: null, label: 'Leads' }] });

  const [params, setParams] = useSearchParams();
  const sort = SORT_OPTIONS.some((option) => option.value === params.get('sort')) ? (params.get('sort') ?? '') : '';
  const direction = params.get('direction') === 'desc' ? 'desc' : 'asc';
  const perPage = PER_PAGE.includes(Number(params.get('perPage'))) ? Number(params.get('perPage')) : 25;
  const [filters, setFilters] = useState<FilterValues>(NO_FILTERS);
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<string[]>([]);
  const [viewingKey, setViewingKey] = useState<string | null>(null);
  const [deleting, setDeleting] = useState<Lead | null>(null);
  const [deletingSelected, setDeletingSelected] = useState(false);
  const [importing, setImporting] = useState(false);

  const query = useLeads({ ...filters, sort, direction, perPage, page });
  const data = query.data?.data;
  const rows = data?.rows ?? [];
  const meta = query.data?.meta;
  const statusOptions = data?.status_options ?? [];
  const selectedRows = rows.filter((row) => selected.includes(leadKey(row)));
  const selectedIds = selectedRows.map((row) => row.id);
  const viewing = rows.find((row) => leadKey(row) === viewingKey) ?? null;
  const filtered = filterChips(filters, data).length > 0;

  const clearSelection = () => setSelected([]);
  /** A write: the selection goes, and main returns to page one after a create, a delete or an import. */
  const written = (resetPage: boolean) => {
    clearSelection();
    if (resetPage) setPage(1);
  };
  /** Every change to what is listed starts again at page one without a selection. */
  const relist = () => written(true);
  const refilter = (change: Partial<FilterValues>) => {
    setFilters((current) => ({ ...current, ...change }));
    relist();
  };
  const setView = (next: { sort?: string; direction?: string; perPage?: number }) => {
    const view = { sort, direction, perPage, ...next };
    setParams(
      (current) => {
        const url = new URLSearchParams(current);
        const entries = [['sort', view.sort, ''], ['direction', view.direction, 'asc'], ['perPage', String(view.perPage), '25']];
        for (const [key, value, fallback] of entries) {
          if (value === fallback) url.delete(key);
          else url.set(key, value);
        }
        return url;
      },
      { replace: true },
    );
    relist();
  };

  const selectCard = (card: Card) => refilter({
    status: card === 'contacted' || card === 'interested' || card === 'subscribed' ? card : 'all',
    overdue: card === 'overdue',
    newThisWeek: card === 'new_this_week',
  });

  const create = useFormModal(useCreateLead(), { empty: emptyLead, variables: (fields) => fields, onSaved: () => written(true) });
  const edit = useFormModal(useUpdateLead(), {
    empty: emptyLead,
    variables: (fields, lead: Lead | null) => ({ ...fields, id: lead?.id ?? '' }),
    onSaved: () => written(false),
  });
  const remove = useDeleteLead();
  const removeSelected = useBulkDeleteLeads();
  const updateSelected = useBulkUpdateLeads();
  const exportSelected = useExportLeads();
  const setStatus = useUpdateLeadStatus();
  const setFollowUp = useUpdateLeadFollowUp();

  const openEdit = (lead: Lead) => edit.openWith(fieldsOf(lead), lead);
  const formOptions = {
    countries: data?.phone_countries ?? [],
    statusOptions,
    sourceOptions: data?.source_options ?? [],
    typeOptions: data?.type_options ?? [],
  };
  const addButton = (label: string) => (
    <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={() => create.openWith()}>{label}</Button>
  );

  return (
    <div className="leads-page">
      <PageHeader
        title="Leads"
        subtitle="Track therapists to follow up about subscribing."
        actions={(
          <div className="leads-page__header-actions">
            <Button variant="secondary" type="button" icon={<Icon icon={UploadIcon} />} onClick={() => setImporting(true)}>Import leads</Button>
            {addButton('Add lead')}
          </div>
        )}
      />

      <StatCards stats={data?.stats} days={data?.new_this_week_days ?? 7} active={activeCard(filters)} onSelect={selectCard} />

      <section className="leads-page__panel" aria-label="Therapist leads">
        <Filters values={filters} options={data} onChange={refilter} onClear={() => refilter(NO_FILTERS)} />

        <div className="leads-page__list-bar">
          <p className="leads-page__summary" aria-live="polite">
            {meta ? <><strong>{formatCount(meta.total)}</strong> {plural(meta.total, 'lead')}</> : null}
          </p>
          <div className="leads-page__list-controls">
            <div className="leads-page__control">
              <label htmlFor="leads-sort">Sort by</label>
              <select
                id="leads-sort"
                className="leads-page__select leads-page__select--compact"
                value={sort}
                onChange={(event) => setView({ sort: event.target.value, ...(event.target.value === '' ? { direction: 'asc' } : {}) })}
              >
                {SORT_OPTIONS.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </select>
              <button
                type="button"
                className="leads-page__direction"
                onClick={() => setView({ direction: direction === 'asc' ? 'desc' : 'asc' })}
                disabled={sort === ''}
                aria-label={direction === 'desc' ? 'Sorted descending. Sort ascending' : 'Sorted ascending. Sort descending'}
                title={direction === 'desc' ? 'Descending' : 'Ascending'}
              >
                {direction === 'desc' ? <SortDescendingIcon className="leads-page__direction-icon" /> : <SortAscendingIcon className="leads-page__direction-icon" />}
              </button>
            </div>
            <div className="leads-page__control">
              <label htmlFor="leads-per-page">Per page</label>
              <select id="leads-per-page" className="leads-page__select leads-page__select--compact" value={perPage} onChange={(event) => setView({ perPage: Number(event.target.value) })}>
                {(data?.per_page_options ?? PER_PAGE).map((option) => <option key={option} value={option}>{option}</option>)}
              </select>
            </div>
          </div>
        </div>

        {query.isPending ? (
          <div className="leads-page__skeleton" role="status" aria-label="Loading leads">
            {[0, 1, 2, 3, 4].map((index) => <div key={index} />)}
          </div>
        ) : query.isError ? (
          <div className="leads-page__state">
            <ErrorState kind="load" size="compact" onRetry={() => void query.refetch()} />
          </div>
        ) : rows.length === 0 ? (
          <EmptyState
            icon={PhoneOutgoingIcon}
            title={filtered ? 'No leads match your filters.' : 'Nothing here yet'}
            description={filtered ? 'Try adjusting your filters or clear them to see all leads.' : 'Add therapists you have talked to, or import the weekly lead file.'}
            action={filtered ? undefined : addButton('Add your first lead')}
          />
        ) : (
          <>
            <LeadsTable
              rows={rows}
              firstNumber={meta ? (meta.current_page - 1) * meta.per_page + 1 : 1}
              statusOptions={statusOptions}
              sorting={{ sort, direction }}
              onSort={(column) => setView({ sort: column, direction: sort === column && direction === 'asc' ? 'desc' : 'asc' })}
              selected={selected}
              onSelect={setSelected}
              busy={query.isFetching}
              onView={(lead) => setViewingKey(leadKey(lead))}
              onEdit={openEdit}
              onDelete={setDeleting}
              onStatus={(lead, status) => setStatus.mutate({ id: lead.id, status }, { onSuccess: clearSelection })}
              onFollowUp={(lead, date) => setFollowUp.mutate({ id: lead.id, date }, { onSuccess: clearSelection })}
            />
            {meta ? <Pagination meta={meta} onPage={(next) => { setPage(next); clearSelection(); }} /> : null}
          </>
        )}
      </section>

      {selectedRows.length > 0 ? (
        <BulkBar
          count={selectedRows.length}
          statusOptions={statusOptions}
          updating={updateSelected.isPending}
          exporting={exportSelected.isPending}
          onUpdate={(change) => updateSelected.mutate({ ids: selectedIds, ...change }, { onSuccess: clearSelection })}
          onExport={() => exportSelected.mutate(selectedIds, { onSuccess: clearSelection })}
          onDelete={() => setDeletingSelected(true)}
          onClear={clearSelection}
        />
      ) : null}

      <LeadDrawer
        lead={viewing}
        onClose={() => setViewingKey(null)}
        onEdit={(lead) => {
          setViewingKey(null);
          openEdit(lead);
        }}
      />

      <FormModal
        title="Add lead"
        subtitle="Track a therapist you have spoken to or have a phone number for."
        dialogId="create-lead-modal"
        submitLabel="Add lead"
        busyLabel="Adding…"
        formId="create-lead-form"
        frame="physio"
        size="form"
        confirmDiscard={false}
        {...create.modal}
      >
        <div className="leads-modal">
          <LeadForm formId="create-lead-form" onSubmit={create.submit} disabled={create.pending} fields={create.fields} set={create.set} errors={create.errors} idPrefix="cl" {...formOptions} />
        </div>
      </FormModal>

      <FormModal
        title="Edit lead"
        subtitle="Update contact details, status, and follow-up information."
        dialogId="edit-lead-modal"
        submitLabel="Save changes"
        busyLabel="Saving…"
        formId="edit-lead-form"
        frame="physio"
        size="form"
        confirmDiscard={false}
        {...edit.modal}
      >
        <div className="leads-modal">
          <LeadForm formId="edit-lead-form" onSubmit={edit.submit} disabled={edit.pending} fields={edit.fields} set={edit.set} errors={edit.errors} idPrefix="el" phoneAsInput {...formOptions} />
        </div>
      </FormModal>

      <ConfirmModal
        title="Delete lead?"
        subtitle="Remove this outreach record permanently."
        dialogId="delete-lead-modal"
        variant="danger"
        open={deleting !== null}
        busy={remove.isPending}
        busyLabel="Deleting…"
        confirmLabel="Delete lead"
        onClose={() => setDeleting(null)}
        onConfirm={() => deleting && remove.mutate(deleting.id, { onSuccess: () => { setDeleting(null); written(true); } })}
      >
        <p>Are you sure you want to delete <strong>{deleting?.name || 'this lead'}</strong>?</p>
        <p>This only removes the lead record. It does not affect any therapist account.</p>
      </ConfirmModal>

      <ConfirmModal
        title="Delete selected leads?"
        dialogId="bulk-delete-leads-modal"
        variant="danger"
        open={deletingSelected}
        busy={removeSelected.isPending}
        busyLabel="Deleting…"
        confirmLabel="Delete leads"
        onClose={() => setDeletingSelected(false)}
        onConfirm={() => removeSelected.mutate(selectedIds, {
          onSuccess: () => { setDeletingSelected(false); written(true); },
          onError: () => setDeletingSelected(false),
        })}
      >
        <p>Permanently delete {formatCount(selectedRows.length)} {plural(selectedRows.length, 'lead')}? This cannot be undone.</p>
        <p>This only removes the lead records. It does not affect any therapist account.</p>
      </ConfirmModal>

      <LeadImport
        open={importing}
        onClose={() => setImporting(false)}
        onImported={relist}
        sheet={data?.import.sheet ?? 'New leads'}
        maxKb={data?.import.max_file_kb ?? 5120}
      />
    </div>
  );
}
