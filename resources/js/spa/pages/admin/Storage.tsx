import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { FormModal } from '../../components/modal/FormModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';

type StorageRow = {
  id: string;
  name: string;
  initial: string;
  email: string | null;
  file_count: number;
  used_label: string;
  quota_label: string;
  used_percent: number;
  used_percent_label: string;
  status: 'normal' | 'warning' | 'full';
};

type StoragePayload = {
  data: {
    total_used_label: string;
    total_therapists: number;
    near_limit_count: number;
    at_limit_count: number;
    therapists: StorageRow[];
  };
  meta: { total: number; per_page: number; current_page: number; has_more: boolean };
};

const QUOTA_PRESETS: Array<[number, string]> = [[1024, '1 GB'], [2048, '2 GB'], [5120, '5 GB'], [10240, '10 GB'], [20480, '20 GB']];

/**
 * Storage overview. Markup matches storage.blade.php, including the page `<style>` block
 * and the closed adjust-quota modal. Adjust quota stays disabled.
 */
export function StoragePage() {
  const stylesReady = usePageStyles({
    page: ['css/filament/Admin/Pages/storage.css'],
    bundles: adminBundleStyles('StoragePage'),
  });
  usePageMeta({ title: 'Storage', breadcrumbs: [{ url: null, label: 'Storage' }] });

  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [page, setPage] = useState(1);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebounced(search.trim());
      setPage(1);
    }, 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const list = useQuery({
    queryKey: queryKeys.admin.storage(debounced, page),
    queryFn: async () => (await api.get<StoragePayload>('/admin/storage', { params: { search: debounced || undefined, page } })).data,
  });

  const data = list.data?.data;
  const rows = data?.therapists ?? [];
  const loading = !stylesReady || list.isPending;

  return (
    <PageFrame>
      <style>{STORAGE_PAGE_STYLE}</style>
      <div className="storage-page">
        <AdminPageHeader title="Storage" subtitle="Monitor file storage usage across all therapists." />

        <div className="strg-stat-grid grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 mb-7">
          <StatCard label="TOTAL USED" value={data?.total_used_label ?? '0 B'} meta={`Across ${data?.total_therapists ?? 0} therapists`} />
          <StatCard label="NEAR LIMIT" value={String(data?.near_limit_count ?? 0)} meta="Utilization above 80%" tone="text-amber-600 dark:text-amber-500" />
          <StatCard label="AT LIMIT" value={String(data?.at_limit_count ?? 0)} meta="Utilization above 95%" tone="text-red-600 dark:text-red-500" />
        </div>

        <div className="strg-filters" role="search" aria-label="Storage filters">
          <div className="strg-filters__field strg-filters__field--search">
            <label className="strg-filters__label" htmlFor="storage-search">Search</label>
            <input id="storage-search" type="search" className="strg-filters__input" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search by name, email, phone..." autoComplete="off" />
          </div>
          <div className="strg-filters__field strg-filters__field--actions">
            <span className="strg-filters__label strg-filters__label--spacer" aria-hidden="true">&nbsp;</span>
            <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setSearch(''); setDebounced(''); setPage(1); }}>
              <span className="pcd-btn__label">Clear filters</span>
            </button>
          </div>
        </div>

        <div className="tl-loading-section-anchor">
          <SectionOverlay show={loading} message="Loading storage…" />
          <TableOverlay show={!loading && list.isFetching} />

          <div className="strg-table-wrap rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900 overflow-hidden shadow-sm">
            {!loading && rows.length === 0 ? (
              <div className="py-12 text-center text-gray-400 dark:text-gray-500">
                <p className="text-sm font-medium text-gray-900 dark:text-white mb-1.5">No therapists found.</p>
                <p className="text-xs text-gray-500 dark:text-gray-400">Try adjusting your search.</p>
              </div>
            ) : (
              <table className="w-full border-collapse">
                <thead>
                  <tr className="bg-gray-50 dark:bg-white/5 border-b border-gray-200 dark:border-white/10">
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">THERAPIST</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">FILES</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">USED</th>
                    <th className="strg-col-quota px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">QUOTA</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 min-w-[160px]">USAGE</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">STATUS</th>
                    <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">ACTIONS</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100 dark:divide-white/5">
                  {rows.map((row) => (
                    <tr key={row.id} className="transition-colors hover:bg-gray-50/75 dark:hover:bg-white/[0.02]">
                      <td className="px-4 py-3.5">
                        <div className="flex items-center gap-2.5">
                          <Avatar initial={row.initial} />
                          <div>
                            <p className="text-sm font-semibold text-gray-900 dark:text-white">{row.name}</p>
                            <p className="text-xs text-gray-500 dark:text-gray-400">{row.email ?? '—'}</p>
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3.5 text-sm font-medium text-gray-700 dark:text-gray-300">{row.file_count.toLocaleString('en-US')}</td>
                      <td className="px-4 py-3.5 text-sm font-medium text-gray-700 dark:text-gray-300">{row.used_label}</td>
                      <td className="strg-col-quota px-4 py-3.5 text-sm text-gray-700 dark:text-gray-300">{row.quota_label}</td>
                      <td className="px-4 py-3.5 min-w-[160px]">
                        <Usage percentLabel={row.used_percent_label} status={row.status} percent={row.used_percent} />
                      </td>
                      <td className="px-4 py-3.5"><span className={`strg-badge ${row.status}`}>{row.status.toUpperCase()}</span></td>
                      <td className="px-4 py-3.5 text-right"><RowActions id={row.id} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>

          <div className="strg-cards-wrap">
            {rows.length === 0 && !loading ? (
              <div className="py-12 text-center text-gray-400 dark:text-gray-500">
                <p className="text-sm font-medium text-gray-900 dark:text-white">No therapists found.</p>
              </div>
            ) : rows.map((row) => (
              <div key={row.id} className="rounded-xl border border-gray-200 bg-white p-4 mb-3 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div className="flex items-center justify-between mb-3">
                  <div className="flex items-center gap-2.5">
                    <Avatar initial={row.initial} />
                    <div>
                      <p className="text-sm font-semibold text-gray-900 dark:text-white">{row.name}</p>
                      <p className="text-xs text-gray-500 dark:text-gray-400">{row.email ?? '—'}</p>
                    </div>
                  </div>
                  <span className={`strg-badge ${row.status}`}>{row.status.toUpperCase()}</span>
                </div>
                <div className="mb-3">
                  <div className="flex justify-between mb-1">
                    <span className="text-xs text-gray-700 dark:text-gray-300">{row.used_label} / {row.quota_label}</span>
                    <span className="text-xs font-semibold text-gray-900 dark:text-white">{row.used_percent_label}%</span>
                  </div>
                  <div className="strg-bar-track">
                    <div className={`strg-bar-fill ${row.status}`} style={{ width: `${Math.min(100, row.used_percent)}%` }} />
                  </div>
                </div>
                <div className="flex items-center justify-between">
                  <span className="text-xs text-gray-500 dark:text-gray-400">{row.file_count.toLocaleString('en-US')} files</span>
                  <RowActions id={row.id} />
                </div>
              </div>
            ))}
          </div>
          {list.data?.meta && (
            <PaginationFooter
              total={list.data.meta.total}
              perPage={list.data.meta.per_page}
              currentPage={list.data.meta.current_page}
              hasMore={list.data.meta.has_more}
              hasPrev={list.data.meta.current_page > 1}
              onNext={() => setPage((current) => current + 1)}
              onPrev={() => setPage((current) => Math.max(1, current - 1))}
              label="therapists"
              busy={list.isFetching}
            />
          )}
        </div>

        <FormModal
          title="Adjust storage quota"
          subtitle="Therapist: "
          dialogId="adjust-storage-quota"
          open={false}
          onClose={() => undefined}
          modalClass="tm-modal--narrow"
          teleport
        >
          <fieldset className="tm-form-body">
            <p className="tm-hint tm-hint--section">Current quota: <strong>0 MB</strong></p>
            <section className="tm-section">
              <p className="tm-section__title">Set to</p>
              <div className="tm-chip-row">
                {QUOTA_PRESETS.map(([mb, label]) => <button key={mb} type="button" className="tm-chip">{label}</button>)}
              </div>
            </section>
            <section className="tm-section">
              <p className="tm-section__title">Add to current</p>
              <div className="tm-chip-row">
                <button type="button" className="tm-chip tm-chip--success">+1 GB</button>
                <button type="button" className="tm-chip tm-chip--success">+2 GB</button>
                <button type="button" className="tm-chip tm-chip--success">+5 GB</button>
              </div>
            </section>
            <div className="tm-field tm-field--full">
              <label htmlFor="adjust-storage-quota-mb" className="tm-label">Custom value (MB)</label>
              <input id="adjust-storage-quota-mb" type="number" className="tm-input" defaultValue="" min={1024} max={102400} step={1024} placeholder="e.g. 5120" readOnly />
            </div>
          </fieldset>
          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel">Cancel</button>
            <button type="button" className="tm-btn tm-btn--primary"><BusyButton busy={false} idleLabel="Save" busyLabel="Saving…" /></button>
          </div>
        </FormModal>
      </div>
    </PageFrame>
  );
}

function StatCard({ label, value, meta, tone = 'text-gray-900 dark:text-white' }: { label: string; value: string; meta: string; tone?: string }) {
  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
      <p className="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-2">{label}</p>
      <p className={`text-2xl font-bold tracking-tight mb-1 ${tone}`}>{value}</p>
      <p className="text-xs text-gray-500 dark:text-gray-400">{meta}</p>
    </div>
  );
}

function Avatar({ initial }: { initial: string }) {
  return (
    <div className="size-9 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300 flex items-center justify-center text-xs font-semibold shrink-0">
      {initial}
    </div>
  );
}

function Usage({ percentLabel, status, percent }: { percentLabel: string; status: string; percent: number }) {
  return (
    <>
      <div className="flex items-center justify-between mb-0.5">
        <span className="text-xs font-semibold text-gray-900 dark:text-white">{percentLabel}%</span>
        <span className="text-[11px] text-gray-400 dark:text-gray-500">Utilized</span>
      </div>
      <div className="strg-bar-track">
        <div className={`strg-bar-fill ${status}`} style={{ width: `${Math.min(100, percent)}%` }} />
      </div>
    </>
  );
}

function RowActions({ id }: { id: string }) {
  return (
    <div className="flex items-center justify-end gap-2">
      <button type="button" disabled aria-disabled="true" title="Adjust quota is not available from this page yet" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact">
        <span className="pcd-btn__label">Adjust quota</span>
      </button>
      <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(id)}`} className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact">
        <span className="pcd-btn__label">View</span>
      </PanelLink>
    </div>
  );
}

const STORAGE_PAGE_STYLE = `
.strg-bar-track {
    width: 100%; height: 8px; background: #e5e7eb;
    border-radius: 99px; overflow: hidden; margin-top: 6px;
}
.strg-bar-fill { height: 100%; border-radius: 99px; transition: width 0.3s ease; }
.strg-bar-fill.normal  { background: #1a7abf; }
.strg-bar-fill.warning { background: #d97706; }
.strg-bar-fill.full    { background: #dc2626; }
.strg-badge {
    display: inline-block; padding: 2px 10px; border-radius: 99px;
    font-size: 11px; font-weight: 600; letter-spacing: 0.04em;
    text-transform: uppercase;
}
.strg-badge.normal  { background: #f0fdf4; color: #16a34a; }
.strg-badge.warning { background: #fffbeb; color: #d97706; }
.strg-badge.full    { background: #fef2f2; color: #dc2626; }
.dark .strg-bar-track { background: rgba(148, 163, 184, 0.2); }
.dark .strg-badge.normal  { background: rgba(22, 163, 74, 0.15); color: #4ade80; }
.dark .strg-badge.warning { background: rgba(217, 119, 6, 0.15); color: #fbbf24; }
.dark .strg-badge.full    { background: rgba(220, 38, 38, 0.15); color: #f87171; }
.strg-quota-input {
    width: 100%; padding: 8px 12px; border: 1px solid #d1d5db;
    border-radius: 8px; font-size: 14px; outline: none; box-sizing: border-box;
}
.strg-quota-input:focus {
    border-color: #1a7abf; box-shadow: 0 0 0 3px rgba(26,122,191,0.12);
}
@media (max-width: 1024px) {
    .strg-col-quota { display: none; }
}
@media (max-width: 640px) {
    .strg-table-wrap { display: none; }
    .strg-cards-wrap { display: block; }
    .strg-stat-grid  { grid-template-columns: repeat(2, 1fr); }
}
@media (min-width: 641px) {
    .strg-cards-wrap { display: none; }
}
`;
