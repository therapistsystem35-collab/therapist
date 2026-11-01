import { useEffect, useState } from 'react';
import { ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { FormModal } from '../../components/modal/FormModal';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type ErrorRow = {
  id: string;
  datetime_full: string;
  url: string;
  url_preview: string;
  user: string;
  message_stack_trace: string;
  preview: string;
};

type ErrorPayload = {
  data: ErrorRow[];
  meta: { total: number; per_page: number; current_page: number; last_page: number; from: number | null; to: number | null };
};

/**
 * System errors. Markup matches system-errors.blade.php, the view modal, and the two confirm dialogs.
 */
export function SystemErrorsPage() {
  const stylesReady = usePageStyles({
    page: ['css/filament/Admin/Pages/system-errors.css'],
    bundles: adminBundleStyles('SystemErrors'),
  });
  usePageMeta({ title: 'System Errors', breadcrumbs: [{ url: null, label: 'System Errors' }] });

  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [page, setPage] = useState(1);
  const [viewing, setViewing] = useState<ErrorRow | null>(null);
  const [pendingDelete, setPendingDelete] = useState<ErrorRow | null>(null);
  const [clearOpen, setClearOpen] = useState(false);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const next = search.trim();
      setDebounced((current) => {
        if (current !== next) {
          setPage(1);
        }
        return next;
      });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const list = useQuery({
    queryKey: queryKeys.admin.systemErrors({ search: debounced, page }),
    queryFn: async () => (await api.get<ErrorPayload>('/admin/system-errors', { params: { search: debounced || undefined, page } })).data,
  });

  useEffect(() => {
    const current = list.data?.meta.current_page;
    if (current !== undefined && current !== page) {
      setPage(current);
    }
  }, [list.data?.meta.current_page, page]);

  const remove = useMutation({
    mutationFn: async (id: string) => (await api.delete<{ title: string }>(`/admin/system-errors/${encodeURIComponent(id)}`)).data,
    onSuccess: async (payload, id) => {
      toast({ title: payload.title, status: 'success' });
      setPendingDelete(null);
      setViewing((current) => (current?.id === id ? null : current));
      await queryClient.invalidateQueries({ queryKey: ['admin', 'system-errors'] });
    },
    onError: () => toast({ title: 'Delete failed', body: 'Something went wrong while deleting. Please try again.', status: 'danger' }),
  });

  const clearAll = useMutation({
    mutationFn: async () => (await api.post<{ title: string }>('/admin/system-errors/clear')).data,
    onSuccess: async (payload) => {
      toast({ title: payload.title, status: 'success' });
      setClearOpen(false);
      setViewing(null);
      setPage(1);
      await queryClient.invalidateQueries({ queryKey: ['admin', 'system-errors'] });
    },
    onError: () => toast({ title: 'Clear failed', body: 'Something went wrong while clearing errors. Please try again.', status: 'danger' }),
  });

  const loading = !stylesReady || list.isPending;
  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const filtered = debounced !== '';
  const busy = list.isFetching || remove.isPending || clearAll.isPending;

  return (
    <PageFrame>
      <div className="system-errors-page">
        <AdminPageHeader title="System Errors" subtitle="Operational exceptions and failure events persisted in the application database." />

        <div className="system-errors-page__toolbar">
          <label className="system-errors-page__search">
            <span className="sr-only">Search errors</span>
            <input
              type="search"
              className="system-errors-page__search-input"
              placeholder="Search message or URL…"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
            />
          </label>
          <button
            type="button"
            className="system-errors-page__danger-button"
            disabled={(meta?.total ?? 0) === 0}
            onClick={() => setClearOpen(true)}
          >
            Clear all
          </button>
        </div>

        <section className="system-errors-page__panel" aria-label="System errors">
          {loading ? (
            <SectionOverlay show message="Loading system errors…" />
          ) : rows.length === 0 ? (
            <EmptyState
              title={filtered ? 'No matching system errors' : 'No system errors recorded yet'}
              description={filtered ? 'Try a different search term.' : 'Uncaught exceptions and operational failures will appear here.'}
              icon={ExclamationTriangleIcon}
            />
          ) : (
            <>
              <div className={`system-errors-page__table-wrap${busy ? ' is-loading' : ''}`} role="region" aria-label="System errors table" tabIndex={0}>
                <TableOverlay show={list.isFetching && !list.isPending} />
                <table className="system-errors-page__table">
                  <thead>
                    <tr>
                      <th scope="col">When</th>
                      <th scope="col">User</th>
                      <th scope="col">URL</th>
                      <th scope="col">Preview</th>
                      <th scope="col">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {rows.map((row) => (
                      <tr key={row.id}>
                        <td><span className="system-errors-page__meta">{row.datetime_full}</span></td>
                        <td>{row.user}</td>
                        <td><span className="system-errors-page__meta">{row.url_preview}</span></td>
                        <td><span className="system-errors-page__preview">{row.preview}</span></td>
                        <td>
                          <div className="system-errors-page__actions">
                            <button type="button" className="system-errors-page__details-button" aria-label={`View error ${row.datetime_full}`} onClick={() => setViewing(row)}>
                              View
                            </button>
                            <button type="button" className="system-errors-page__delete-button" aria-label={`Delete error ${row.datetime_full}`} onClick={() => setPendingDelete(row)}>
                              Delete
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {meta && meta.last_page > 1 && meta.from !== null && meta.to !== null && (
                <div className="system-errors-page__pagination">
                  <ErrorPagination page={meta.current_page} lastPage={meta.last_page} from={meta.from} to={meta.to} total={meta.total} onPage={setPage} />
                </div>
              )}
            </>
          )}
        </section>

        <FormModal title="Error details" subtitle="Full exception message and stack trace for this record." dialogId="system-error-view" open={viewing !== null} onClose={() => { if (!remove.isPending) setViewing(null); }}>
          {viewing && (
            <div className="errors-page__view-body">
              <div className="errors-page__view-meta">
                <div className="errors-page__view-field">
                  <span className="errors-page__view-label">Date / time</span>
                  <span className="errors-page__view-value">{viewing.datetime_full}</span>
                </div>
                <div className="errors-page__view-field">
                  <span className="errors-page__view-label">URL</span>
                  <span className="errors-page__view-value errors-page__view-value--break">{viewing.url}</span>
                </div>
                <div className="errors-page__view-field">
                  <span className="errors-page__view-label">User</span>
                  <span className="errors-page__view-value">{viewing.user}</span>
                </div>
              </div>
              <div className="errors-page__view-stack-wrap">
                <span className="errors-page__view-label">Message & stack trace</span>
                <pre className="errors-page__view-stack">{viewing.message_stack_trace}</pre>
              </div>
            </div>
          )}
          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel" onClick={() => { if (!remove.isPending) setViewing(null); }}>Close</button>
            {viewing && (
              <button type="button" className="tm-btn tm-btn--danger" onClick={() => setPendingDelete(viewing)}>Delete</button>
            )}
          </div>
        </FormModal>

        <ConfirmModal title="Delete this error?" dialogId="system-error-delete" variant="alert" open={pendingDelete !== null} locked={remove.isPending} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={remove.isPending} onClick={() => setPendingDelete(null)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending || pendingDelete === null} onClick={() => pendingDelete && remove.mutate(pendingDelete.id)}>
              <BusyButton busy={remove.isPending} idleLabel="Delete" busyLabel="Deleting…" />
            </button>
          </>
        }>
          <p className="tm-confirm-text">Remove this system error record? This cannot be undone.</p>
        </ConfirmModal>

        <ConfirmModal title="Clear all errors?" dialogId="system-error-clear-all" variant="alert" open={clearOpen} locked={clearAll.isPending} onClose={() => { if (!clearAll.isPending) setClearOpen(false); }} footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={clearAll.isPending} onClick={() => setClearOpen(false)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={clearAll.isPending} onClick={() => clearAll.mutate()}>
              <BusyButton busy={clearAll.isPending} idleLabel="Clear all" busyLabel="Clearing…" />
            </button>
          </>
        }>
          <p className="tm-confirm-text">Delete every system error record? Scheduled prune also removes rows older than the retention window.</p>
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}

function ErrorPagination({ page, lastPage, from, to, total, onPage }: { page: number; lastPage: number; from: number; to: number; total: number; onPage: (page: number) => void }) {
  const go = (next: number) => {
    onPage(next);
    document.querySelector('.system-errors-page')?.scrollIntoView();
  };
  const items = pageWindow(page, lastPage);

  return (
    <nav role="navigation" aria-label="Pagination Navigation" className="flex items-center justify-between">
      <div className="flex justify-between flex-1 sm:hidden">
        <span>
          {page <= 1 ? (
            <span className="relative inline-flex items-center px-4 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default leading-5 rounded-md">« Previous</span>
          ) : (
            <button type="button" className="relative inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 leading-5 rounded-md" onClick={() => go(page - 1)}>« Previous</button>
          )}
        </span>
        <span>
          {page >= lastPage ? (
            <span className="relative inline-flex items-center px-4 py-2 ml-3 text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default leading-5 rounded-md">Next »</span>
          ) : (
            <button type="button" className="relative inline-flex items-center px-4 py-2 ml-3 text-sm font-medium text-gray-700 bg-white border border-gray-300 leading-5 rounded-md" onClick={() => go(page + 1)}>Next »</button>
          )}
        </span>
      </div>
      <div className="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
        <p className="text-sm text-gray-700 leading-5">
          <span>Showing</span> <span className="font-medium">{from}</span> <span>to</span> <span className="font-medium">{to}</span> <span>of</span> <span className="font-medium">{total}</span> <span>results</span>
        </p>
        <span className="relative z-0 inline-flex rounded-md shadow-sm">
          {page <= 1 ? (
            <span aria-disabled="true" aria-label="« Previous"><span className="relative inline-flex items-center px-2 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default rounded-l-md leading-5" aria-hidden="true"><Chevron direction="left" /></span></span>
          ) : (
            <button type="button" className="relative inline-flex items-center px-2 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 rounded-l-md leading-5" aria-label="« Previous" onClick={() => go(page - 1)}><Chevron direction="left" /></button>
          )}
          {items.map((item, index) => (
            item === '…' ? (
              <span key={`gap-${index}`} aria-disabled="true"><span className="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-gray-700 bg-white border border-gray-300 cursor-default leading-5">…</span></span>
            ) : item === page ? (
              <span key={item} aria-current="page"><span className="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default leading-5">{item}</span></span>
            ) : (
              <button key={item} type="button" className="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-gray-700 bg-white border border-gray-300 leading-5" aria-label={`Go to page ${item}`} onClick={() => go(item)}>{item}</button>
            )
          ))}
          {page >= lastPage ? (
            <span aria-disabled="true" aria-label="Next »"><span className="relative inline-flex items-center px-2 py-2 -ml-px text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default rounded-r-md leading-5" aria-hidden="true"><Chevron direction="right" /></span></span>
          ) : (
            <button type="button" className="relative inline-flex items-center px-2 py-2 -ml-px text-sm font-medium text-gray-500 bg-white border border-gray-300 rounded-r-md leading-5" aria-label="Next »" onClick={() => go(page + 1)}><Chevron direction="right" /></button>
          )}
        </span>
      </div>
    </nav>
  );
}

function Chevron({ direction }: { direction: 'left' | 'right' }) {
  const path = direction === 'left'
    ? 'M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z'
    : 'M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z';
  return (
    <svg className="w-5 h-5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
      <path fillRule="evenodd" d={path} clipRule="evenodd" />
    </svg>
  );
}

function pageWindow(current: number, last: number): Array<number | '…'> {
  if (last <= 7) {
    return Array.from({ length: last }, (_, index) => index + 1);
  }
  const pages: Array<number | '…'> = [1];
  const start = Math.max(2, current - 1);
  const end = Math.min(last - 1, current + 1);
  if (start > 2) {
    pages.push('…');
  }
  for (let number = start; number <= end; number += 1) {
    pages.push(number);
  }
  if (end < last - 1) {
    pages.push('…');
  }
  pages.push(last);
  return pages;
}
