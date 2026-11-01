import { useEffect, useState } from 'react';
import axios, { isAxiosError } from 'axios';
import { ArrowDownTrayIcon, InboxIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { FormModal } from '../../components/modal/FormModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { clientToast, toast } from '../../lib/toast/toast';

type EnquiryOption = { value: string; label: string };

type Row = {
  id: string;
  name: string;
  enquiry_type: string;
  enquiry_type_badge_variant: string;
  subject: string;
};

type Detail = Row & {
  email: string;
  phone: string;
  message: string;
  ip_address: string;
  user_agent: string;
  submitted_at: string;
};

type ListPayload = {
  data: Row[];
  meta: { total: number; per_page: number; current_page: number; last_page: number; from: number | null; to: number | null };
  enquiry_types: EnquiryOption[];
};

const ENQUIRY_TYPES: EnquiryOption[] = [
  { value: 'request_access', label: 'Request access' },
  { value: 'plans_and_pricing', label: 'Plans and pricing' },
  { value: 'account_help', label: 'Account help' },
  { value: 'product_question', label: 'Product question' },
  { value: 'privacy_or_security', label: 'Privacy or security' },
  { value: 'feedback', label: 'Feedback' },
  { value: 'waiting_list', label: 'Waiting list' },
  { value: 'other', label: 'Other' },
];

/**
 * Contact submissions. Markup matches contact-submissions.blade.php, the details modal,
 * the physio export form, and Livewire's Tailwind paginator.
 */
export function ContactSubmissionsPage() {
  const stylesReady = usePageStyles({
    page: ['css/filament/Admin/Pages/contact-submissions.css'],
    bundles: adminBundleStyles('ContactSubmissions'),
  });
  usePageMeta({ title: 'Contact Submissions', breadcrumbs: [{ url: null, label: 'Contact Submissions' }] });

  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [enquiry, setEnquiry] = useState('all');
  const [datePreset, setDatePreset] = useState('all');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(false);
  const [viewing, setViewing] = useState<Detail | null>(null);
  const [exporting, setExporting] = useState(false);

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

  const dateActive = datePreset !== 'all' && (datePreset !== 'custom' || (appliedFrom !== '' && appliedTo !== ''));
  const filtered = debounced !== '' || enquiry !== 'all' || dateActive;

  const list = useQuery({
    queryKey: queryKeys.admin.contactSubmissions({
      search: debounced,
      enquiry,
      datePreset,
      dateFrom: appliedFrom,
      dateTo: appliedTo,
      page,
    }),
    queryFn: async () => (await api.get<ListPayload>('/admin/contact-submissions', {
      params: {
        page,
        search: debounced || undefined,
        enquiry_type: enquiry,
        date_preset: datePreset,
        date_from: datePreset === 'custom' ? appliedFrom || undefined : undefined,
        date_to: datePreset === 'custom' ? appliedTo || undefined : undefined,
      },
    })).data,
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const enquiryTypes = list.data?.enquiry_types?.length ? list.data.enquiry_types : ENQUIRY_TYPES;
  const loading = !stylesReady || list.isPending;
  const total = meta?.total ?? 0;

  const view = useMutation({
    mutationFn: async (id: string) => (await api.get<{ data: Detail }>(`/admin/contact-submissions/${encodeURIComponent(id)}`)).data.data,
    onSuccess: async (detail) => {
      setViewing(detail);
      setOpen(true);
      await queryClient.invalidateQueries({ queryKey: queryKeys.admin.contactSubmissionsUnviewed });
    },
    onError: () => {
      toast({ title: 'Contact submission not found', status: 'danger' });
    },
  });

  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/admin/contact-submissions/${encodeURIComponent(id)}`),
    onSuccess: async () => {
      toast({ title: 'Contact submission deleted', status: 'success' });
      setOpen(false);
      setViewing(null);
      await queryClient.invalidateQueries({ queryKey: ['admin', 'contact-submissions'] });
      await queryClient.invalidateQueries({ queryKey: queryKeys.admin.contactSubmissionsUnviewed });
    },
    onError: () => {
      toast({ title: 'Could not delete this submission', status: 'danger' });
    },
  });

  function selectPreset(value: string): void {
    setDatePreset(value);
    if (value === 'custom') {
      return;
    }
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    setPage(1);
  }

  function applyRange(): void {
    if (dateFrom === '' && dateTo === '') {
      return;
    }
    if (dateFrom === '' || dateTo === '') {
      setDateFrom('');
      setDateTo('');
      toast({
        title: 'Incomplete date range',
        body: 'Set both From and To dates, then click Apply — or use a period pill.',
        status: 'danger',
      });
      return;
    }
    if (dateFrom > dateTo) {
      setDateFrom('');
      setDateTo('');
      toast({
        title: 'Invalid date range',
        body: 'From date must be on or before To date.',
        status: 'danger',
      });
      return;
    }
    setDatePreset('custom');
    setAppliedFrom(dateFrom);
    setAppliedTo(dateTo);
    setPage(1);
  }

  function clearFilters(): void {
    setSearch('');
    setDebounced('');
    setEnquiry('all');
    setDatePreset('all');
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    setPage(1);
  }

  function closeDetails(): void {
    if (remove.isPending) {
      return;
    }
    setOpen(false);
    setViewing(null);
  }

  async function exportCsv(): Promise<void> {
    if (exporting) {
      return;
    }
    setExporting(true);
    const fields: Record<string, string> = {};
    if (debounced !== '') {
      fields.search = debounced;
    }
    if (datePreset !== 'all') {
      fields.date_preset = datePreset;
    }
    if (datePreset === 'custom' && appliedFrom !== '') {
      fields.date_from = appliedFrom;
    }
    if (datePreset === 'custom' && appliedTo !== '') {
      fields.date_to = appliedTo;
    }
    if (enquiry !== 'all') {
      fields.enquiry_type = enquiry;
    }
    clientToast('Export CSV queued', "We'll add a Download notification to your bell menu when it's ready.", 'pending');
    try {
      const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
      const response = await axios.post<{ status?: string; title?: string; body?: string }>(
        '/admin-dashboard/exports/contact-submissions',
        fields,
        {
          withCredentials: true,
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': token,
          },
        },
      );
      if (response.data.status === 'already_in_progress') {
        clientToast(response.data.title || 'Export already in progress', response.data.body || '', 'pending');
      }
    } catch (error) {
      const data = isAxiosError(error) ? error.response?.data as { title?: string; body?: string } | undefined : undefined;
      clientToast(data?.title || 'Export failed', data?.body || 'Please try again.');
    } finally {
      setExporting(false);
    }
  }

  return (
    <PageFrame>
      <div className="contact-submissions-page">
        <AdminPageHeader title="Contact Submissions" subtitle="Review enquiries received through the public contact form." actions={
          <form onSubmit={(event) => { event.preventDefault(); void exportCsv(); }}>
            <button type="submit" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit" disabled={exporting}>
              <ArrowDownTrayIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" />
              <span className="pcd-btn__label">{exporting ? 'Queuing…' : 'Export CSV'}</span>
            </button>
          </form>
        } />

        <section className="contact-submissions-page__panel tl-loading-section-anchor" aria-label="Contact submissions">
          <SectionOverlay show={loading} message="Loading submissions…" />
          <TableOverlay show={!loading && list.isFetching} />
          <div className="contact-submissions-page__toolbar" role="search" aria-label="Contact submission filters">
            <div className="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--search">
              <label htmlFor="contact-submissions-search">Search submissions</label>
              <input id="contact-submissions-search" type="search" placeholder="Name or email..." value={search} onChange={(event) => setSearch(event.target.value)} />
            </div>
            <div className="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--filter">
              <label htmlFor="contact-submissions-enquiry-type">Enquiry type</label>
              <select id="contact-submissions-enquiry-type" value={enquiry} onChange={(event) => { setEnquiry(event.target.value); setPage(1); }}>
                <option value="all">All enquiry types</option>
                {enquiryTypes.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </select>
            </div>
            <div className="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--filter">
              <label htmlFor="contact-submissions-date-preset">Submitted</label>
              <select id="contact-submissions-date-preset" value={datePreset} onChange={(event) => selectPreset(event.target.value)}>
                <option value="all">All time</option>
                <option value="last_7">Last 7 days</option>
                <option value="last_30">Last 30 days</option>
                <option value="last_90">Last 90 days</option>
                <option value="custom">Custom range</option>
              </select>
            </div>
            {datePreset === 'custom' && (
              <div className="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--range">
                <label htmlFor="contact-submissions-date-from">Custom range</label>
                <div className="contact-submissions-page__range-controls">
                  <input id="contact-submissions-date-from" type="date" value={dateFrom} aria-label="From date" onChange={(event) => setDateFrom(event.target.value)} />
                  <span className="contact-submissions-page__range-separator" aria-hidden="true">to</span>
                  <input id="contact-submissions-date-to" type="date" value={dateTo} aria-label="To date" onChange={(event) => setDateTo(event.target.value)} />
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit contact-submissions-page__apply-btn" disabled={dateFrom === '' || dateTo === ''} onClick={applyRange}>Apply</button>
                  <button type="button" className="contact-submissions-page__clear-range" onClick={() => selectPreset('all')}>Clear dates</button>
                </div>
              </div>
            )}
            {filtered && (
              <div className="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--actions">
                <span className="contact-submissions-page__toolbar-spacer" aria-hidden="true">&nbsp;</span>
                <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit contact-submissions-page__clear-filters-btn" onClick={clearFilters}>
                  <span className="pcd-btn__label">Clear filters</span>
                </button>
              </div>
            )}
          </div>

          <p className="contact-submissions-page__summary" aria-live="polite">
            {total.toLocaleString('en-US')} {total === 1 ? 'submission' : 'submissions'}
            {debounced !== '' && <> matching “{debounced}”</>}
            {(enquiry !== 'all' || dateActive) && ' with active filters'}
          </p>

          {!loading && rows.length === 0 ? (
            <EmptyState
              icon={InboxIcon}
              title={filtered ? 'No submissions match your filters' : 'No contact submissions yet'}
              description={filtered ? 'Try adjusting your search or filters.' : 'New public contact enquiries will appear here.'}
            />
          ) : (
            rows.length > 0 && (
              <>
                <div className="contact-submissions-page__table-wrap">
                  <table className="contact-submissions-page__table">
                    <thead>
                      <tr>
                        <th>Contact</th>
                        <th>Enquiry</th>
                        <th>Subject</th>
                        <th><span className="sr-only">Actions</span></th>
                      </tr>
                    </thead>
                    <tbody>
                      {rows.map((row) => (
                        <tr key={row.id}>
                          <td data-label="Contact"><strong className="contact-submissions-page__contact-name">{row.name}</strong></td>
                          <td data-label="Enquiry"><span className={`contact-submissions-page__badge contact-submissions-page__badge--${row.enquiry_type_badge_variant}`}>{row.enquiry_type}</span></td>
                          <td data-label="Subject"><span className="contact-submissions-page__subject">{row.subject}</span></td>
                          <td className="contact-submissions-page__actions" data-label="Actions">
                            <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact" aria-label={`View details for ${row.name}`} onClick={() => view.mutate(row.id)}>
                              <span className="pcd-btn__label">View Details</span>
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {meta && meta.last_page > 1 && (
                  <div className="contact-submissions-page__pagination">
                    <SubmissionPagination page={meta.current_page} lastPage={meta.last_page} from={meta.from ?? 0} to={meta.to ?? 0} total={meta.total} onPage={setPage} />
                  </div>
                )}
              </>
            )
          )}
        </section>

        <FormModal
          title="Contact submission details"
          subtitle="Full information received through the public contact form."
          dialogId="contact-submission-details"
          open={open}
          locked={remove.isPending}
          onClose={closeDetails}
          overlayClass="tm-overlay--bounded"
          modalClass="tm-modal--bounded contact-submissions-page__details-modal"
        >
          {viewing && (
            <div className="contact-submissions-page__details">
              <div className="contact-submissions-page__details-body">
                <div className="contact-submissions-page__details-summary">
                  <div className="contact-submissions-page__details-summary-main">
                    <p className="contact-submissions-page__details-name">{viewing.name}</p>
                    <span className={`contact-submissions-page__badge contact-submissions-page__badge--${viewing.enquiry_type_badge_variant}`}>{viewing.enquiry_type}</span>
                  </div>
                  <p className="contact-submissions-page__details-submitted">
                    <span>Submitted</span>
                    <time dateTime={viewing.submitted_at}>{viewing.submitted_at}</time>
                  </p>
                </div>
                <section className="contact-submissions-page__details-section" aria-label="Contact information">
                  <h3 className="contact-submissions-page__details-section-title">Contact</h3>
                  <dl className="contact-submissions-page__details-grid">
                    <div className="contact-submissions-page__details-field"><dt>Email</dt><dd><a href={`mailto:${viewing.email}`}>{viewing.email}</a></dd></div>
                    <div className="contact-submissions-page__details-field"><dt>Phone</dt><dd>{viewing.phone}</dd></div>
                  </dl>
                </section>
                <section className="contact-submissions-page__details-section" aria-label="Enquiry">
                  <h3 className="contact-submissions-page__details-section-title">Enquiry</h3>
                  <dl className="contact-submissions-page__details-stack">
                    <div className="contact-submissions-page__details-field"><dt>Subject</dt><dd>{viewing.subject}</dd></div>
                    <div className="contact-submissions-page__details-field"><dt>Message</dt><dd className="contact-submissions-page__details-message">{viewing.message}</dd></div>
                  </dl>
                </section>
                <section className="contact-submissions-page__details-section contact-submissions-page__details-section--technical" aria-label="Technical details">
                  <h3 className="contact-submissions-page__details-section-title contact-submissions-page__details-section-title--technical">Technical details</h3>
                  <dl className="contact-submissions-page__details-grid contact-submissions-page__details-grid--metadata">
                    <div className="contact-submissions-page__details-field"><dt>IP address</dt><dd className="contact-submissions-page__details-mono">{viewing.ip_address}</dd></div>
                    <div className="contact-submissions-page__details-field contact-submissions-page__details-field--full"><dt>User agent</dt><dd className="contact-submissions-page__details-mono">{viewing.user_agent}</dd></div>
                  </dl>
                </section>
              </div>
              <div className="tm-footer contact-submissions-page__details-footer">
                <button
                  type="button"
                  className="tm-btn tm-btn--danger"
                  disabled={remove.isPending}
                  onClick={() => {
                    if (remove.isPending || !viewing) {
                      return;
                    }
                    if (!window.confirm('Delete this contact submission permanently?')) {
                      return;
                    }
                    remove.mutate(viewing.id);
                  }}
                >
                  <BusyButton busy={remove.isPending} idleLabel="Delete submission" busyLabel="Deleting…" />
                </button>
                <div className="contact-submissions-page__details-footer-actions">
                  <button type="button" className="tm-btn tm-btn--primary" disabled={remove.isPending} onClick={closeDetails}>Close</button>
                </div>
              </div>
            </div>
          )}
        </FormModal>
      </div>
    </PageFrame>
  );
}

function SubmissionPagination({
  page,
  lastPage,
  from,
  to,
  total,
  onPage,
}: {
  page: number;
  lastPage: number;
  from: number;
  to: number;
  total: number;
  onPage: (page: number) => void;
}) {
  const go = (next: number) => {
    onPage(next);
    document.querySelector('.contact-submissions-page')?.scrollIntoView();
  };
  const items = pageWindow(page, lastPage);

  return (
    <div>
      <nav role="navigation" aria-label="Pagination Navigation" className="flex items-center justify-between">
        <div className="flex justify-between flex-1 sm:hidden">
          <span>
            {page <= 1 ? (
              <span className="relative inline-flex items-center px-4 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default leading-5 rounded-md dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300">« Previous</span>
            ) : (
              <button type="button" className="relative inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 leading-5 rounded-md hover:text-gray-500 focus:outline-none focus:ring ring-blue-300 focus:border-blue-300 active:bg-gray-100 active:text-gray-700 transition ease-in-out duration-150 dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300" onClick={() => go(page - 1)}>« Previous</button>
            )}
          </span>
          <span>
            {page >= lastPage ? (
              <span className="relative inline-flex items-center px-4 py-2 ml-3 text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default leading-5 rounded-md dark:text-gray-600 dark:bg-gray-800 dark:border-gray-600">Next »</span>
            ) : (
              <button type="button" className="relative inline-flex items-center px-4 py-2 ml-3 text-sm font-medium text-gray-700 bg-white border border-gray-300 leading-5 rounded-md hover:text-gray-500 focus:outline-none focus:ring ring-blue-300 focus:border-blue-300 active:bg-gray-100 active:text-gray-700 transition ease-in-out duration-150 dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300" onClick={() => go(page + 1)}>Next »</button>
            )}
          </span>
        </div>
        <div className="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
          <div>
            <p className="text-sm text-gray-700 leading-5 dark:text-gray-400">
              <span>Showing</span> <span className="font-medium">{from}</span> <span>to</span> <span className="font-medium">{to}</span> <span>of</span> <span className="font-medium">{total}</span> <span>results</span>
            </p>
          </div>
          <div>
            <span className="relative z-0 inline-flex rounded-md shadow-sm">
              {page <= 1 ? (
                <span aria-disabled="true" aria-label="« Previous"><span className="relative inline-flex items-center px-2 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default rounded-l-md leading-5 dark:bg-gray-800 dark:border-gray-600" aria-hidden="true"><Chevron direction="left" /></span></span>
              ) : (
                <button type="button" className="relative inline-flex items-center px-2 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 rounded-l-md leading-5 hover:text-gray-400 focus:z-10 focus:outline-none focus:border-blue-300 focus:ring ring-blue-300 active:bg-gray-100 active:text-gray-500 transition ease-in-out duration-150 dark:bg-gray-800 dark:border-gray-600" aria-label="« Previous" onClick={() => go(page - 1)}><Chevron direction="left" /></button>
              )}
              {items.map((item, index) => (
                item === '…' ? (
                  <span key={`gap-${index}`} aria-disabled="true"><span className="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-gray-700 bg-white border border-gray-300 cursor-default leading-5 dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300">…</span></span>
                ) : item === page ? (
                  <span key={item} aria-current="page"><span className="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default leading-5 dark:bg-gray-800 dark:border-gray-600">{item}</span></span>
                ) : (
                  <button key={item} type="button" className="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-gray-700 bg-white border border-gray-300 leading-5 hover:text-gray-500 focus:z-10 focus:outline-none focus:border-blue-300 focus:ring ring-blue-300 active:bg-gray-100 active:text-gray-700 transition ease-in-out duration-150 dark:bg-gray-800 dark:border-gray-600 dark:text-gray-400" aria-label={`Go to page ${item}`} onClick={() => go(item)}>{item}</button>
                )
              ))}
              {page >= lastPage ? (
                <span aria-disabled="true" aria-label="Next »"><span className="relative inline-flex items-center px-2 py-2 -ml-px text-sm font-medium text-gray-500 bg-white border border-gray-300 cursor-default rounded-r-md leading-5 dark:bg-gray-800 dark:border-gray-600" aria-hidden="true"><Chevron direction="right" /></span></span>
              ) : (
                <button type="button" className="relative inline-flex items-center px-2 py-2 -ml-px text-sm font-medium text-gray-500 bg-white border border-gray-300 rounded-r-md leading-5 hover:text-gray-400 focus:z-10 focus:outline-none focus:border-blue-300 focus:ring ring-blue-300 active:bg-gray-100 active:text-gray-500 transition ease-in-out duration-150 dark:bg-gray-800 dark:border-gray-600" aria-label="Next »" onClick={() => go(page + 1)}><Chevron direction="right" /></button>
              )}
            </span>
          </div>
        </div>
      </nav>
    </div>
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
