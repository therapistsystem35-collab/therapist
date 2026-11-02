import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Field } from '../../components/form/Field';
import { FilterSelect } from '../../components/form/FilterSelect';
import { Input } from '../../components/form/Input';
import { SearchInput } from '../../components/form/SearchInput';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { Badge } from '../../components/ui/Badge';
import { Breadcrumb } from '../../components/ui/Breadcrumb';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { DataTable } from '../../components/ui/DataTable';
import { DescriptionList } from '../../components/ui/DescriptionList';
import { DetailHeader } from '../../components/ui/DetailHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { FileList } from '../../components/ui/FileList';
import { Stack } from '../../components/ui/layout';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { Pagination } from '../../components/ui/Pagination';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { ExerciseFormModal, type ExerciseFields } from './ExerciseForm';

type DocumentRow = { id: string; url: string; file_name: string; file_size: string; category: string; is_image: boolean; is_pdf: boolean };
type Details = {
  id: string;
  name: string;
  can_edit: boolean;
  can_delete: boolean;
  is_default: boolean;
  is_active: boolean;
  desc: string;
  video_url: string;
  equipment_needed: string;
  body_area_label: string | null;
  difficulty_label: string | null;
  target_muscle_label: string | null;
  instruction_steps: string[];
  documents: DocumentRow[];
  legacy: Partial<Record<'target_munscle' | 'body_area' | 'difficulety_klevel', string>>;
  catalog: { body_areas: { value: string; label: string }[]; target_muscles: { value: string; label: string }[]; difficulties: { value: string; label: string }[] };
  edit: ExerciseFields;
};
type UsageRow = {
  id: string;
  patient_name: string;
  date: string | null;
  injury_title: string | null;
  injury_body_area: string | null;
  sets: number | null;
  reps: number | null;
  weight_label: string;
  duration_label: string;
  notes: string | null;
};
type Usage = {
  rows: UsageRow[];
  pagination: { current_page: number; last_page: number; from: number; to: number; total: number };
  stats: { total: number };
  patient_filter_options: { id: string; label: string }[];
  injury_filter_options: { id: string; label: string }[];
};

const dash = '—';

