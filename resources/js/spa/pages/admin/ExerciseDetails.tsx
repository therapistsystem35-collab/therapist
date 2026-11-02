import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { HeartIcon, MagnifyingGlassIcon, PencilSquareIcon, TrashIcon } from '../../components/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '../../components/form/Field';
import { FilterSelect } from '../../components/form/FilterSelect';
import { Input } from '../../components/form/Input';
import { SearchInput } from '../../components/form/SearchInput';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { DataTable, type DataTableColumn } from '../../components/ui/DataTable';
import { DescriptionList } from '../../components/ui/DescriptionList';
import { DetailHeader } from '../../components/ui/DetailHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { FileList } from '../../components/ui/FileList';
import { Page } from '../../components/ui/Page';
import { StatCard, StatGrid } from '../../components/ui/StatCard';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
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
type UsageRow = { therapist_name: string; date: string | null };
type Usage = {
  rows: UsageRow[];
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
    onError: (error) => toast({ title: axiosMessage(error) || 'Cannot delete exercise', status: 'danger' }),
  });
  const removeDocument = useMutation({
    mutationFn: async (documentId: string) => api.delete(`/admin/exercises/${encodeURIComponent(id)}/documents/${encodeURIComponent(documentId)}`),
    onSuccess: () => { toast({ title: 'Attachment deleted', status: 'success' }); refresh(); },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not delete the attachment', status: 'danger' }),
  });

  if (id === '') return <Page><p>Exercise not found.</p></Page>;
  const filteredUsage = search !== '' || therapist !== '';

  const usageColumns: DataTableColumn<UsageRow>[] = [
    { key: 'therapist', header: 'Therapist', render: (item) => item.therapist_name },
    { key: 'date', header: 'Date', render: (item) => item.date || '—' },
  ];

  return (
    <Page>
      <DetailHeader
        title={row?.name ?? 'Exercise'}
        meta="Review classification, library status, and session usage for this exercise."
        badges={row ? (
          <>
            <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? 'Active' : 'Inactive'}</Badge>
            <Badge tone="neutral">{row.is_default ? 'Default library' : 'Custom'}</Badge>
          </>
        ) : null}
        actions={row ? (
          <span className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="secondary" icon={<PencilSquareIcon className="size-4 shrink-0" />} onClick={() => setEditing(true)}>Edit</Button>
            <Button type="button" variant="danger" icon={<TrashIcon className="size-4 shrink-0" />} disabled={!row.can_delete} title={row.can_delete ? 'Delete this exercise' : 'Cannot delete: this exercise is used in one or more workout sessions'} onClick={() => row.can_delete && setDeleting(true)}>Delete</Button>
          </span>
        ) : null}
      />

      {row ? (
        <div className="flex flex-col gap-4">
          <div className="grid gap-4 md:grid-cols-2">
            <Card title="Classification">
              <DescriptionList
                items={[
                  { label: 'Body area', value: row.body_area || '—' },
                  { label: 'Difficulty', value: row.difficulety_klevel || '—' },
                  { label: 'Target muscle', value: row.target_munscle || '—' },
                  { label: 'Equipment', value: row.equipment_needed || '—' },
                ]}
              />
            </Card>
            <Card title="Library status">
              <DescriptionList
                items={[
                  { label: 'Status', value: row.is_active ? 'Active — available for assignment' : 'Inactive — hidden from active use' },
                  { label: 'Library type', value: row.is_default ? 'Default (built-in stock entry)' : 'Custom entry' },
                  { label: 'Attachments', value: String(row.documents_count) },
                ]}
              />
            </Card>
          </div>

          <Card title="Description"><p>{row.desc || '—'}</p></Card>
          <Card title="Instructions"><pre>{row.instructions || '—'}</pre></Card>
          <Card title="Video">
            {row.video_url ? <a href={row.video_url} target="_blank" rel="noopener noreferrer">{row.video_url}</a> : <p>—</p>}
          </Card>
          <Card title="Audit">
            <DescriptionList
              columns={2}
              items={[
                { label: 'Created', value: formatStamp(row.created_at) },
                { label: 'Last updated', value: formatStamp(row.updated_at) },
              ]}
            />
          </Card>

          <Card
            title="Attachments"
            subtitle="Images, PDFs, and documents. Maximum 5 per exercise."
            actions={row.documents.length < 5 ? <Button type="button" variant="secondary" onClick={() => setUploading(true)}>Upload attachment</Button> : undefined}
          >
            {row.documents.length === 0 ? (
              <p>No attachments yet.</p>
            ) : (
              <FileList
                files={row.documents.map((document) => ({
                  id: document.id,
                  name: document.file_name,
                  meta: `${document.category.toUpperCase()}${document.file_size ? ` · ${document.file_size}` : ''}`,
                  href: document.url ?? undefined,
                  onRemove: () => {
                    if (window.confirm('Delete this attachment?')) removeDocument.mutate(document.id);
                  },
                }))}
              />
            )}
          </Card>

          <Card title="Session usage" subtitle="Workout sessions where this exercise is assigned. Results load in pages of up to 50 rows.">
            <div className="flex flex-col gap-3">
              <StatGrid>
                <StatCard label="Matching records" value={usage.data?.stats.total ?? 0} />
                <StatCard label="Unique sessions" value={usage.data?.stats.unique_sessions ?? 0} delta={`Across ${usage.data?.stats.unique_patients ?? 0} patient accounts`} />
              </StatGrid>
              <Toolbar
                search={<SearchInput value={search} placeholder="Search patient or therapist name…" onChange={(value) => { setSearch(value); setPage(1); }} />}
                filters={
                  <FilterSelect
                    label="Therapist"
                    value={therapist}
                    options={[{ value: '', label: 'All therapists' }, ...(usage.data?.therapist_filter_options ?? []).map((option) => ({ value: option.id, label: option.label }))]}
                    onChange={(value) => { setTherapist(value); setPage(1); }}
                  />
                }
              />
              <div className="flex flex-col gap-3">
                <SectionOverlay show={usage.isFetching} message="Loading session usage…" />
                <DataTable
                  columns={usageColumns}
                  rows={usage.data?.rows ?? []}
                  rowKey={(item, index) => `${item.therapist_name}-${item.date}-${index}`}
                  empty={
                    !usage.isFetching ? (
                      <EmptyState icon={filteredUsage ? MagnifyingGlassIcon : HeartIcon} title={filteredUsage ? 'No rows match the current filters' : 'No session usage yet'} description={filteredUsage ? 'Try adjusting or clearing your filters.' : 'This exercise is not assigned to any workout session yet.'} />
                    ) : null
                  }
                />
                {(usage.data?.pagination.last_page ?? 1) > 1 ? (
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p>Showing {usage.data?.pagination.from}–{usage.data?.pagination.to} of {usage.data?.pagination.total}</p>
                    <span className="flex items-center gap-2">
                      <Button type="button" variant="secondary" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>Previous</Button>
                      <Button type="button" variant="secondary" disabled={page >= (usage.data?.pagination.last_page ?? 1)} onClick={() => setPage((current) => current + 1)}>Next</Button>
                    </span>
                  </div>
                ) : null}
              </div>
            </div>
          </Card>

          {editing ? <EditModal row={row} onClose={() => setEditing(false)} onSaved={refresh} /> : null}
          <UploadModal open={uploading} exerciseId={id} onClose={() => setUploading(false)} onSaved={refresh} />
        </div>
      ) : null}

      <ConfirmModal title="Delete exercise?" dialogId="delete-movement" open={deleting} locked={remove.isPending} onClose={() => setDeleting(false)} onConfirm={() => remove.mutate()} confirmLabel="Delete" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending} variant="alert">
        <p>Delete <strong>{row?.name}</strong> and its attachments?</p>
      </ConfirmModal>
    </Page>
  );
}

