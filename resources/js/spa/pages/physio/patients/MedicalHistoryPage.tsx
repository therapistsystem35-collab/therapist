import { ErrorState } from '@/components/common/ErrorState';
import { useEffect, useState, type ReactNode } from 'react';
import { useBlocker, useSearchParams } from 'react-router-dom';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Button } from '@/components/common/Button';
import { DatePicker } from '@/components/common/DatePicker';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { Input } from '@/components/common/Input';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Pagination } from '@/components/common/Pagination';
import {
  RecordFileName,
  RecordNotes,
  RecordTable,
  RecordTableActions,
  RecordTableButton,
  RecordTableCard,
  RecordTableCell,
  RecordTableEmpty,
  RecordTableField,
  RecordTablePanel,
  RecordTableQuickAdd,
  RecordTableRow,
  RecordTag,
  type RecordTableColumn,
} from '@/components/common/RecordTable';
import { RowActions } from '@/components/common/RowActions';
import { Select } from '@/components/common/Select';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import {
  CircleAlertIcon,
  DownloadIcon,
  EyeIcon,
  FileIcon,
  FileTextIcon,
  FilesIcon,
  FlaskConicalIcon,
  HeartIcon,
  Icon,
  ImageIcon,
  PencilIcon,
  RefreshCwIcon,
  ScissorsIcon,
  Trash2Icon,
  type IconComponent,
} from '@/components/common/icons';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { RecordTitle } from '@/components/common/layout/RecordTitle';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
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
import { formatDay, formatDayMonthYear, formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { PatientRecordNav } from './PatientRecordNav';

type Tab = 'chronic' | 'allergy' | 'rehab' | 'surgical' | 'medications' | 'documents';

/** Production's per-section page size (Filament $chronicPerPage … $documentsPerPage). */
const PAGE_SIZE = 10;
/** Str::limit length of a file name and a category in the documents table (DocumentTablePreview). */
const PREVIEW_LENGTH = 16;
/** Max lengths the inline fields count against (StoreMedicalHistoryRecordRules, RehabilitationRecordRules, SurgicalHistoryRecordRules, PatientDocumentRecordRules). */
const NAME_MAX = 500;
const NOTES_MAX = 2000;
const SHORT_MAX = 255;
const DURATION_MAX = 100;
const FILE_NAME_MAX = 200;
const PATIENTS_URL = '/physio-dashboard/patients';

const tr = (key: string, replace?: Record<string, string>) => t(`physio.patients_medical_history_page.${key}`, replace);
const hp = (key: string, replace?: Record<string, string>) => t(`physio.health_profile_record.${key}`, replace);

/** The API's "Nov 4, 2026" as Filament's `M d, Y` ("Nov 04, 2026"): the day is zero-padded. */
export function documentDate(value: string | null, locale: Locale = 'en'): string | null {
  return value === null ? null : formatServerDay(value.replace(/^([A-Za-z]{3}) (\d),/, '$1 0$2,'), locale);
}

const today = (): string => new Date().toISOString().slice(0, 10);

/** "Delete NAME? This cannot be undone." with the name in bold, in either language. */
function deleteNamed(name: string): ReactNode {
  const [before, after] = hp('delete_named_question', { name: '\u0000' }).split('\u0000');

  return (
    <>
      {before}
      <strong>{name}</strong>
      {after ?? ''}
    </>
  );
}

/**
 * The page's one unsaved-changes guard. A section reports whether its open row or panel holds edits; leaving it
 * (Cancel, another row, another tab) first asks "Discard unsaved changes?", as the modals did before.
 */
type Guard = (action: () => void) => void;

/** One inline-editable column: its header (also the field's name and the phone label), display and input. */
type RecordColumn<Row> = {
  key: string;
  header: string;
  show: (row: Row) => ReactNode;
  tone?: 'default' | 'faint';
  input?: {
    kind: 'text' | 'date' | 'textarea';
    /** Request field names for create / update; the 422 errors come back under the same names. */
    store: string;
    edit: string;
    value: (row: Row) => string | null;
    required?: boolean;
    max?: number;
    /** Draw the "0 / 255" counter (production: names and notes only). */
    counter?: boolean;
    addPlaceholder?: string;
    editPlaceholder?: string;
    /** Dates in the past only (production `max="{{ sinceDateMax() }}"`). */
    pastOnly?: boolean;
  };
};

type RecordSpec<Row> = {
  path: HistorySection;
  title: string;
  addLabel: string;
  name: (row: Row) => string;
  empty: { title: string; icon: IconComponent; description?: string };
  deleteMessage: (row: Row) => ReactNode;
  /** `icons`: pencil + trash squares; `text`: the medication rows' Edit / Delete text buttons. */
  actions: 'icons' | 'text';
  pagerLabel: string;
  columns: RecordColumn<Row>[];
};

const dash = (value: string | null | undefined): string => (value === null || value === undefined || value === '' ? '—' : value);

function namedSpec(kind: 'chronic' | 'allergy', locale: Locale): RecordSpec<HistoryNamed> {
  const chronic = kind === 'chronic';
  const nameHeader = chronic ? tr('condition_name') : hp('allergy_name');

  return {
    path: kind,
    title: chronic ? tr('chronic_conditions') : tr('allergies'),
    addLabel: chronic ? tr('add_condition') : tr('add_allergy'),
    name: (row) => row.name,
    empty: chronic ? { title: tr('no_chronic_conditions_yet'), icon: HeartIcon } : { title: tr('no_allergies_yet'), icon: CircleAlertIcon },
    deleteMessage: () => (chronic ? hp('delete_condition_question') : hp('delete_allergy_question')),
    actions: 'icons',
    pagerLabel: chronic ? hp('conditions_label') : hp('allergies_label'),
    columns: [
      {
        key: 'name',
        header: nameHeader,
        show: (row) => row.name,
        input: {
          kind: 'text',
          store: chronic ? 'form_chronic_disease' : 'form_allergies',
          edit: chronic ? 'editForm_chronic_disease' : 'editForm_allergies',
          value: (row) => row.name,
          required: true,
          max: NAME_MAX,
          counter: true,
          addPlaceholder: nameHeader,
          editPlaceholder: nameHeader,
        },
      },
      {
        key: 'since',
        header: tr('since'),
        show: (row) => formatDayMonthYear(row.since, locale) ?? '—',
        input: { kind: 'date', store: `form_${kind}_since`, edit: `editForm_${kind}_since`, value: (row) => row.since, pastOnly: true },
      },
      {
        key: 'notes',
        header: tr('notes'),
        show: (row) => <RecordNotes text={row.notes} />,
        input: {
          kind: 'textarea',
          store: `form_${kind}_notes`,
          edit: `editForm_${kind}_notes`,
          value: (row) => row.notes,
          max: NOTES_MAX,
          counter: true,
          addPlaceholder: chronic ? tr('notes') : hp('notes_allergy_placeholder'),
          editPlaceholder: tr('notes'),
        },
      },
    ],
  };
}

function rehabSpec(): RecordSpec<HistoryRehab> {
  const plain = (key: string, header: string, store: string, edit: string, value: (row: HistoryRehab) => string | null, max: number): RecordColumn<HistoryRehab> => ({
    key,
    header,
    show: (row) => dash(value(row)),
    input: { kind: 'text', store, edit, value, max, addPlaceholder: header, editPlaceholder: header },
  });

  return {
    path: 'rehab',
    title: hp('previous_rehabilitation'),
    addLabel: hp('add_record'),
    name: (row) => row.condition,
    empty: { title: tr('no_rehab_records_yet'), icon: RefreshCwIcon },
    deleteMessage: () => hp('delete_rehab_question'),
    actions: 'icons',
    pagerLabel: hp('records_label'),
    columns: [
      {
        key: 'condition',
        header: tr('condition'),
        show: (row) => row.condition,
        input: {
          kind: 'text',
          store: 'form_condition',
          edit: 'editForm_condition',
          value: (row) => row.condition,
          required: true,
          max: SHORT_MAX,
          counter: true,
          addPlaceholder: hp('condition_required_placeholder'),
          editPlaceholder: hp('condition_required_placeholder'),
        },
      },
      plain('treatment', tr('treatment_type'), 'form_treatment_type', 'editForm_treatment_type', (row) => row.treatment_type, SHORT_MAX),
      plain('duration', tr('duration'), 'form_duration', 'editForm_duration', (row) => row.duration, DURATION_MAX),
      plain('clinic', tr('clinic_facility'), 'form_clinic', 'editForm_clinic', (row) => row.clinic, SHORT_MAX),
      {
        key: 'notes',
        header: tr('notes'),
        show: (row) => <RecordNotes text={row.notes} />,
        input: { kind: 'textarea', store: 'form_rehab_notes', edit: 'editForm_rehab_notes', value: (row) => row.notes, max: NOTES_MAX, counter: true, addPlaceholder: tr('notes'), editPlaceholder: tr('notes') },
      },
    ],
  };
}

function surgicalSpec(locale: Locale): RecordSpec<HistorySurgery> {
  return {
    path: 'surgical',
    title: tr('surgical_history'),
    addLabel: hp('add_record'),
    name: (row) => row.name,
    empty: { title: tr('no_surgical_records_yet'), icon: ScissorsIcon },
    deleteMessage: () => hp('delete_surgical_question'),
    actions: 'icons',
    pagerLabel: hp('records_label'),
    columns: [
      {
        key: 'name',
        header: hp('surgery_name'),
        show: (row) => row.name,
        input: {
          kind: 'text',
          store: 'form_surgery_name',
          edit: 'editForm_surgery_name',
          value: (row) => row.name,
          required: true,
          max: SHORT_MAX,
          counter: true,
          addPlaceholder: hp('surgery_name_required_placeholder'),
          editPlaceholder: hp('surgery_name_required_placeholder'),
        },
      },
      {
        key: 'date',
        header: tr('date'),
        show: (row) => formatDayMonthYear(row.date, locale) ?? '—',
        input: { kind: 'date', store: 'form_surgery_date', edit: 'editForm_surgery_date', value: (row) => row.date, pastOnly: true },
      },
      {
        key: 'hospital',
        header: tr('hospital'),
        show: (row) => dash(row.hospital),
        input: { kind: 'text', store: 'form_hospital', edit: 'editForm_hospital', value: (row) => row.hospital, max: SHORT_MAX, addPlaceholder: tr('hospital'), editPlaceholder: tr('hospital') },
      },
      {
        key: 'surgeon',
        header: tr('surgeon'),
        show: (row) => dash(row.surgeon),
        input: { kind: 'text', store: 'form_surgeon', edit: 'editForm_surgeon', value: (row) => row.surgeon, max: SHORT_MAX, addPlaceholder: tr('surgeon'), editPlaceholder: tr('surgeon') },
      },
      {
        key: 'notes',
        header: tr('notes'),
        show: (row) => <RecordNotes text={row.notes} />,
        input: { kind: 'textarea', store: 'form_surgical_notes', edit: 'editForm_surgical_notes', value: (row) => row.notes, max: NOTES_MAX, counter: true, addPlaceholder: tr('notes'), editPlaceholder: tr('notes') },
      },
    ],
  };
}

/** Production's medication table: "Dose / freq." shows both and edits the dosage; "Comments" edits the frequency. */
function medicationSpec(locale: Locale): RecordSpec<HistoryMedication> {
  return {
    path: 'medications',
    title: tr('chronic_medication'),
    addLabel: hp('add_chronic_medication'),
    name: (row) => row.name,
    empty: { title: tr('no_medications_yet'), icon: FlaskConicalIcon, description: tr('chronic_medication_records_will_appear_here') },
    deleteMessage: (row) => deleteNamed(row.name),
    actions: 'text',
    pagerLabel: hp('medications_label'),
    columns: [
      {
        key: 'name',
        header: tr('chronic_medication'),
        show: (row) => row.name,
        input: {
          kind: 'text',
          store: 'medForm_name',
          edit: 'medEditForm_name',
          value: (row) => row.name,
          required: true,
          addPlaceholder: hp('medication_name_required_placeholder'),
          editPlaceholder: hp('medication_name_placeholder'),
        },
      },
      {
        key: 'start',
        header: hp('start_date'),
        show: (row) => formatDay(row.start_date, locale) ?? '—',
        input: { kind: 'date', store: 'medForm_start_date', edit: 'medEditForm_start_date', value: (row) => row.start_date },
      },
      {
        key: 'end',
        header: hp('end_date'),
        show: (row) => formatDay(row.end_date, locale) ?? '—',
        input: { kind: 'date', store: 'medForm_end_date', edit: 'medEditForm_end_date', value: (row) => row.end_date },
      },
      {
        key: 'dose',
        header: hp('dose_freq'),
        show: (row) => `${dash(row.dosage)}${row.frequency ? ` · ${row.frequency}` : ''}`,
        input: { kind: 'text', store: 'medForm_dosage', edit: 'medEditForm_dosage', value: (row) => row.dosage, addPlaceholder: hp('dose_placeholder'), editPlaceholder: hp('dose_placeholder') },
      },
      {
        key: 'comments',
        header: hp('comments'),
        tone: 'faint',
        show: () => '—',
        input: { kind: 'text', store: 'medForm_frequency', edit: 'medEditForm_frequency', value: (row) => row.frequency, addPlaceholder: hp('comments_placeholder'), editPlaceholder: hp('comments_placeholder') },
      },
    ],
  };
}

export function MedicalHistoryPage() {
  const [params] = useSearchParams();
  const { locale } = useLocale();
  const patientId = params.get('patient_id') ?? '';
  const [tab, setTab] = useState<Tab>('chronic');
  const history = useMedicalHistory(patientId);
  const data = history.data;
  // The trail is drawn in the page body, so the top bar keeps the panel label ("Physio"), as on the Filament page.
  usePageMeta({ title: tr('health_profile'), header: 'panel' });

  const [dirty, setDirty] = useState(false);
  const [pending, setPending] = useState<(() => void) | null>(null);
  // Leaving the page (a sidebar link, back) with unsaved edits asks first, as Filament's unsaved-changes store does.
  const blocker = useBlocker(dirty);
  useEffect(() => {
    if (!dirty) return undefined;
    const onLeave = (event: BeforeUnloadEvent) => {
      event.preventDefault();
    };
    window.addEventListener('beforeunload', onLeave);
    return () => window.removeEventListener('beforeunload', onLeave);
  }, [dirty]);
  const guard: Guard = (action) => {
    if (dirty) {
      setPending(() => action);
      return;
    }
    action();
  };

  if (patientId === '') {
    return <Page><EmptyState title={tr('choose_a_patient')} /></Page>;
  }

  const profileUrl = `${PATIENTS_URL}/profile?patient_id=${encodeURIComponent(patientId)}`;
  const trail = (
    <Breadcrumb
      appearance="page"
      truncate
      items={[
        { url: PATIENTS_URL, label: tr('patients') },
        { url: profileUrl, label: data?.name || tr('patient') },
        { url: null, label: tr('health_profile') },
      ]}
    />
  );
  const nav = <PatientRecordNav patientId={patientId} current="history" patientName={data?.name} profileUrl={profileUrl} compactOnly />;

  if (data === undefined) {
    return (
      <Page>
        <Stack gap="3">
          {trail}
          {nav}
          {history.isError ? <ErrorState onRetry={() => void history.refetch()} retrying={history.isFetching} /> : <PageSkeleton variant="detail" />}
        </Stack>
      </Page>
    );
  }

  const tabs: { id: Tab; label: string }[] = [
    { id: 'chronic', label: tr('chronic_conditions') },
    { id: 'allergy', label: tr('allergies') },
    { id: 'rehab', label: tr('rehabilitation') },
    { id: 'surgical', label: tr('surgical_history') },
    { id: 'medications', label: tr('chronic_medication') },
    { id: 'documents', label: tr('documents') },
  ];
  const shared = { patientId, guard, onDirty: setDirty };

  return (
    <Page>
      <Stack gap="3">
        {trail}
        {nav}
        <RecordTitle>{tr('health_profile')}</RecordTitle>
        <Tabs appearance="record" tabs={tabs} value={tab} onChange={(id) => guard(() => setTab(id as Tab))} label={tr('medical_history_sections')}>
          {tab === 'chronic' && <RecordSection key="chronic" spec={namedSpec('chronic', locale)} rows={data.chronic} {...shared} />}
          {tab === 'allergy' && <RecordSection key="allergy" spec={namedSpec('allergy', locale)} rows={data.allergies} {...shared} />}
          {tab === 'rehab' && <RecordSection key="rehab" spec={rehabSpec()} rows={data.rehab} {...shared} />}
          {tab === 'surgical' && <RecordSection key="surgical" spec={surgicalSpec(locale)} rows={data.surgical} {...shared} />}
          {tab === 'medications' && <RecordSection key="medications" spec={medicationSpec(locale)} rows={data.medications} {...shared} />}
          {tab === 'documents' && <DocumentsSection rows={data.documents} categories={data.categories} {...shared} />}
        </Tabs>
      </Stack>

      <ConfirmModal
        title={hp('leave_title')}
        dialogId="history-discard"
        open={pending !== null || blocker.state === 'blocked'}
        onClose={() => {
          setPending(null);
          if (blocker.state === 'blocked') blocker.reset();
        }}
        onConfirm={() => {
          const action = pending;
          setPending(null);
          setDirty(false);
          action?.();
          if (blocker.state === 'blocked') blocker.proceed();
        }}
        confirmLabel={t('kit.discard')}
        cancelLabel={t('kit.keep_editing')}
        variant="danger"
      >
        <Text>{hp('leave_body')}</Text>
      </ConfirmModal>
    </Page>
  );
}

/** Reports a section's unsaved state to the page guard, and clears it when the section goes away. */
function useReportDirty(dirty: boolean, onDirty: (dirty: boolean) => void) {
  useEffect(() => {
    onDirty(dirty);
  }, [dirty, onDirty]);
  useEffect(() => () => onDirty(false), [onDirty]);
}

/** Clamp a page number to the pages there are ("last page" is any large number). */
function pageOf(page: number, total: number): { page: number; lastPage: number } {
  const lastPage = Math.max(1, Math.ceil(total / PAGE_SIZE));

  return { page: Math.min(Math.max(1, page), lastPage), lastPage };
}

type Mode = { kind: 'idle' } | { kind: 'add' } | { kind: 'edit'; id: string } | { kind: 'delete'; id: string };

function RecordSection<Row extends { id: string }>({
  spec,
  rows,
  patientId,
  guard,
  onDirty,
}: {
  spec: RecordSpec<Row>;
  rows: Row[];
  patientId: string;
  guard: Guard;
  onDirty: (dirty: boolean) => void;
}) {
  const [mode, setMode] = useState<Mode>({ kind: 'idle' });
  const [fields, setFields] = useState<Record<string, string>>({});
  const [initial, setInitial] = useState<Record<string, string>>({});
  const [pageWanted, setPage] = useState(1);
  const save = useSaveHistoryRecord(patientId);
  const remove = useDeleteHistoryRecord(patientId);
  const inputs = spec.columns.filter((column) => column.input !== undefined);
  const dirty = (mode.kind === 'add' || mode.kind === 'edit') && inputs.some((column) => (fields[column.key] ?? '') !== (initial[column.key] ?? ''));
  useReportDirty(dirty, onDirty);

  const { page, lastPage } = pageOf(pageWanted, rows.length);
  const offset = (page - 1) * PAGE_SIZE;
  const pageRows = rows.slice(offset, offset + PAGE_SIZE);
  const blocked = mode.kind !== 'idle';

  const open = (next: Mode, row: Row | null) => {
    const values = Object.fromEntries(inputs.map((column) => [column.key, row === null ? '' : (column.input?.value(row) ?? '')]));
    save.reset();
    remove.reset();
    setFields(values);
    setInitial(values);
    setMode(next);
  };
  const startAdd = () => guard(() => {
    open({ kind: 'add' }, null);
    setPage(Number.MAX_SAFE_INTEGER);
  });
  const startEdit = (row: Row) => guard(() => open({ kind: 'edit', id: row.id }, row));
  const startDelete = (row: Row) => guard(() => open({ kind: 'delete', id: row.id }, null));
  const close = () => setMode({ kind: 'idle' });
  const cancel = () => guard(close);

  const submit = () => {
    const editing = mode.kind === 'edit' ? mode.id : null;
    save.mutate(
      {
        section: spec.path,
        id: editing,
        fields: Object.fromEntries(inputs.map((column) => [editing === null ? column.input!.store : column.input!.edit, fields[column.key] ?? ''])),
      },
      {
        onSuccess: () => {
          close();
          if (editing === null) {
            setPage(Number.MAX_SAFE_INTEGER);
          }
        },
      },
    );
  };

  const header: RecordTableColumn[] = [
    { key: 'index', header: '#', width: 'index' },
    ...spec.columns.map((column) => ({ key: column.key, header: column.header })),
    { key: 'actions', header: '' },
  ];

  const editCells = (state: 'add' | 'edit') =>
    inputs.map((column) => {
      const input = column.input!;
      const id = `history-${spec.path}-${state}-${column.key}`;
      const value = fields[column.key] ?? '';
      const error = save.fieldErrors[state === 'add' ? input.store : input.edit];
      const set = (next: string) => setFields((current) => ({ ...current, [column.key]: next }));
      const placeholder = state === 'add' ? input.addPlaceholder : input.editPlaceholder;
      const control = { id, 'aria-label': column.header, 'aria-required': input.required ? true : undefined, invalid: Boolean(error) } as const;

      return (
        <RecordTableCell key={column.key} label={column.header}>
          <RecordTableField error={error} count={input.counter ? [...value].length : undefined} max={input.counter ? input.max : undefined}>
            {input.kind === 'date' ? (
              <DatePicker id={id} value={value} onChange={set} max={input.pastOnly ? today() : undefined} invalid={Boolean(error)} />
            ) : input.kind === 'textarea' ? (
              <Textarea {...control} rows={3} maxLength={input.max} placeholder={placeholder} value={value} onChange={(event) => set(event.target.value)} />
            ) : (
              <Input {...control} maxLength={input.max} placeholder={placeholder} value={value} onChange={(event) => set(event.target.value)} />
            )}
          </RecordTableField>
        </RecordTableCell>
      );
    });

  const saveCancel = (
    <RecordTableCell label={tr('actions')}>
      <RecordTableActions>
        <RecordTableButton tone="primary" busy={save.isPending} busyLabel={tr('saving')} onClick={submit}>{tr('save')}</RecordTableButton>
        <RecordTableButton tone="ghost" disabled={save.isPending} onClick={cancel}>{hp('cancel')}</RecordTableButton>
      </RecordTableActions>
    </RecordTableCell>
  );

  const rowActions = (row: Row) =>
    spec.actions === 'icons' ? (
      <RowActions
        variant="outlined"
        label={spec.name(row)}
        primary={{ writes: true, label: tr('edit'), icon: <Icon icon={PencilIcon} />, tone: 'view', title: tr('edit'), onSelect: () => startEdit(row) }}
        secondary={{ writes: true, label: tr('delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', title: tr('delete'), onSelect: () => startDelete(row) }}
      />
    ) : (
      <RecordTableActions>
        <RecordTableButton tone="ghost" onClick={() => startEdit(row)}>{tr('edit')}</RecordTableButton>
        <RecordTableButton tone="ghost-danger" onClick={() => startDelete(row)}>{tr('delete')}</RecordTableButton>
      </RecordTableActions>
    );

  return (
    <RecordTableCard
      title={spec.title}
      action={blocked ? null : (
        <Button writes variant="primary" size="section" type="button" onClick={startAdd}>+ {spec.addLabel}</Button>
      )}
      footer={blocked ? null : <RecordTableQuickAdd label={spec.addLabel} onClick={startAdd} />}
      pagination={lastPage > 1 ? <Pagination page={page} lastPage={lastPage} total={rows.length} perPage={PAGE_SIZE} onPage={setPage} label={spec.pagerLabel} /> : null}
    >
      <RecordTable columns={header} label={spec.title}>
        {pageRows.map((row, index) => {
          const number = String(offset + index + 1);
          if (mode.kind === 'edit' && mode.id === row.id) {
            return (
              <RecordTableRow key={row.id} state="edit">
                <RecordTableCell label="#" tone="muted">{number}</RecordTableCell>
                {editCells('edit')}
                {saveCancel}
              </RecordTableRow>
            );
          }
          if (mode.kind === 'delete' && mode.id === row.id) {
            return (
              <RecordTableRow key={row.id} state="delete">
                <RecordTableCell label="" span={spec.columns.length + 1} tone="danger">{spec.deleteMessage(row)}</RecordTableCell>
                <RecordTableCell label={tr('actions')}>
                  <RecordTableActions>
                    <RecordTableButton
                      tone="danger"
                      busy={remove.isPending}
                      busyLabel={tr('deleting')}
                      onClick={() => remove.mutate({ section: spec.path, id: row.id }, { onSuccess: close })}
                    >
                      {tr('delete')}
                    </RecordTableButton>
                    <RecordTableButton tone="ghost" disabled={remove.isPending} onClick={close}>{hp('cancel')}</RecordTableButton>
                  </RecordTableActions>
                </RecordTableCell>
              </RecordTableRow>
            );
          }

          return (
            <RecordTableRow key={row.id}>
              <RecordTableCell label="#" tone="muted">{number}</RecordTableCell>
              {spec.columns.map((column) => (
                <RecordTableCell key={column.key} label={column.header} tone={column.tone === 'faint' ? 'faint' : 'default'}>{column.show(row)}</RecordTableCell>
              ))}
              <RecordTableCell label={tr('actions')}>{rowActions(row)}</RecordTableCell>
            </RecordTableRow>
          );
        })}
        {rows.length === 0 && mode.kind !== 'add' ? (
          <RecordTableEmpty span={header.length} icon={spec.empty.icon} title={spec.empty.title} description={spec.empty.description} />
        ) : null}
        {mode.kind === 'add' ? (
          <RecordTableRow state="add">
            <RecordTableCell label="#" tone="muted">{String(offset + pageRows.length + 1)}</RecordTableCell>
            {editCells('add')}
            {saveCancel}
          </RecordTableRow>
        ) : null}
      </RecordTable>
    </RecordTableCard>
  );
}

/** Str::limit($value, 16): the first 16 characters and "...". */
function preview(value: string): string {
  const chars = [...value];

  return chars.length > PREVIEW_LENGTH ? `${chars.slice(0, PREVIEW_LENGTH).join('').trimEnd()}...` : value;
}

/** The file glyph production picks from the type or the name's extension (pdf, images, anything else). */
function fileKind(row: HealthDocumentRow): { kind: 'pdf' | 'image' | 'file'; icon: IconComponent } {
  const ext = (row.file_type || row.file_name.split('.').pop() || '').toLowerCase();
  if (ext === 'pdf') {
    return { kind: 'pdf', icon: FileTextIcon };
  }
  if (['jpg', 'jpeg', 'png', 'webp'].includes(ext)) {
    return { kind: 'image', icon: ImageIcon };
  }

  return { kind: 'file', icon: FileIcon };
}

function extensionOf(fileName: string): string {
  const dot = fileName.lastIndexOf('.');

  return dot > 0 ? fileName.slice(dot) : '';
}

function DocumentsSection({
  rows,
  categories,
  patientId,
  guard,
  onDirty,
}: {
  rows: HealthDocumentRow[];
  categories: string[];
  patientId: string;
  guard: Guard;
  onDirty: (dirty: boolean) => void;
}) {
  const [uploading, setUploading] = useState(false);
  const [file, setFile] = useState<File | null>(null);
  const [category, setCategory] = useState('');
  const [editing, setEditing] = useState<HealthDocumentRow | null>(null);
  const [editFileName, setEditFileName] = useState('');
  const [editCategory, setEditCategory] = useState('');
  const [deletingId, setDeletingId] = useState<string | null>(null);
  const [pageWanted, setPage] = useState(1);
  const upload = useUploadHealthDocument(patientId);
  const update = useUpdateHealthDocument(patientId);
  const remove = useDeleteHealthDocument(patientId);
  const download = useHealthDocumentUrl(patientId);
  const viewUrl = useHealthDocumentUrl(patientId, { inline: true });

  const uploadDirty = uploading && (file !== null || category !== '');
  const editDirty = editing !== null && (editFileName !== editing.stem || editCategory !== (editing.category ?? ''));
  useReportDirty(uploadDirty || editDirty, onDirty);

  const { locale } = useLocale();
  const { page, lastPage } = pageOf(pageWanted, rows.length);
  const offset = (page - 1) * PAGE_SIZE;
  const pageRows = rows.slice(offset, offset + PAGE_SIZE);
  /** Production hides "+ Upload Document" while a row is being edited or the upload panel is open. */
  const blocked = uploading || editing !== null;

  const clearUpload = () => {
    setUploading(false);
    setFile(null);
    setCategory('');
  };
  const clearEdit = () => setEditing(null);
  const openUpload = () => guard(() => {
    clearEdit();
    setDeletingId(null);
    upload.reset();
    setUploading(true);
  });
  const startEdit = (row: HealthDocumentRow) => guard(() => {
    clearUpload();
    setDeletingId(null);
    update.reset();
    setEditing(row);
    setEditFileName(row.stem);
    setEditCategory(row.category ?? '');
  });
  const startDelete = (row: HealthDocumentRow) => guard(() => {
    clearEdit();
    remove.reset();
    setDeletingId(row.id);
  });

  /*
   * The link is fetched after the click, and a popup blocker refuses a tab opened later; so the tab opens blank on
   * the click (cut from this page, as noopener would) and is sent to the link once it arrives, or closed on a failure
   * (the hook shows the error toast). A blocked blank tab falls back to opening the link itself.
   */
  const view = (row: HealthDocumentRow) => {
    const tab = window.open('', '_blank');
    if (tab) tab.opener = null;
    viewUrl.mutate(row.id, {
      onSuccess: (url) => {
        if (tab && !tab.closed) tab.location.href = url;
        else window.open(url, '_blank', 'noopener');
      },
      onError: () => tab?.close(),
    });
  };

  const categoryOptions = categories.map((item) => <option key={item} value={item}>{item}</option>);
  const columns: RecordTableColumn[] = [
    { key: 'file', header: tr('file_name') },
    { key: 'category', header: tr('category') },
    { key: 'type', header: tr('type') },
    { key: 'size', header: tr('size'), hideBelow: 'xl' },
    { key: 'date', header: tr('date') },
    { key: 'actions', header: '', width: 'doc-actions' },
  ];

  return (
    <RecordTableCard
      flush
      title={tr('documents')}
      action={blocked ? null : (
        <Button writes variant="primary" size="section" type="button" onClick={openUpload}>+ {hp('upload_document')}</Button>
      )}
      pagination={lastPage > 1 ? <Pagination page={page} lastPage={lastPage} total={rows.length} perPage={PAGE_SIZE} onPage={setPage} label={hp('documents_label')} /> : null}
    >
      {uploading ? (
        <RecordTablePanel
          title={hp('upload_new_document')}
          actions={(
            <>
              <Button variant="secondary" size="sm" type="button" disabled={upload.isPending} onClick={() => guard(clearUpload)}>{hp('cancel')}</Button>
              <Button
                variant="primary"
                size="sm"
                type="button"
                busy={upload.isPending}
                busyLabel={tr('uploading')}
                onClick={() => upload.mutate({ file, category }, { onSuccess: () => { clearUpload(); setPage(1); } })}
              >
                {tr('upload_2')}
              </Button>
            </>
          )}
        >
          <Field id="history-upload-file" label={tr('file')} required hint={hp('file_hint')} error={upload.fieldErrors.uploadFile}>
            <FileField id="history-upload-file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(files) => setFile(files[0] ?? null)} />
          </Field>
          <Field id="history-upload-category" label={tr('category')} error={upload.fieldErrors.uploadCategory}>
            <Select id="history-upload-category" value={category} onChange={(event) => setCategory(event.target.value)}>
              <option value="">{hp('select_category')}</option>
              {categoryOptions}
            </Select>
          </Field>
        </RecordTablePanel>
      ) : null}

      {rows.length > 0 ? (
        <RecordTable columns={columns} label={tr('documents')} tone="documents">
          {pageRows.map((row) => {
            const shown = row.file_name === '' ? hp('unknown_file') : preview(row.file_name);
            const typeCell = <RecordTableCell label={tr('type')} tone="caps">{dash(row.file_type)}</RecordTableCell>;
            const sizeCell = <RecordTableCell label={tr('size')} hideBelow="xl">{row.size}</RecordTableCell>;
            const dateCell = <RecordTableCell label={tr('date')} tone="muted">{dash(documentDate(row.date, locale))}</RecordTableCell>;

            if (deletingId === row.id) {
              return (
                <RecordTableRow key={row.id} state="delete">
                  <RecordTableCell label="" span={5} tone="danger">{deleteNamed(row.file_name)}</RecordTableCell>
                  <RecordTableCell label={tr('actions')}>
                    <RecordTableActions>
                      <RecordTableButton tone="danger" busy={remove.isPending} busyLabel={tr('deleting')} onClick={() => remove.mutate(row.id, { onSuccess: () => setDeletingId(null) })}>
                        {tr('delete')}
                      </RecordTableButton>
                      <RecordTableButton tone="ghost" disabled={remove.isPending} onClick={() => setDeletingId(null)}>{hp('cancel')}</RecordTableButton>
                    </RecordTableActions>
                  </RecordTableCell>
                </RecordTableRow>
              );
            }

            if (editing?.id === row.id) {
              return (
                <RecordTableRow key={row.id} state="edit">
                  <RecordTableCell label={tr('file_name')}>
                    <RecordTableField error={update.fieldErrors.editFileName} suffix={extensionOf(row.file_name)}>
                      <Input
                        id="history-document-name"
                        aria-label={tr('file_name')}
                        aria-required
                        maxLength={FILE_NAME_MAX}
                        value={editFileName}
                        invalid={Boolean(update.fieldErrors.editFileName)}
                        onChange={(event) => setEditFileName(event.target.value)}
                      />
                    </RecordTableField>
                  </RecordTableCell>
                  <RecordTableCell label={tr('category')}>
                    <RecordTableField error={update.fieldErrors.editCategory}>
                      <Select id="history-document-category" aria-label={tr('category')} value={editCategory} onChange={(event) => setEditCategory(event.target.value)}>
                        <option value="">{hp('no_category')}</option>
                        {categoryOptions}
                      </Select>
                    </RecordTableField>
                  </RecordTableCell>
                  {typeCell}
                  {sizeCell}
                  {dateCell}
                  <RecordTableCell label={tr('actions')}>
                    <RecordTableActions>
                      <RecordTableButton
                        tone="primary"
                        busy={update.isPending}
                        busyLabel={tr('saving')}
                        onClick={() => update.mutate({ id: row.id, editFileName, editCategory }, { onSuccess: clearEdit })}
                      >
                        {tr('save')}
                      </RecordTableButton>
                      <RecordTableButton tone="ghost" disabled={update.isPending} onClick={() => guard(clearEdit)}>{hp('cancel')}</RecordTableButton>
                    </RecordTableActions>
                  </RecordTableCell>
                </RecordTableRow>
              );
            }

            const kind = fileKind(row);

            return (
              <RecordTableRow key={row.id}>
                <RecordTableCell label={tr('file_name')}>
                  <RecordFileName icon={kind.icon} kind={kind.kind} name={shown} title={shown === row.file_name ? undefined : row.file_name} />
                </RecordTableCell>
                <RecordTableCell label={tr('category')} tone={row.category ? 'default' : 'faint'}>
                  {row.category ? <RecordTag title={preview(row.category) === row.category ? undefined : row.category}>{preview(row.category)}</RecordTag> : '—'}
                </RecordTableCell>
                {typeCell}
                {sizeCell}
                {dateCell}
                <RecordTableCell label={tr('actions')}>
                  <RowActions
                    variant="outlined"
                    label={row.file_name}
                    primary={{
                      label: tr('view'),
                      icon: <Icon icon={EyeIcon} />,
                      tone: 'view',
                      title: tr('view'),
                      disabled: viewUrl.isPending && viewUrl.variables === row.id,
                      onSelect: () => view(row),
                    }}
                    secondary={{
                      label: tr('download'),
                      icon: <Icon icon={DownloadIcon} />,
                      tone: 'view',
                      title: tr('download'),
                      disabled: download.isPending && download.variables === row.id,
                      onSelect: () => download.mutate(row.id, { onSuccess: (url) => window.open(url, '_blank', 'noopener') }),
                    }}
                    more={[
                      { writes: true, label: tr('edit'), icon: <Icon icon={PencilIcon} />, tone: 'view', title: tr('edit'), onSelect: () => startEdit(row) },
                      { writes: true, label: tr('delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', title: tr('delete'), onSelect: () => startDelete(row) },
                    ]}
                  />
                </RecordTableCell>
              </RecordTableRow>
            );
          })}
        </RecordTable>
      ) : uploading ? null : (
        <EmptyState appearance="physio" title={tr('no_documents_uploaded_yet')} description={hp('no_documents_description')} icon={FilesIcon} size="compact" />
      )}
    </RecordTableCard>
  );
}
