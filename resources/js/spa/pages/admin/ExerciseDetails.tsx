import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { HeartIcon, MagnifyingGlassIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { ExerciseForm, type ExerciseFields, type ExerciseOptions } from './ExerciseForm';

type DocumentRow = { id: string; url: string | null; file_name: string; file_size: string; category: string; is_image: boolean };
type Detail = {
  id: string;
  name: string;
  is_active: boolean;
  is_default: boolean;
  can_delete: boolean;
  body_area: string;
  difficulety_klevel: string;
  target_munscle: string;
  equipment_needed: string;
  desc: string;
  instructions: string;
  video_url: string;
  created_at: string | null;
  updated_at: string | null;
  documents_count: number;
  documents: DocumentRow[];
  edit: ExerciseFields;
  options: ExerciseOptions;
};
type Usage = {
  rows: Array<{ therapist_name: string; date: string | null }>;
  pagination: { current_page: number; last_page: number; from: number; to: number; total: number; capped: boolean };
  stats: { total: number; unique_sessions: number; unique_patients: number };
  therapist_filter_options: Array<{ id: string; label: string }>;
};

export function ExerciseDetailsPage() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const id = params.get('exercise') ?? '';
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [search, setSearch] = useState('');
  const [therapist, setTherapist] = useState('');
  const [page, setPage] = useState(1);

  usePageStyles({
    page: [
      'css/filament/Admin/Pages/exercises.css',
      'css/filament/Admin/Pages/subscription-plans.css',
      'css/filament/Admin/Pages/plan-details.css',
      'css/filament/Admin/Pages/admin-exercise-details.css',
    ],
    bundles: adminBundleStyles('ExerciseDetails'),
  });

  const detail = useQuery({
    queryKey: queryKeys.admin.exercise(id),
    enabled: id !== '',
    queryFn: async () => (await api.get<{ data: Detail }>(`/admin/exercises/${encodeURIComponent(id)}`)).data.data,
  });
  const usage = useQuery({
    queryKey: queryKeys.admin.exerciseUsage(id, page, search, therapist),
    enabled: id !== '',
    queryFn: async () => (await api.get<{ data: Usage }>(`/admin/exercises/${encodeURIComponent(id)}/usage`, { params: { page, search, therapist_id: therapist } })).data.data,
  });
  const row = detail.data;
  usePageMeta({
    title: row?.name || 'Exercise details',
    breadcrumbs: [{ url: '/admin-dashboard/exercises', label: 'Exercises' }, { url: null, label: row?.name || 'Exercise' }],
  });

  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.admin.exercise(id) });
  const remove = useMutation({
    mutationFn: async () => api.delete(`/admin/exercises/${encodeURIComponent(id)}`),
    onSuccess: () => { toast({ title: 'Exercise deleted', status: 'success' }); navigate('/admin-dashboard/exercises'); },
    onError: (error) => toast({ title: messageOf(error) || 'Cannot delete exercise', status: 'danger' }),
  });
  const removeDocument = useMutation({
    mutationFn: async (documentId: string) => api.delete(`/admin/exercises/${encodeURIComponent(id)}/documents/${encodeURIComponent(documentId)}`),
    onSuccess: () => { toast({ title: 'Attachment deleted', status: 'success' }); refresh(); },
    onError: (error) => toast({ title: messageOf(error) || 'Could not delete the attachment', status: 'danger' }),
  });

  if (id === '') return <PageFrame><p>Exercise not found.</p></PageFrame>;
  const filteredUsage = search !== '' || therapist !== '';

  return (
    <PageFrame>
      <div className="admin-exercise-details">
        <AdminPageHeader
          title={row ? `${row.name} - react` : 'Exercise - react'}
          subtitle="Review classification, library status, and session usage for this exercise."
          meta={row && (
            <>
              <span className={`admin-exercise-details__badge ${row.is_active ? 'admin-exercise-details__badge--success' : 'admin-exercise-details__badge--muted'}`}>{row.is_active ? 'Active' : 'Inactive'}</span>
              <span className={`admin-exercise-details__badge ${row.is_default ? 'admin-exercise-details__badge--neutral' : 'admin-exercise-details__badge--outline'}`}>{row.is_default ? 'Default library' : 'Custom'}</span>
            </>
          )}
          actions={row && (
            <div className="plan-details-page__header-actions admin-page-actions">
              <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" onClick={() => setEditing(true)}><Icon name="pencil" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Edit</span></button>
              <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit" disabled={!row.can_delete} title={row.can_delete ? 'Delete this exercise' : 'Cannot delete: this exercise is used in one or more workout sessions'} onClick={() => row.can_delete && setDeleting(true)}><Icon name="trash" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Delete</span></button>
            </div>
          )}
        />

        {row && (
          <>
            <div className="admin-exercise-details__grid">
              <section className="admin-exercise-details__card">
                <h3 className="admin-exercise-details__card-title">Classification</h3>
                <dl className="admin-exercise-details__dl">
                  <Item label="Body area" value={row.body_area || '—'} />
                  <Item label="Difficulty" value={row.difficulety_klevel || '—'} />
                  <Item label="Target muscle" value={row.target_munscle || '—'} />
                  <Item label="Equipment" value={row.equipment_needed || '—'} />
                </dl>
              </section>
              <section className="admin-exercise-details__card">
                <h3 className="admin-exercise-details__card-title">Library status</h3>
                <dl className="admin-exercise-details__dl">
                  <Item label="Status" value={row.is_active ? 'Active — available for assignment' : 'Inactive — hidden from active use'} />
                  <Item label="Library type" value={row.is_default ? 'Default (built-in stock entry)' : 'Custom entry'} />
                  <Item label="Attachments" value={String(row.documents_count)} />
                </dl>
              </section>
              <section className="admin-exercise-details__card admin-exercise-details__card--wide"><h3 className="admin-exercise-details__card-title">Description</h3><p className="admin-exercise-details__body">{row.desc || '—'}</p></section>
              <section className="admin-exercise-details__card admin-exercise-details__card--full"><h3 className="admin-exercise-details__card-title">Instructions</h3><p className="admin-exercise-details__body admin-exercise-details__body--pre">{row.instructions || '—'}</p></section>
              <section className="admin-exercise-details__card admin-exercise-details__card--full">
                <h3 className="admin-exercise-details__card-title">Video</h3>
                {row.video_url ? <a href={row.video_url} target="_blank" rel="noopener noreferrer" className="text-primary-600 hover:underline">{row.video_url}</a> : <p className="admin-exercise-details__body">—</p>}
              </section>
              <section className="admin-exercise-details__card admin-exercise-details__card--full">
                <h3 className="admin-exercise-details__card-title">Audit</h3>
                <dl className="admin-exercise-details__dl admin-exercise-details__dl--inline">
                  <Item label="Created" value={formatStamp(row.created_at)} />
                  <Item label="Last updated" value={formatStamp(row.updated_at)} />
                </dl>
              </section>
            </div>

            <section className="admin-exercise-details__card admin-exercise-details__card--full">
              <div className="admin-exercise-details__sessions-head">
                <div>
                  <h3 className="admin-exercise-details__card-title">Attachments</h3>
                  <p className="admin-exercise-details__sessions-intro">Images, PDFs, and documents. Maximum 5 per exercise.</p>
                </div>
                {row.documents.length < 5 && <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue" onClick={() => setUploading(true)}>Upload attachment</button>}
              </div>
              {row.documents.length === 0 ? <p className="admin-exercise-details__body">No attachments yet.</p> : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                  {row.documents.map((document) => (
                    <article key={document.id} className="rounded-xl border border-gray-200 p-4">
                      {document.is_image && document.url && <img src={document.url} alt={document.file_name} className="mb-3 h-36 w-full rounded-lg object-cover" />}
                      {document.url ? <a href={document.url} target="_blank" rel="noopener noreferrer" className="font-medium text-primary-600 hover:underline">{document.file_name}</a> : <p>{document.file_name}</p>}
                      <p className="text-sm text-gray-500">{document.category.toUpperCase()}{document.file_size ? ` · ${document.file_size}` : ''}</p>
                      <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-red mt-3" disabled={removeDocument.isPending} onClick={() => { if (window.confirm('Delete this attachment?')) removeDocument.mutate(document.id); }}>Delete</button>
                    </article>
                  ))}
                </div>
              )}
            </section>

            <section className="admin-exercise-details__card admin-exercise-details__card--full admin-exercise-details__sessions-section" aria-label="Session exercise usage">
              <h3 className="admin-exercise-details__card-title">Session usage</h3>
              <p className="admin-exercise-details__sessions-intro">Workout sessions where this exercise is assigned. Results load in pages of up to 50 rows.</p>
              <section className="exercises-page__stats admin-exercise-details__usage-stats" aria-label="Session usage statistics">
                <article className="exercises-page__stat-card"><p className="exercises-page__stat-label">Matching records</p><p className="exercises-page__stat-value">{usage.data?.stats.total ?? 0}</p></article>
                <article className="exercises-page__stat-card"><p className="exercises-page__stat-label">Unique sessions</p><p className="exercises-page__stat-value">{usage.data?.stats.unique_sessions ?? 0}</p><p className="exercises-page__stat-meta">Across {usage.data?.stats.unique_patients ?? 0} patient accounts</p></article>
              </section>
              <div className="exercises-page__filters admin-exercise-details__usage-filters">
                <input type="search" className="exercises-page__filter-input" placeholder="Search patient or therapist name…" value={search} onChange={(event) => { setSearch(event.target.value); setPage(1); }} />
                <select className="exercises-page__filter-select" value={therapist} onChange={(event) => { setTherapist(event.target.value); setPage(1); }}>
                  <option value="">All therapists</option>
                  {(usage.data?.therapist_filter_options ?? []).map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}
                </select>
              </div>
              <div className="admin-exercise-details__usage-table-area tl-loading-section-anchor tl-loading-section-anchor--min">
                <SectionOverlay show={usage.isFetching} message="Loading session usage…" />
                {!usage.isFetching && (usage.data?.rows.length ?? 0) === 0 && (
                  <EmptyState size="compact" icon={filteredUsage ? MagnifyingGlassIcon : HeartIcon} title={filteredUsage ? 'No rows match the current filters' : 'No session usage yet'} description={filteredUsage ? 'Try adjusting or clearing your filters.' : 'This exercise is not assigned to any workout session yet.'} />
                )}
                {(usage.data?.rows.length ?? 0) > 0 && (
                  <div className="admin-exercise-details__table-wrap">
                    <table className="admin-exercise-details__table">
                      <thead><tr><th>Therapist</th><th>Date</th></tr></thead>
                      <tbody>{usage.data?.rows.map((item, index) => <tr key={`${item.therapist_name}-${item.date}-${index}`}><td>{item.therapist_name}</td><td>{item.date || '—'}</td></tr>)}</tbody>
                    </table>
                  </div>
                )}
                {(usage.data?.pagination.last_page ?? 1) > 1 && (
                  <section className="admin-exercise-details__pagination">
                    <p className="admin-exercise-details__pagination-info">Showing {usage.data?.pagination.from}–{usage.data?.pagination.to} of {usage.data?.pagination.total}</p>
                    <button type="button" className="admin-exercise-details__page-btn" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>Previous</button>
                    <button type="button" className="admin-exercise-details__page-btn" disabled={page >= (usage.data?.pagination.last_page ?? 1)} onClick={() => setPage((current) => current + 1)}>Next</button>
                  </section>
                )}
              </div>
            </section>

            {editing && <EditModal row={row} onClose={() => setEditing(false)} onSaved={refresh} />}
            <UploadModal open={uploading} exerciseId={id} onClose={() => setUploading(false)} onSaved={refresh} />
          </>
        )}
        <ConfirmModal title="Delete exercise?" dialogId="delete-exercise" open={deleting} locked={remove.isPending} onClose={() => setDeleting(false)} footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setDeleting(false)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => remove.mutate()}><BusyButton busy={remove.isPending} idleLabel="Delete" busyLabel="Deleting…" /></button>
          </>
        }>
          <p className="tm-confirm-text">Delete <strong className="tm-confirm-name">{row?.name}</strong> and its attachments?</p>
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}