function EditModal({ row, onClose, onSaved }: { row: Detail; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(row.edit);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/exercises/${encodeURIComponent(row.id)}`, fields),
    onSuccess: () => { toast({ title: 'Exercise updated successfully', status: 'success' }); onClose(); onSaved(); },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  return (
    <FormModal title="Edit exercise" dialogId="edit-movement-details" open locked={save.isPending} busy={save.isPending} submitLabel="Save changes" onClose={onClose} onSubmit={() => save.mutate()}>
      <ExerciseForm idPrefix="details-edit" fields={fields} options={row.options} errors={errors} mode="edit" onChange={setFields} />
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
    onError: (error) => toast({ title: 'Upload failed', body: axiosMessage(error), status: 'danger' }),
  });
  return (
    <FormModal title="Upload attachment" subtitle="Add a PDF, JPEG, PNG, or WebP file." dialogId="upload-movement-document" open={open} locked={upload.isPending} busy={upload.isPending} busyLabel="Uploading…" submitLabel="Upload" onClose={onClose} onSubmit={() => { if (file) upload.mutate(); }}>
      <Field id="movement-document-file" label="File" required hint="PDF, JPEG, PNG, or WebP. Maximum 20 MB.">
        <Input id="movement-document-file" type="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
      </Field>
    </FormModal>
  );
}

function formatStamp(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
}
