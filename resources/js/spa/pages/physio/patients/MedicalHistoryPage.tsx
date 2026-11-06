import { ErrorState } from '@/components/common/ErrorState';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DatePicker } from '@/components/common/DatePicker';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { DownloadIcon, Icon, PencilIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { toast } from '../../../lib/toast/toast';
import { t } from '@/lib/i18n/t';
import { PatientRecordNav } from './PatientRecordNav';
import { SleepPatternCard } from './SleepPatternCard';

type Named = { id: string; name: string; since: string | null; since_label: string | null; notes: string | null };
type Rehab = { id: string; condition: string; treatment_type: string | null; duration: string | null; clinic: string | null; notes: string | null };
type Surgery = { id: string; name: string; date: string | null; date_label: string | null; hospital: string | null; surgeon: string | null; notes: string | null };
type Medication = { id: string; name: string; dosage: string | null; frequency: string | null; start_date: string | null; end_date: string | null; start_label: string | null; end_label: string | null };
type DocumentRow = { id: string; file_name: string; stem: string; category: string | null; file_type: string | null; size: string; date: string | null };

type HistoryPayload = {
  name: string;
  sleep_pattern: string | null;
  categories: string[];
  chronic: Named[];
  allergies: Named[];
  rehab: Rehab[];
  surgical: Surgery[];
  medications: Medication[];
  documents: DocumentRow[];
};

type Tab = 'chronic' | 'allergy' | 'rehab' | 'surgical' | 'medications' | 'documents';

/**
 * One column of a record table and one control of its form. `store` / `edit` are the request
 * field names for create / update; the 422 errors come back under the same names.
 */
type RecordField<Row> = {
  key: string;
  label: string;
  kind: 'text' | 'date' | 'textarea';
  store: string;
  edit: string;
  required?: boolean;
  value: (row: Row) => string | null;
  shown: (row: Row) => string | null;
};

type RecordConfig<Row> = {
  tab: Tab;
  path: string;
  addLabel: string;
  empty: string;
  emptyHint?: string;
  name: (row: Row) => string;
  fields: RecordField<Row>[];
};

const tr = (key: string, replace?: Record<string, string>) => t(`physio.patients_medical_history_page.${key}`, replace);

function namedFields(prefix: 'chronic' | 'allergy', nameLabel: string, nameStore: string, nameEdit: string): RecordField<Named>[] {
  return [
    { key: 'name', label: nameLabel, kind: 'text', store: nameStore, edit: nameEdit, required: true, value: (row) => row.name, shown: (row) => row.name },
    { key: 'since', label: tr('since'), kind: 'date', store: `form_${prefix}_since`, edit: `editForm_${prefix}_since`, value: (row) => row.since, shown: (row) => row.since_label },
    { key: 'notes', label: tr('notes'), kind: 'textarea', store: `form_${prefix}_notes`, edit: `editForm_${prefix}_notes`, value: (row) => row.notes, shown: (row) => row.notes },
  ];
}

function chronicConfig(): RecordConfig<Named> {
  return {
    tab: 'chronic',
    path: 'chronic',
    addLabel: tr('add_condition'),
    empty: tr('no_chronic_conditions_yet'),
    name: (row) => row.name,
    fields: namedFields('chronic', tr('condition_name'), 'form_chronic_disease', 'editForm_chronic_disease'),
  };
}

function allergyConfig(): RecordConfig<Named> {
  return {
    tab: 'allergy',
    path: 'allergy',
    addLabel: tr('add_allergy'),
    empty: tr('no_allergies_yet'),
    name: (row) => row.name,
    fields: namedFields('allergy', tr('allergy'), 'form_allergies', 'editForm_allergies'),
  };
}

function rehabConfig(): RecordConfig<Rehab> {
  return {
    tab: 'rehab',
    path: 'rehab',
    addLabel: tr('add_rehab_record'),
    empty: tr('no_rehab_records_yet'),
    name: (row) => row.condition,
    fields: [
      { key: 'condition', label: tr('condition'), kind: 'text', store: 'form_condition', edit: 'editForm_condition', required: true, value: (row) => row.condition, shown: (row) => row.condition },
      { key: 'treatment', label: tr('treatment_type'), kind: 'text', store: 'form_treatment_type', edit: 'editForm_treatment_type', value: (row) => row.treatment_type, shown: (row) => row.treatment_type },
      { key: 'duration', label: tr('duration'), kind: 'text', store: 'form_duration', edit: 'editForm_duration', value: (row) => row.duration, shown: (row) => row.duration },
      { key: 'clinic', label: tr('clinic_facility'), kind: 'text', store: 'form_clinic', edit: 'editForm_clinic', value: (row) => row.clinic, shown: (row) => row.clinic },
      { key: 'notes', label: tr('notes'), kind: 'textarea', store: 'form_rehab_notes', edit: 'editForm_rehab_notes', value: (row) => row.notes, shown: (row) => row.notes },
    ],
  };
}

function surgicalConfig(): RecordConfig<Surgery> {
  return {
    tab: 'surgical',
    path: 'surgical',
    addLabel: tr('add_surgery'),
    empty: tr('no_surgical_records_yet'),
    name: (row) => row.name,
    fields: [
      { key: 'name', label: tr('surgery'), kind: 'text', store: 'form_surgery_name', edit: 'editForm_surgery_name', required: true, value: (row) => row.name, shown: (row) => row.name },
      { key: 'date', label: tr('date'), kind: 'date', store: 'form_surgery_date', edit: 'editForm_surgery_date', value: (row) => row.date, shown: (row) => row.date_label },
      { key: 'hospital', label: tr('hospital'), kind: 'text', store: 'form_hospital', edit: 'editForm_hospital', value: (row) => row.hospital, shown: (row) => row.hospital },
      { key: 'surgeon', label: tr('surgeon'), kind: 'text', store: 'form_surgeon', edit: 'editForm_surgeon', value: (row) => row.surgeon, shown: (row) => row.surgeon },
      { key: 'notes', label: tr('notes'), kind: 'textarea', store: 'form_surgical_notes', edit: 'editForm_surgical_notes', value: (row) => row.notes, shown: (row) => row.notes },
    ],
  };
}

function medicationConfig(): RecordConfig<Medication> {
  return {
    tab: 'medications',
    path: 'medications',
    addLabel: tr('add_medication'),
    empty: tr('no_medications_yet'),
    emptyHint: tr('chronic_medication_records_will_appear_here'),
    name: (row) => row.name,
    fields: [
      { key: 'name', label: tr('chronic_medication'), kind: 'text', store: 'medForm_name', edit: 'medEditForm_name', required: true, value: (row) => row.name, shown: (row) => row.name },
      { key: 'dosage', label: tr('dosage'), kind: 'text', store: 'medForm_dosage', edit: 'medEditForm_dosage', value: (row) => row.dosage, shown: (row) => row.dosage },
      { key: 'frequency', label: tr('frequency'), kind: 'text', store: 'medForm_frequency', edit: 'medEditForm_frequency', value: (row) => row.frequency, shown: (row) => row.frequency },
      { key: 'start', label: tr('start'), kind: 'date', store: 'medForm_start_date', edit: 'medEditForm_start_date', value: (row) => row.start_date, shown: (row) => row.start_label },
      { key: 'end', label: tr('end'), kind: 'date', store: 'medForm_end_date', edit: 'medEditForm_end_date', value: (row) => row.end_date, shown: (row) => row.end_label },
    ],
  };
}

function saveFailed(error: unknown, setErrors: (errors: Record<string, string>) => void) {
  const fieldErrors = axiosFieldErrors(error);
  setErrors(fieldErrors);
  if (Object.keys(fieldErrors).length === 0) {
    toast({ title: axiosMessage(error) || tr('could_not_save'), status: 'danger' });
  }
}

export function MedicalHistoryPage() {
  const [params] = useSearchParams();
  const patientId = params.get('patient_id') ?? '';
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<Tab>('chronic');
  const history = useQuery({
    queryKey: queryKeys.physio.medicalHistory(patientId),
    queryFn: async () => (await api.get<HistoryPayload>(`/physio/patients/${encodeURIComponent(patientId)}/medical-history`)).data,
    enabled: patientId !== '',
  });
  const data = history.data;
  usePageMeta({
    title: tr('health_profile'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_medical_history_page.patients') },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: data?.name || t('physio.patients_medical_history_page.patient') },
      { url: null, label: tr('health_profile') },
    ],
  });
  const refresh = () => queryClient.invalidateQueries({ queryKey: queryKeys.physio.medicalHistory(patientId) });

  if (patientId === '') {
    return <EmptyState title={tr('choose_a_patient')} />;
  }

  const loading = history.isPending;
  const tabs: { id: Tab; label: string }[] = [
    { id: 'chronic', label: tr('chronic_conditions') },
    { id: 'allergy', label: tr('allergies') },
    { id: 'rehab', label: tr('rehabilitation') },
    { id: 'surgical', label: tr('surgical_history') },
    { id: 'medications', label: tr('chronic_medication') },
    { id: 'documents', label: tr('documents') },
  ];

  return (
    <Page>
      <Stack gap="6">
        <PatientRecordNav patientId={patientId} current="history" />
        <PageHeader title={tr('health_profile')} subtitle={data?.name || tr('medical_history')} />
        {data ? <SleepPatternCard key={data.sleep_pattern ?? ''} patientId={patientId} saved={data.sleep_pattern} /> : null}
        {history.isError && data === undefined ? (
          <ErrorState onRetry={() => void history.refetch()} retrying={history.isFetching} />
        ) : (
        <Tabs tabs={tabs} value={tab} onChange={(id) => setTab(id as Tab)} label={tr('medical_history_sections')}>
          {tab === 'chronic' && <RecordSection config={chronicConfig()} rows={data?.chronic ?? []} loading={loading} patientId={patientId} onSaved={refresh} />}
          {tab === 'allergy' && <RecordSection config={allergyConfig()} rows={data?.allergies ?? []} loading={loading} patientId={patientId} onSaved={refresh} />}
          {tab === 'rehab' && <RecordSection config={rehabConfig()} rows={data?.rehab ?? []} loading={loading} patientId={patientId} onSaved={refresh} />}
          {tab === 'surgical' && <RecordSection config={surgicalConfig()} rows={data?.surgical ?? []} loading={loading} patientId={patientId} onSaved={refresh} />}
          {tab === 'medications' && <RecordSection config={medicationConfig()} rows={data?.medications ?? []} loading={loading} patientId={patientId} onSaved={refresh} />}
          {tab === 'documents' && <DocumentsSection rows={data?.documents ?? []} categories={data?.categories ?? []} loading={loading} patientId={patientId} onSaved={refresh} />}
        </Tabs>
        )}
      </Stack>
    </Page>
  );
}

function RecordSection<Row extends { id: string }>({
  config,
  rows,
  loading,
  patientId,
  onSaved,
}: {
  config: RecordConfig<Row>;
  rows: Row[];
  loading: boolean;
  patientId: string;
  onSaved: () => void;
}) {
  const [editing, setEditing] = useState<Row | 'new' | null>(null);
  const [initial, setInitial] = useState<Record<string, string>>({});
  const [form, setForm] = useState<Record<string, string>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [deleting, setDeleting] = useState<Row | null>(null);
  const base = `/physio/patients/${encodeURIComponent(patientId)}/medical-history/${config.path}`;
  const creating = editing === 'new';

  function openForm(row: Row | 'new') {
    const values = Object.fromEntries(config.fields.map((field) => [field.key, row === 'new' ? '' : (field.value(row) ?? '')]));
    setEditing(row);
    setInitial(values);
    setForm(values);
    setErrors({});
  }

  const save = useMutation({
    mutationFn: async () => {
      const body = Object.fromEntries(config.fields.map((field) => [creating ? field.store : field.edit, form[field.key] ?? '']));

      return editing === null || editing === 'new' ? api.post(base, body) : api.put(`${base}/${encodeURIComponent(editing.id)}`, body);
    },
    onSuccess: () => {
      setEditing(null);
      onSaved();
    },
    onError: (error) => saveFailed(error, setErrors),
  });
  const remove = useMutation({
    mutationFn: async (row: Row) => api.delete(`${base}/${encodeURIComponent(row.id)}`),
    onSuccess: () => {
      setDeleting(null);
      onSaved();
    },
  });

  const columns: DataTableColumn<Row>[] = [
    ...config.fields.map((field): DataTableColumn<Row> => ({
      key: field.key,
      header: field.label,
      render: (row) => field.shown(row) || '—',
      hideBelow: field.kind === 'textarea' ? 'lg' : undefined,
    })),
    {
      key: 'actions',
      header: <span className="sr-only">{tr('actions')}</span>,
      align: 'end',
      render: (row) => (
        <Cluster>
          <Button variant="ghost" size="sm" iconOnly type="button" icon={<Icon icon={PencilIcon} size="md" />} onClick={() => openForm(row)}>
            {tr('edit_label', { name: config.name(row) })}
          </Button>
          <Button variant="danger" size="sm" iconOnly type="button" icon={<Icon icon={Trash2Icon} size="md" />} onClick={() => setDeleting(row)}>
            {tr('delete_label', { name: config.name(row) })}
          </Button>
        </Cluster>
      ),
    },
  ];

  return (
    <Stack gap="4">
      <Toolbar
        actions={
          <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} size="sm" />} onClick={() => openForm('new')}>
            {config.addLabel}
          </Button>
        }
      />
      <DataTable
        columns={columns}
        rows={rows}
        loading={loading}
        rowKey={(row) => row.id}
        empty={<EmptyState title={config.empty} description={config.emptyHint} size="compact" />}
      />

      <FormModal
        title={creating ? config.addLabel : tr('edit_record')}
        dialogId={`history-${config.path}-form`}
        open={editing !== null}
        onClose={() => setEditing(null)}
        busy={save.isPending}
        submitLabel={tr('save')}
        busyLabel={tr('saving')}
        onSubmit={() => save.mutate()}
        dirty={config.fields.some((field) => (form[field.key] ?? '') !== (initial[field.key] ?? ''))}
        size="wide"
      >
        <Grid>
          {config.fields.map((field) => {
            const id = `history-${config.path}-${field.key}`;
            const value = form[field.key] ?? '';
            const update = (next: string) => setForm((current) => ({ ...current, [field.key]: next }));

            return (
              <Field key={field.key} id={id} label={field.label} required={field.required} error={errors[creating ? field.store : field.edit]} full={field.kind === 'textarea'}>
                {field.kind === 'date' ? (
                  <DatePicker id={id} value={value} onChange={update} />
                ) : field.kind === 'textarea' ? (
                  <Textarea id={id} rows={3} value={value} onChange={(event) => update(event.target.value)} />
                ) : (
                  <Input id={id} value={value} onChange={(event) => update(event.target.value)} />
                )}
              </Field>
            );
          })}
        </Grid>
      </FormModal>

      <ConfirmModal
        title={tr('delete_record')}
        dialogId={`history-${config.path}-delete`}
        open={deleting !== null}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting !== null) {
            remove.mutate(deleting);
          }
        }}
        confirmLabel={tr('delete')}
        busy={remove.isPending}
        busyLabel={tr('deleting')}
        variant="danger"
      >
        <Text>{tr('delete_record_body', { name: deleting ? config.name(deleting) : '' })}</Text>
      </ConfirmModal>
    </Stack>
  );
}