function EditModal({ row, onClose, onSaved }: { row: Detail; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(row.edit);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/exercises/${encodeURIComponent(row.id)}`, fields),
    onSuccess: () => { toast({ title: 'Exercise updated successfully', status: 'success' }); onClose(); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error)),
  });
  return (
    <FormModal title="Edit exercise" dialogId="edit-exercise-details" open locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; save.mutate(); }}>
        <ExerciseForm idPrefix="details-edit" fields={fields} options={row.options} errors={errors} mode="edit" onChange={setFields} />
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}>Save changes</button>
        </div>
      </form>
    </FormModal>
  );
}

function UploadModal({ open, exerciseId, onClose, onSaved }: { open: boolean; exerciseId: string; onClose: () => void; onSaved: () => void }) {
  const [file, setFile] = useState<File | null>(null);
  const upload = useMutation({
    mutationFn: async () => {
      const body = new FormData();
      body.append('file', file as File);
      return api.post(`/admin/exercises/${encodeURIComponent(exerciseId)}/documents`, body);
    },
    onSuccess: () => { toast({ title: 'Attachment uploaded successfully', status: 'success' }); setFile(null); onClose(); onSaved(); },
    onError: (error) => toast({ title: 'Upload failed', body: messageOf(error), status: 'danger' }),
  });
  return (
    <FormModal title="Upload attachment" subtitle="Add a PDF, JPEG, PNG, or WebP file." dialogId="admin-upload-exercise-document" open={open} locked={upload.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity() || !file) return; upload.mutate(); }}>
        <label className="tm-label" htmlFor="admin-exercise-document-file">File</label>
        <input id="admin-exercise-document-file" type="file" required className="tm-input tm-input--file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
        <p className="tm-hint">PDF, JPEG, PNG, or WebP. Maximum 20 MB.</p>
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={upload.isPending}><BusyButton busy={upload.isPending} idleLabel="Upload" busyLabel="Uploading…" /></button>
        </div>
      </form>
    </FormModal>
  );
}

function Item({ label, value }: { label: string; value: string }) {
  return <div className="admin-exercise-details__row"><dt>{label}</dt><dd>{value}</dd></div>;
}

function formatStamp(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
}

function messageOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? '');
}

function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) return {};
  const bag = error.response.data?.errors;
  if (!bag || typeof bag !== 'object') return {};
  const out: Record<string, string> = {};
  for (const [key, messages] of Object.entries(bag as Record<string, string[]>)) {
    if (typeof messages[0] === 'string') out[key] = messages[0];
  }
  return out;
}
