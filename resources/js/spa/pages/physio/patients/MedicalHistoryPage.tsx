import { ErrorState } from '@/components/common/ErrorState';
import { useState } from 'react';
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
import { FileField } from '@/components/common/FileField';
import { RowActions } from '@/components/common/RowActions';
import { Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import {
  useDeleteHealthDocument,
  useDeleteHistoryRecord,
  useHealthDocumentUrl,
  useMedicalHistory,
  useSaveHistoryRecord,
  useUpdateHealthDocument,
  useUploadHealthDocument,
  type HealthDocumentRow,
  type HistoryMedication,
  type HistoryNamed,
  type HistoryRehab,
  type HistorySection,
  type HistorySurgery,
} from '../../../lib/api/physio/patientRecord';
import { useFormModal } from '../../../lib/hooks/useFormModal';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { PatientRecordNav } from './PatientRecordNav';
import { SleepPatternCard } from './SleepPatternCard';

type Named = HistoryNamed;
type Rehab = HistoryRehab;
type Surgery = HistorySurgery;
type Medication = HistoryMedication;
type DocumentRow = HealthDocumentRow;

type Tab = 'chronic' | 'allergy' | 'rehab' | 'surgical' | 'medications' | 'documents';

/**
 * One column of a record table and one control of its form. `store` / `edit` are the request
 * field names for create / update; the 422 errors come back under the same names.
 */
type RecordField<Row> = {
  key: string;
  label: string;
  kind: 'text' | 'date' | 'textarea';
  /** Example or format hint; dates have none. */
  placeholder?: string;
  store: string;
  edit: string;
  required?: boolean;
  value: (row: Row) => string | null;
  shown: (row: Row) => string | null;
};

type RecordConfig<Row> = {
  tab: Tab;
  path: HistorySection;
  addLabel: string;
  empty: string;
  emptyHint?: string;
  name: (row: Row) => string;
  fields: RecordField<Row>[];
};

const tr = (key: string, replace?: Record<string, string>) => t(`physio.patients_medical_history_page.${key}`, replace);

function namedFields(prefix: 'chronic' | 'allergy', nameLabel: string, namePlaceholder: string, nameStore: string, nameEdit: string): RecordField<Named>[] {
  return [
    { key: 'name', label: nameLabel, kind: 'text', placeholder: namePlaceholder, store: nameStore, edit: nameEdit, required: true, value: (row) => row.name, shown: (row) => row.name },
    { key: 'since', label: tr('since'), kind: 'date', store: `form_${prefix}_since`, edit: `editForm_${prefix}_since`, value: (row) => row.since, shown: (row) => row.since_label },
    { key: 'notes', label: tr('notes'), kind: 'textarea', placeholder: tr('record_notes_placeholder'), store: `form_${prefix}_notes`, edit: `editForm_${prefix}_notes`, value: (row) => row.notes, shown: (row) => row.notes },
  ];
}

function chronicConfig(): RecordConfig<Named> {
  return {
    tab: 'chronic',
    path: 'chronic',
    addLabel: tr('add_condition'),
    empty: tr('no_chronic_conditions_yet'),
    name: (row) => row.name,
    fields: namedFields('chronic', tr('condition_name'), tr('condition_name_placeholder'), 'form_chronic_disease', 'editForm_chronic_disease'),
  };
}

function allergyConfig(): RecordConfig<Named> {
  return {
    tab: 'allergy',
    path: 'allergy',
    addLabel: tr('add_allergy'),
    empty: tr('no_allergies_yet'),
    name: (row) => row.name,
    fields: namedFields('allergy', tr('allergy'), tr('allergy_placeholder'), 'form_allergies', 'editForm_allergies'),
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
      { key: 'condition', label: tr('condition'), kind: 'text', placeholder: tr('rehab_condition_placeholder'), store: 'form_condition', edit: 'editForm_condition', required: true, value: (row) => row.condition, shown: (row) => row.condition },
      { key: 'treatment', label: tr('treatment_type'), kind: 'text', placeholder: tr('treatment_type_placeholder'), store: 'form_treatment_type', edit: 'editForm_treatment_type', value: (row) => row.treatment_type, shown: (row) => row.treatment_type },
      { key: 'duration', label: tr('duration'), kind: 'text', placeholder: tr('duration_placeholder'), store: 'form_duration', edit: 'editForm_duration', value: (row) => row.duration, shown: (row) => row.duration },
      { key: 'clinic', label: tr('clinic_facility'), kind: 'text', placeholder: tr('clinic_placeholder'), store: 'form_clinic', edit: 'editForm_clinic', value: (row) => row.clinic, shown: (row) => row.clinic },
      { key: 'notes', label: tr('notes'), kind: 'textarea', placeholder: tr('record_notes_placeholder'), store: 'form_rehab_notes', edit: 'editForm_rehab_notes', value: (row) => row.notes, shown: (row) => row.notes },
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
      { key: 'name', label: tr('surgery'), kind: 'text', placeholder: tr('surgery_placeholder'), store: 'form_surgery_name', edit: 'editForm_surgery_name', required: true, value: (row) => row.name, shown: (row) => row.name },
      { key: 'date', label: tr('date'), kind: 'date', store: 'form_surgery_date', edit: 'editForm_surgery_date', value: (row) => row.date, shown: (row) => row.date_label },
      { key: 'hospital', label: tr('hospital'), kind: 'text', placeholder: tr('hospital_placeholder'), store: 'form_hospital', edit: 'editForm_hospital', value: (row) => row.hospital, shown: (row) => row.hospital },
      { key: 'surgeon', label: tr('surgeon'), kind: 'text', placeholder: tr('surgeon_placeholder'), store: 'form_surgeon', edit: 'editForm_surgeon', value: (row) => row.surgeon, shown: (row) => row.surgeon },
      { key: 'notes', label: tr('notes'), kind: 'textarea', placeholder: tr('record_notes_placeholder'), store: 'form_surgical_notes', edit: 'editForm_surgical_notes', value: (row) => row.notes, shown: (row) => row.notes },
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
      { key: 'name', label: tr('chronic_medication'), kind: 'text', placeholder: tr('medication_placeholder'), store: 'medForm_name', edit: 'medEditForm_name', required: true, value: (row) => row.name, shown: (row) => row.name },
      { key: 'dosage', label: tr('dosage'), kind: 'text', placeholder: tr('dosage_placeholder'), store: 'medForm_dosage', edit: 'medEditForm_dosage', value: (row) => row.dosage, shown: (row) => row.dosage },
      { key: 'frequency', label: tr('frequency'), kind: 'text', placeholder: tr('frequency_placeholder'), store: 'medForm_frequency', edit: 'medEditForm_frequency', value: (row) => row.frequency, shown: (row) => row.frequency },
      { key: 'start', label: tr('start'), kind: 'date', store: 'medForm_start_date', edit: 'medEditForm_start_date', value: (row) => row.start_date, shown: (row) => row.start_label },
      { key: 'end', label: tr('end'), kind: 'date', store: 'medForm_end_date', edit: 'medEditForm_end_date', value: (row) => row.end_date, shown: (row) => row.end_label },
    ],
  };
}