function DocumentsSection({
  rows,
  categories,
  loading,
  patientId,
  onSaved,
}: {
  rows: DocumentRow[];
  categories: string[];
  loading: boolean;
  patientId: string;
  onSaved: () => void;
}) {
  const [uploading, setUploading] = useState(false);
  const [file, setFile] = useState<File | null>(null);
  const [category, setCategory] = useState('');
  const [editing, setEditing] = useState<DocumentRow | null>(null);
  const [stem, setStem] = useState('');
  const [editCategory, setEditCategory] = useState('');
  const [deleting, setDeleting] = useState<DocumentRow | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const base = `/physio/patients/${encodeURIComponent(patientId)}/medical-history/documents`;

  const upload = useMutation({
    mutationFn: async () => {
      const body = new FormData();
      if (file) {
        body.append('uploadFile', file);
      }
      if (category) {
        body.append('uploadCategory', category);
      }

      return api.post(base, body);
    },
    onSuccess: () => {
      setUploading(false);
      onSaved();
    },
    onError: (error) => saveFailed(error, setErrors),
  });
  const save = useMutation({
    mutationFn: async () => api.put(`${base}/${encodeURIComponent(editing?.id ?? '')}`, { editFileName: stem, editCategory }),
    onSuccess: () => {
      setEditing(null);
      onSaved();
    },
    onError: (error) => saveFailed(error, setErrors),
  });
  const remove = useMutation({
    mutationFn: async (row: DocumentRow) => api.delete(`${base}/${encodeURIComponent(row.id)}`),
    onSuccess: () => {
      setDeleting(null);
      onSaved();
    },
  });
  const download = useMutation({
    mutationFn: async (row: DocumentRow) => (await api.get<{ url: string }>(`${base}/${encodeURIComponent(row.id)}/url`)).data.url,
    onSuccess: (url) => {
      window.open(url, '_blank', 'noopener');
    },
    onError: () => toast({ title: tr('could_not_open_document'), status: 'danger' }),
  });

  function openUpload() {
    setFile(null);
    setCategory('');
    setErrors({});
    setUploading(true);
  }

  function openEdit(row: DocumentRow) {
    setStem(row.stem);
    setEditCategory(row.category ?? '');
    setErrors({});
    setEditing(row);
  }

  const categoryOptions = categories.map((item) => <option key={item} value={item}>{item}</option>);

  const columns: DataTableColumn<DocumentRow>[] = [
    { key: 'file_name', header: tr('file') },
    { key: 'category', header: tr('category'), render: (row) => row.category ?? '—' },
    { key: 'file_type', header: tr('type'), render: (row) => row.file_type ?? '—', hideBelow: 'lg' },
    { key: 'size', header: tr('size'), hideBelow: 'lg' },
    { key: 'date', header: tr('date'), render: (row) => row.date ?? '—' },
    {
      key: 'actions',
      header: <span className="sr-only">{tr('actions')}</span>,
      align: 'end',
      render: (row) => (
        <Cluster>
          <Button
            variant="ghost"
            size="sm"
            iconOnly
            type="button"
            icon={<Icon icon={DownloadIcon} size="md" />}
            busy={download.isPending && download.variables?.id === row.id}
            onClick={() => download.mutate(row)}
          >
            {tr('download_label', { name: row.file_name })}
          </Button>
          <Button variant="ghost" size="sm" iconOnly type="button" icon={<Icon icon={PencilIcon} size="md" />} onClick={() => openEdit(row)}>
            {tr('edit_label', { name: row.file_name })}
          </Button>
          <Button variant="danger" size="sm" iconOnly type="button" icon={<Icon icon={Trash2Icon} size="md" />} onClick={() => setDeleting(row)}>
            {tr('delete_label', { name: row.file_name })}
          </Button>
        </Cluster>
      ),
    },
  ];

  return (
    <Stack gap="4">
      <Toolbar
        actions={
          <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} size="sm" />} onClick={openUpload}>
            {tr('upload_document')}
          </Button>
        }
      />
      <DataTable
        columns={columns}
        rows={rows}
        loading={loading}
        rowKey={(row) => row.id}
        empty={<EmptyState title={tr('no_documents_uploaded_yet')} size="compact" />}
      />

      <FormModal
        title={tr('upload_document')}
        dialogId="history-documents-upload"
        open={uploading}
        onClose={() => setUploading(false)}
        busy={upload.isPending}
        submitLabel={tr('upload_2')}
        busyLabel={tr('uploading')}
        onSubmit={() => upload.mutate()}
        dirty={file !== null || category !== ''}
      >
        <Field id="history-upload-file" label={tr('file')} required error={errors.uploadFile}>
          <Input id="history-upload-file" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
        </Field>
        <Field id="history-upload-category" label={tr('category')} error={errors.uploadCategory}>
          <Select id="history-upload-category" value={category} onChange={(event) => setCategory(event.target.value)}>
            <option value="">—</option>
            {categoryOptions}
          </Select>
        </Field>
      </FormModal>

      <FormModal
        title={tr('edit_document')}
        dialogId="history-documents-edit"
        open={editing !== null}
        onClose={() => setEditing(null)}
        busy={save.isPending}
        submitLabel={tr('save')}
        busyLabel={tr('saving')}
        onSubmit={() => save.mutate()}
      >
        <Field id="history-document-name" label={tr('file_name')} required error={errors.editFileName}>
          <Input id="history-document-name" value={stem} onChange={(event) => setStem(event.target.value)} />
        </Field>
        <Field id="history-document-category" label={tr('category')} error={errors.editCategory}>
          <Select id="history-document-category" value={editCategory} onChange={(event) => setEditCategory(event.target.value)}>
            <option value="">—</option>
            {categoryOptions}
          </Select>
        </Field>
      </FormModal>

      <ConfirmModal
        title={tr('delete_document')}
        dialogId="history-documents-delete"
        open={deleting !== null}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting !== null) {
            remove.mutate(deleting);
          }
        }}
        confirmLabel={tr('delete')}
        busy={remove.isPending}
        busyLabel={tr('deleting')}
        variant="danger"
      >
        <Text>{tr('delete_record_body', { name: deleting?.file_name ?? '' })}</Text>
      </ConfirmModal>
    </Stack>
  );
}