export function ExerciseDetailsPage() {
  const [params] = useSearchParams();
  const id = params.get('exercise') ?? '';
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState(false);
  const [fields, setFields] = useState<ExerciseFields | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [deleting, setDeleting] = useState(false);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [file, setFile] = useState<File | null>(null);
  const [removeDoc, setRemoveDoc] = useState<DocumentRow | null>(null);
  const [preview, setPreview] = useState<DocumentRow | null>(null);
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [patientId, setPatientId] = useState('');
  const [injuryId, setInjuryId] = useState('');
  const [preset, setPreset] = useState('all');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [page, setPage] = useState(1);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search), 200);
    return () => window.clearTimeout(timer);
  }, [search]);

  const detail = useQuery({
    queryKey: queryKeys.physio.exercise(id),
    queryFn: async () => (await api.get<{ data: Details }>(`/physio/exercises/${encodeURIComponent(id)}`)).data.data,
    enabled: id !== '',
  });
  const usage = useQuery({
    queryKey: queryKeys.physio.exerciseUsage(id, page, debounced, patientId, injuryId, preset, from, to),
    queryFn: async () => (await api.get<{ data: Usage }>(`/physio/exercises/${encodeURIComponent(id)}/usage`, {
      params: { page, search: debounced, patient_id: patientId, injury_id: injuryId, date_preset: preset, date_from: from, date_to: to },
    })).data.data,
    enabled: id !== '',
  });
  const data = detail.data;
  usePageMeta({
    title: data?.name || 'Exercise',
    breadcrumbs: [
      { url: '/physio-dashboard/exercises', label: 'Exercises' },
      { url: null, label: data?.name || 'Exercise details' },
    ],
  });
  useEffect(() => {
    if (data) setFields(data.edit);
  }, [data]);

  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.physio.exercise(id) });
  const save = useMutation({
    mutationFn: async () => api.put(`/physio/exercises/${encodeURIComponent(id)}`, fields),
    onSuccess: (response) => {
      const name = (response.data as { data?: { name?: string } })?.data?.name ?? data?.name;
      toast({ title: `${name} was saved.`, status: 'success' });
      setEditing(false);
      setErrors({});
      refresh();
    },
    onError: (error) => {
      setErrors(axiosFieldErrors(error));
      toast({ title: axiosMessage(error), status: 'danger' });
    },
  });
  const remove = useMutation({
    mutationFn: async () => api.delete(`/physio/exercises/${encodeURIComponent(id)}`),
    onSuccess: (response) => {
      const name = (response.data as { data?: { name?: string } })?.data?.name ?? 'Exercise';
      toast({ title: `${name} was removed from your library.`, status: 'success' });
      void navigate('/physio-dashboard/exercises');
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });
  const upload = useMutation({
    mutationFn: async () => {
      const body = new FormData();
      if (file) body.append('file', file);
      return api.post(`/physio/exercises/${encodeURIComponent(id)}/documents`, body);
    },
    onSuccess: () => {
      setUploadOpen(false);
      setFile(null);
      toast({ title: 'Attachment uploaded', status: 'success' });
      refresh();
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });
  const dropDocument = useMutation({
    mutationFn: async (documentId: string) => api.delete(`/physio/exercises/${encodeURIComponent(id)}/documents/${encodeURIComponent(documentId)}`),
    onSuccess: () => {
      setRemoveDoc(null);
      refresh();
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });

  if (!id || detail.isError) {
    return (
      <Page>
        <PageHeader title="Exercise" />
        <EmptyState title="Exercise not found." />
      </Page>
    );
  }
  if (!data || !fields) return null;

  const filtersActive = debounced !== '' || patientId !== '' || injuryId !== '' || preset !== 'all';

  return (
    <Page>
      <Stack gap="6">
        <Breadcrumb
          truncate
          items={[
            { url: '/physio-dashboard/exercises', label: 'Exercises' },
            { url: null, label: data.name || 'Exercise details' },
          ]}
        />
        <DetailHeader
          title={data.name || dash}
          meta="Exercise library"
          badges={(
            <>
              {data.is_default ? <Badge>Default library</Badge> : null}
              {!data.is_default && !data.is_active ? <Badge tone="warning">Inactive</Badge> : null}
            </>
          )}
          actions={(
            <div className="flex flex-wrap items-center gap-2">
              {data.can_edit ? (
                <Button
                  variant="secondary"
                  type="button"
                  onClick={() => {
                    setErrors({});
                    setFields(data.edit);
                    setEditing(true);
                  }}
                >
                  Edit
                </Button>
              ) : null}
              {data.can_delete ? (
                <Button variant="danger" type="button" onClick={() => setDeleting(true)}>Delete</Button>
              ) : null}
            </div>
          )}
        />

        <Card title="Exercise overview" subtitle="Key attributes, purpose, and how to perform this movement.">
          <Stack gap="4">
            <DescriptionList
              columns={2}
              items={[
                { label: 'Body area', value: data.body_area_label || dash },
                { label: 'Difficulty', value: data.difficulty_label || dash },
                { label: 'Target muscle', value: data.target_muscle_label || dash },
                { label: 'Equipment', value: data.equipment_needed.trim() || dash },
              ]}
            />
            {data.video_url ? (
              <p>
                <a href={data.video_url} target="_blank" rel="noopener noreferrer">Watch exercise video</a>
              </p>
            ) : null}
            <div>
              <p>Description</p>
              {data.desc.trim() ? <p>{data.desc}</p> : <p>No description provided.</p>}
            </div>
            <div>
              <p>Exercise flow</p>
              {data.instruction_steps.length > 1 ? (
                <ol>
                  {data.instruction_steps.map((step, index) => (
                    <li key={`${index}-${step}`}>{step}</li>
                  ))}
                </ol>
              ) : data.instruction_steps.length === 1 ? (
                <p>{data.instruction_steps[0]}</p>
              ) : (
                <p>No instructions provided.</p>
              )}
            </div>
          </Stack>
        </Card>

        <Card
          title="Attachments"
          subtitle="Images, PDFs, and supporting documents (up to 5)."
          actions={data.can_edit ? (
            <Button variant="secondary" type="button" onClick={() => setUploadOpen(true)}>Upload attachment</Button>
          ) : undefined}
        >
          {data.documents.length === 0 ? (
            <EmptyState title="No attachments yet." size="compact" />
          ) : (
            <FileList
              files={data.documents.map((document) => ({
                id: document.id,
                name: document.file_name,
                meta: document.file_size ? `${document.category.toUpperCase()} · ${document.file_size}` : document.category.toUpperCase(),
                href: document.url,
                onRemove: data.can_edit ? () => setRemoveDoc(document) : undefined,
              }))}
            />
          )}
        </Card>

        <Card title="Session usage" subtitle="Workout session records for this exercise across your patients.">
          <Stack gap="4">
            <Toolbar
              search={(
                <SearchInput
                  value={search}
                  placeholder="Search patient or case name…"
                  onChange={(value) => {
                    setSearch(value);
                    setPage(1);
                  }}
                />
              )}
              filters={(
                <>
                  <FilterSelect
                    label="Patient"
                    value={patientId}
                    onChange={(value) => { setPatientId(value); setPage(1); }}
                    options={[
                      { value: '', label: 'All patients' },
                      ...(usage.data?.patient_filter_options.map((option) => ({ value: option.id, label: option.label })) ?? []),
                    ]}
                  />
                  <FilterSelect
                    label="Case"
                    value={injuryId}
                    onChange={(value) => { setInjuryId(value); setPage(1); }}
                    options={[
                      { value: '', label: 'All cases' },
                      ...(usage.data?.injury_filter_options.map((option) => ({ value: option.id, label: option.label })) ?? []),
                    ]}
                  />
                  <FilterSelect
                    label="Date"
                    value={preset}
                    onChange={(value) => { setPreset(value); setPage(1); }}
                    options={[
                      { value: 'all', label: 'All time' },
                      { value: '7d', label: 'Last 7 days' },
                      { value: '30d', label: 'Last 30 days' },
                      { value: '90d', label: 'Last 90 days' },
                      { value: 'custom', label: 'Custom range' },
                    ]}
                  />
                </>
              )}
              actions={filtersActive ? (
                <Button
                  variant="ghost"
                  type="button"
                  onClick={() => {
                    setSearch('');
                    setPatientId('');
                    setInjuryId('');
                    setPreset('all');
                    setFrom('');
                    setTo('');
                    setPage(1);
                  }}
                >
                  Reset filters
                </Button>
              ) : undefined}
            />
            {preset === 'custom' ? (
              <div className="flex flex-wrap items-center gap-3">
                <Field id="usage-from" label="From">
                  <Input id="usage-from" type="date" value={from} onChange={(event) => { setFrom(event.target.value); setPage(1); }} />
                </Field>
                <Field id="usage-to" label="To">
                  <Input id="usage-to" type="date" value={to} onChange={(event) => { setTo(event.target.value); setPage(1); }} />
                </Field>
              </div>
            ) : null}

            {!usage.isLoading && usage.data && usage.data.stats.total === 0 ? (
              <EmptyState
                size="compact"
                title={filtersActive ? 'No rows match the current filters.' : "This exercise is not used in any of your patients' workout sessions yet."}
              />
            ) : (
              <DataTable
                columns={[
                  { key: 'patient_name', header: 'Patient' },
                  { key: 'date', header: 'Session date', render: (row) => row.date || dash },
                  {
                    key: 'case',
                    header: 'Case',
                    render: (row) => [row.injury_title || dash, row.injury_body_area].filter(Boolean).join(' · '),
                  },
                  { key: 'sets', header: 'Sets', render: (row) => row.sets ?? dash },
                  { key: 'reps', header: 'Reps', render: (row) => row.reps ?? dash },
                  { key: 'weight_label', header: 'Weight' },
                  { key: 'duration_label', header: 'Duration' },
                  { key: 'notes', header: 'Notes', render: (row) => row.notes || dash },
                ]}
                rows={usage.data?.rows ?? []}
                loading={usage.isLoading}
                rowKey={(row) => row.id}
              />
            )}

            {(usage.data?.pagination.last_page ?? 1) > 1 ? (
              <Pagination
                page={page}
                lastPage={usage.data?.pagination.last_page ?? 1}
                onPage={setPage}
                total={usage.data?.pagination.total}
                perPage={Math.max(1, (usage.data?.pagination.to ?? 1) - (usage.data?.pagination.from ?? 1) + 1)}
                label="sessions"
                showSummary
              />
            ) : null}
          </Stack>
        </Card>
      </Stack>

      <ExerciseFormModal
        idPrefix="physio-details-edit"
        fields={fields}
        onChange={setFields}
        options={data.catalog}
        legacy={data.legacy}
        errors={errors}
        busy={save.isPending}
        title="Edit exercise"
        subtitle="Update this exercise."
        dialogId="physio-exercise-details-edit"
        open={editing}
        onClose={() => setEditing(false)}
        submitLabel="Save changes"
        busyLabel="Saving…"
        onSubmit={() => save.mutate()}
      />
      <ConfirmModal
        title="Delete exercise?"
        subtitle={`Remove ${data.name} from your library.`}
        dialogId="physio-delete-exercise"
        open={deleting}
        locked={remove.isPending}
        onClose={() => setDeleting(false)}
        onConfirm={() => remove.mutate()}
        confirmLabel="Delete exercise"
        busy={remove.isPending}
        busyLabel="Deleting…"
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <p>This cannot be undone. Exercises already used in a session stay on those sessions and cannot be deleted.</p>
      </ConfirmModal>
      <FormModal
        title="Upload attachment"
        subtitle="PDF, JPEG, PNG, or WebP up to 20 MB."
        dialogId="physio-upload-exercise-document"
        open={uploadOpen}
        locked={upload.isPending}
        onClose={() => {
          if (!upload.isPending) setUploadOpen(false);
        }}
        submitLabel="Upload"
        busyLabel="Uploading…"
        busy={upload.isPending}
        onSubmit={() => {
          if (!upload.isPending && file) upload.mutate();
        }}
      >
        <Field id="physio-upload-file" label="File" required>
          <Input
            id="physio-upload-file"
            type="file"
            required
            accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
            onChange={(event) => setFile(event.target.files?.[0] ?? null)}
          />
        </Field>
      </FormModal>
      <ConfirmModal
        title="Remove attachment?"
        subtitle={removeDoc?.file_name ?? ''}
        dialogId="physio-delete-exercise-document"
        open={removeDoc !== null}
        locked={dropDocument.isPending}
        onClose={() => setRemoveDoc(null)}
        onConfirm={() => removeDoc && dropDocument.mutate(removeDoc.id)}
        confirmLabel="Remove"
        busy={dropDocument.isPending}
        busyLabel="Removing…"
        confirmDisabled={dropDocument.isPending}
        variant="danger"
      />
      <FormModal title={preview?.file_name ?? 'Attachment'} dialogId="physio-exercise-attachment" open={preview !== null} onClose={() => setPreview(null)}>
        {preview?.is_image ? <img src={preview.url} alt={preview.file_name} /> : <a href={preview?.url} target="_blank" rel="noopener noreferrer">{preview?.file_name}</a>}
      </FormModal>
    </Page>
  );
}