export function MedicalHistoryPage() {
  const [params] = useSearchParams();
  const patientId = params.get('patient_id') ?? '';
  const [tab, setTab] = useState<Tab>('chronic');
  const history = useMedicalHistory(patientId);
  const data = history.data;
  usePageMeta({
    title: tr('health_profile'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_medical_history_page.patients') },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: data?.name || t('physio.patients_medical_history_page.patient') },
      { url: null, label: tr('health_profile') },
    ],
  });
  if (patientId === '') {
    return <Page><EmptyState title={tr('choose_a_patient')} /></Page>;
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
          {tab === 'chronic' && <RecordSection config={chronicConfig()} rows={data?.chronic ?? []} loading={loading} patientId={patientId} />}
          {tab === 'allergy' && <RecordSection config={allergyConfig()} rows={data?.allergies ?? []} loading={loading} patientId={patientId} />}
          {tab === 'rehab' && <RecordSection config={rehabConfig()} rows={data?.rehab ?? []} loading={loading} patientId={patientId} />}
          {tab === 'surgical' && <RecordSection config={surgicalConfig()} rows={data?.surgical ?? []} loading={loading} patientId={patientId} />}
          {tab === 'medications' && <RecordSection config={medicationConfig()} rows={data?.medications ?? []} loading={loading} patientId={patientId} />}
          {tab === 'documents' && <DocumentsSection rows={data?.documents ?? []} categories={data?.categories ?? []} loading={loading} patientId={patientId} />}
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
}: {
  config: RecordConfig<Row>;
  rows: Row[];
  loading: boolean;
  patientId: string;
}) {
  const [initial, setInitial] = useState<Record<string, string>>({});
  const [deleting, setDeleting] = useState<Row | null>(null);
  const form = useFormModal<Record<string, string>, { section: HistorySection; id: string | null; fields: Record<string, string> }, unknown, Row>(useSaveHistoryRecord(patientId), {
    empty: () => ({}),
    variables: (fields, row) => ({
      section: config.path,
      id: row?.id ?? null,
      fields: Object.fromEntries(config.fields.map((field) => [row === null ? field.store : field.edit, fields[field.key] ?? ''])),
    }),
  });
  const remove = useDeleteHistoryRecord(patientId);
  const creating = form.target === null;

  function openForm(row: Row | null) {
    const values = Object.fromEntries(config.fields.map((field) => [field.key, row === null ? '' : (field.value(row) ?? '')]));
    setInitial(values);
    form.openWith(values, row ?? undefined);
  }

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
        <RowActions
          label={config.name(row)}
          primary={{ label: tr('edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => openForm(row) }}
          items={[{ label: tr('delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setDeleting(row) }]}
        />
      ),
    },
  ];

  return (
    <Stack gap="4">
      <Toolbar
        actions={
          <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} size="sm" />} onClick={() => openForm(null)}>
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
        submitLabel={tr('save')}
        busyLabel={tr('saving')}
        dirty={config.fields.some((field) => (form.fields[field.key] ?? '') !== (initial[field.key] ?? ''))}
        size="lg"
        {...form.modal}
      >
        <Grid>
          {config.fields.map((field) => {
            const id = `history-${config.path}-${field.key}`;
            const value = form.fields[field.key] ?? '';
            const update = (next: string) => form.set({ [field.key]: next });

            return (
              <Field key={field.key} id={id} label={field.label} required={field.required} error={form.errors[creating ? field.store : field.edit]} full={field.kind === 'textarea'}>
                {field.kind === 'date' ? (
                  <DatePicker id={id} value={value} onChange={update} />
                ) : field.kind === 'textarea' ? (
                  <Textarea id={id} rows={6} placeholder={field.placeholder} value={value} onChange={(event) => update(event.target.value)} />
                ) : (
                  <Input id={id} placeholder={field.placeholder} value={value} onChange={(event) => update(event.target.value)} />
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
            remove.mutate({ section: config.path, id: deleting.id }, { onSuccess: () => setDeleting(null) });
          }
        }}
        confirmLabel={tr('delete')}
        locked={remove.isPending}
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
}: {
  rows: DocumentRow[];
  categories: string[];
  loading: boolean;
  patientId: string;
}) {
  const [deleting, setDeleting] = useState<DocumentRow | null>(null);
  const upload = useFormModal(useUploadHealthDocument(patientId), {
    empty: () => ({ file: null as File | null, category: '' }),
    variables: (fields) => fields,
  });
  const edit = useFormModal<{ editFileName: string; editCategory: string }, { id: string; editFileName: string; editCategory: string }, unknown, DocumentRow>(useUpdateHealthDocument(patientId), {
    empty: () => ({ editFileName: '', editCategory: '' }),
    variables: (fields, row) => ({ id: row?.id ?? '', ...fields }),
  });
  const remove = useDeleteHealthDocument(patientId);
  const download = useHealthDocumentUrl(patientId);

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
        <RowActions
          label={row.file_name}
          primary={{
            label: tr('download'),
            icon: <Icon icon={DownloadIcon} />,
            disabled: download.isPending && download.variables === row.id,
            onSelect: () => download.mutate(row.id, { onSuccess: (url) => window.open(url, '_blank', 'noopener') }),
          }}
          items={[
            { label: tr('edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => edit.openWith({ editFileName: row.stem, editCategory: row.category ?? '' }, row) },
            { label: tr('delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setDeleting(row) },
          ]}
        />
      ),
    },
  ];

  return (
    <Stack gap="4">
      <Toolbar
        actions={
          <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} size="sm" />} onClick={() => upload.openWith()}>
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
        submitLabel={tr('upload_2')}
        busyLabel={tr('uploading')}
        dirty={upload.fields.file !== null || upload.fields.category !== ''}
        size="lg"
        {...upload.modal}
      >
        <Field id="history-upload-file" label={tr('file')} required error={upload.errors.uploadFile}>
          <FileField id="history-upload-file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(files) => upload.set({ file: files[0] ?? null })} />
        </Field>
        <Field id="history-upload-category" label={tr('category')} error={upload.errors.uploadCategory}>
          <Select id="history-upload-category" value={upload.fields.category} onChange={(event) => upload.set({ category: event.target.value })}>
            <option value="">—</option>
            {categoryOptions}
          </Select>
        </Field>
      </FormModal>

      <FormModal
        title={tr('edit_document')}
        dialogId="history-documents-edit"
        submitLabel={tr('save')}
        busyLabel={tr('saving')}
        size="lg"
        {...edit.modal}
      >
        <Field id="history-document-name" label={tr('file_name')} required error={edit.errors.editFileName}>
          <Input id="history-document-name" placeholder={tr('file_name_placeholder')} value={edit.fields.editFileName} onChange={(event) => edit.set({ editFileName: event.target.value })} />
        </Field>
        <Field id="history-document-category" label={tr('category')} error={edit.errors.editCategory}>
          <Select id="history-document-category" value={edit.fields.editCategory} onChange={(event) => edit.set({ editCategory: event.target.value })}>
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
            remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) });
          }
        }}
        confirmLabel={tr('delete')}
        locked={remove.isPending}
        busy={remove.isPending}
        busyLabel={tr('deleting')}
        variant="danger"
      >
        <Text>{tr('delete_record_body', { name: deleting?.file_name ?? '' })}</Text>
      </ConfirmModal>
    </Stack>
  );
}
