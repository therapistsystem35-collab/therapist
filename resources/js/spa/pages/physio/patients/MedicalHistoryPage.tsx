import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import axios from 'axios';
import { DownloadIcon, PencilIcon, Trash2Icon } from '@/components/common/icons';
import { EmptyState } from '@/components/common/EmptyState';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Stack } from '@/components/common/layout/layout';
import { PatientRecordNav } from './PatientRecordNav';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type Named = { id: string; name: string; since: string | null; since_label: string | null; notes: string | null };
type Rehab = { id: string; condition: string; treatment_type: string | null; duration: string | null; clinic: string | null; notes: string | null };
type Surgery = { id: string; name: string; date: string | null; date_label: string | null; hospital: string | null; surgeon: string | null; notes: string | null };
type Medication = { id: string; name: string; dosage: string | null; frequency: string | null; start_date: string | null; end_date: string | null; start_label: string | null; end_label: string | null };
type DocumentRow = { id: string; file_name: string; stem: string; category: string | null; file_type: string | null; size: string; date: string | null };

type HistoryPayload = {
  name: string;
  categories: string[];
  chronic: Named[];
  allergies: Named[];
  rehab: Rehab[];
  surgical: Surgery[];
  medications: Medication[];
  documents: DocumentRow[];
};

type Tab = 'chronic' | 'allergy' | 'rehab' | 'surgical' | 'medications' | 'documents';

const TABS: { id: Tab; label: string }[] = [
  { id: 'chronic', label: 'Chronic Conditions' },
  { id: 'allergy', label: 'Allergies' },
  { id: 'rehab', label: 'Rehabilitation' },
  { id: 'surgical', label: 'Surgical History' },
  { id: 'medications', label: 'Chronic medication' },
  { id: 'documents', label: 'Documents' },
];

function errorsOf(error: unknown): Record<string, string[]> {
  if (axios.isAxiosError(error)) {
    return error.response?.data?.errors ?? {};
  }

  return {};
}

function FieldError({ errors, name }: { errors: Record<string, string[]>; name: string }) {
  const message = errors[name]?.[0];

  return message ? <p>{message}</p> : null;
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
    title: 'Health Profile',
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: 'Patients' },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: data?.name || 'Patient' },
      { url: null, label: 'Health Profile' },
    ],
  });
  const refresh = () => queryClient.invalidateQueries({ queryKey: queryKeys.physio.medicalHistory(patientId) });

  if (patientId === '') {
    return <p>{t('physio.patients_medical_history_page.choose_a_patient')}</p>;
  }

  return (
    <Page>
      <Stack gap="6">
        <PatientRecordNav patientId={patientId} current="history" />
        <PageHeader title={t('physio.patients_medical_history_page.health_profile')} subtitle={data?.name || 'Medical history'} />
        <div className="flex flex-col gap-4">
      <nav role="tablist" aria-label={t('physio.patients_medical_history_page.medical_history_sections')}>
        {TABS.map((item) => (
          <Button variant="secondary"
            key={item.id}
            type="button"
            role="tab"
            id={`history-tab-${item.id}`}

            aria-selected={tab === item.id}
            aria-controls={`history-panel-${item.id}`}
            onClick={() => setTab(item.id)}
          >
            {item.label}
          </Button>
        ))}
      </nav>

      {tab === 'chronic' && (
        <NamedSection
          panelId="chronic"
          heading="Chronic Conditions"
          addLabel="+ Add condition"
          empty="No chronic conditions yet"
          nameLabel="Condition name"
          rows={data?.chronic ?? []}
          storePath="chronic"
          patientId={patientId}
          onSaved={refresh}
          storeFields={['form_chronic_disease', 'form_chronic_since', 'form_chronic_notes']}
          editFields={['editForm_chronic_disease', 'editForm_chronic_since', 'editForm_chronic_notes']}
        />
      )}
      {tab === 'allergy' && (
        <NamedSection
          panelId="allergy"
          heading="Allergies"
          addLabel="+ Add allergy"
          empty="No allergies yet"
          nameLabel="Allergy"
          rows={data?.allergies ?? []}
          storePath="allergy"
          patientId={patientId}
          onSaved={refresh}
          storeFields={['form_allergies', 'form_allergy_since', 'form_allergy_notes']}
          editFields={['editForm_allergies', 'editForm_allergy_since', 'editForm_allergy_notes']}
        />
      )}
      {tab === 'rehab' && <RehabSection rows={data?.rehab ?? []} patientId={patientId} onSaved={refresh} />}
      {tab === 'surgical' && <SurgicalSection rows={data?.surgical ?? []} patientId={patientId} onSaved={refresh} />}
      {tab === 'medications' && <MedicationSection rows={data?.medications ?? []} patientId={patientId} onSaved={refresh} />}
      {tab === 'documents' && <DocumentsSection rows={data?.documents ?? []} categories={data?.categories ?? []} patientId={patientId} onSaved={refresh} />}
        </div>
      </Stack>
    </Page>
  );
}

function NamedSection({
  panelId, heading, addLabel, empty, nameLabel, rows, storePath, patientId, onSaved, storeFields, editFields,
}: {
  panelId: string;
  heading: string;
  addLabel: string;
  empty: string;
  nameLabel: string;
  rows: Named[];
  storePath: string;
  patientId: string;
  onSaved: () => void;
  storeFields: [string, string, string];
  editFields: [string, string, string];
}) {
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<string | null>(null);
  const [deleting, setDeleting] = useState<string | null>(null);
  const [form, setForm] = useState({ name: '', since: '', notes: '' });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const save = useMutation({
    mutationFn: async () => {
      const body = editing
        ? { [editFields[0]]: form.name, [editFields[1]]: form.since, [editFields[2]]: form.notes }
        : { [storeFields[0]]: form.name, [storeFields[1]]: form.since, [storeFields[2]]: form.notes };
      const path = `/physio/patients/${encodeURIComponent(patientId)}/medical-history/${storePath}${editing ? `/${encodeURIComponent(editing)}` : ''}`;

      return editing ? api.put(path, body) : api.post(path, body);
    },
    onSuccess: () => {
      setAdding(false);
      setEditing(null);
      setForm({ name: '', since: '', notes: '' });
      setErrors({});
      onSaved();
    },
    onError: (error) => setErrors(errorsOf(error)),
  });
  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/patients/${encodeURIComponent(patientId)}/medical-history/${storePath}/${encodeURIComponent(id)}`),
    onSuccess: () => {
      setDeleting(null);
      onSaved();
    },
  });

  return (
    <div id={`history-panel-${panelId}`} role="tabpanel" aria-labelledby={`history-tab-${panelId}`}>
      <div>
        <div>
          <p>{heading}</p>
          <Button variant="primary" type="button" onClick={() => { setAdding(true); setEditing(null); setForm({ name: '', since: '', notes: '' }); }}>{addLabel}</Button>
        </div>
        <div>
          <table>
            <thead>
              <tr>
                <th>#</th>
                <th>{nameLabel}</th>
                <th>{t('physio.patients_medical_history_page.since')}</th>
                <th>{t('physio.patients_medical_history_page.notes')}</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {adding && (
                <EditNamedRow index={rows.length + 1} form={form} setForm={setForm} errors={errors} names={storeFields} busy={save.isPending} onSave={() => save.mutate()} onCancel={() => { setAdding(false); setErrors({}); }} />
              )}
              {rows.map((row, index) => editing === row.id ? (
                <EditNamedRow key={row.id} index={index + 1} form={form} setForm={setForm} errors={errors} names={editFields} busy={save.isPending} onSave={() => save.mutate()} onCancel={() => { setEditing(null); setErrors({}); }} />
              ) : deleting === row.id ? (
                <tr key={row.id}>
                  <td colSpan={4}>{t('physio.patients_medical_history_page.delete_this_record_this_cannot_be_undone')}</td>
                  <td>
                    <div>
                      <Button variant="danger" type="button" onClick={() => remove.mutate(row.id)} busy={remove.isPending} busyLabel="Deleting…">{t('physio.patients_medical_history_page.delete')}</Button>
                      <Button variant="ghost" type="button" onClick={() => setDeleting(null)}>{t('physio.patients_medical_history_page.cancel')}</Button>
                    </div>
                  </td>
                </tr>
              ) : (
                <tr key={row.id}>
                  <td data-label="#">{index + 1}</td>
                  <td data-label={nameLabel}>{row.name}</td>
                  <td data-label={t('physio.patients_medical_history_page.since')}>{row.since_label ?? '—'}</td>
                  <td data-label={t('physio.patients_medical_history_page.notes')}>{row.notes ? <span title={row.notes}>{row.notes}</span> : <span>—</span>}</td>
                  <td data-label={t('physio.patients_medical_history_page.actions')}>
                    <div>
                      <Button variant="secondary" type="button" aria-label={`Edit ${row.name}`} onClick={() => { setEditing(row.id); setAdding(false); setForm({ name: row.name, since: row.since ?? '', notes: row.notes ?? '' }); }}><PencilIcon /></Button>
                      <Button variant="danger" type="button" aria-label={`Delete ${row.name}`} onClick={() => setDeleting(row.id)}><Trash2Icon /></Button>
                    </div>
                  </td>
                </tr>
              ))}
              {rows.length === 0 && !adding && (
                <tr><td colSpan={5}><EmptyState title={empty} size="compact" /></td></tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  
  );
}

function EditNamedRow({ index, form, setForm, errors, names, busy, onSave, onCancel }: {
  index: number;
  form: { name: string; since: string; notes: string };
  setForm: (next: { name: string; since: string; notes: string }) => void;
  errors: Record<string, string[]>;
  names: [string, string, string];
  busy: boolean;
  onSave: () => void;
  onCancel: () => void;
}) {
  return (
    <tr>
      <td>{index}</td>
      <td>
        <div>
          <Input type="text" value={form.name} placeholder={t('physio.patients_medical_history_page.name')} onChange={(event) => setForm({ ...form, name: event.target.value })} />
          <FieldError errors={errors} name={names[0]} />
        </div>
      </td>
      <td>
        <DatePicker value={form.since} onChange={(value) => setForm({ ...form, since: value })} />
        <FieldError errors={errors} name={names[1]} />
      </td>
      <td>
        <Textarea rows={3} value={form.notes} placeholder={t('physio.patients_medical_history_page.notes')} onChange={(event) => setForm({ ...form, notes: event.target.value })} />
        <FieldError errors={errors} name={names[2]} />
      </td>
      <td>
        <div>
          <Button variant="primary" type="button" onClick={onSave} busy={busy} busyLabel="Saving…">{t('physio.patients_medical_history_page.save')}</Button>
          <Button variant="ghost" type="button" onClick={onCancel}>{t('physio.patients_medical_history_page.cancel')}</Button>
        </div>
      </td>
    </tr>
  
  );
}

function RehabSection({ rows, patientId, onSaved }: { rows: Rehab[]; patientId: string; onSaved: () => void }) {
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<string | null>(null);
  const [form, setForm] = useState({ condition: '', treatment: '', duration: '', clinic: '', notes: '' });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const save = useMutation({
    mutationFn: async () => {
      const body = editing
        ? { editForm_condition: form.condition, editForm_treatment_type: form.treatment, editForm_duration: form.duration, editForm_clinic: form.clinic, editForm_rehab_notes: form.notes }
        : { form_condition: form.condition, form_treatment_type: form.treatment, form_duration: form.duration, form_clinic: form.clinic, form_rehab_notes: form.notes };
      const path = `/physio/patients/${encodeURIComponent(patientId)}/medical-history/rehab${editing ? `/${encodeURIComponent(editing)}` : ''}`;

      return editing ? api.put(path, body) : api.post(path, body);
    },
    onSuccess: () => { setAdding(false); setEditing(null); setErrors({}); onSaved(); },
    onError: (error) => setErrors(errorsOf(error)),
  });
  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/patients/${encodeURIComponent(patientId)}/medical-history/rehab/${encodeURIComponent(id)}`),
    onSuccess: onSaved,
  });

  return (
    <SectionShell id="rehab" heading="Previous Rehabilitation" addLabel="+ Add record" onAdd={() => { setAdding(true); setEditing(null); setForm({ condition: '', treatment: '', duration: '', clinic: '', notes: '' }); }}>
      <table>
        <thead><tr><th>#</th><th>{t('physio.patients_medical_history_page.condition')}</th><th>{t('physio.patients_medical_history_page.treatment_type')}</th><th>{t('physio.patients_medical_history_page.duration')}</th><th>{t('physio.patients_medical_history_page.clinic_facility')}</th><th>{t('physio.patients_medical_history_page.notes')}</th><th /></tr></thead>
        <tbody>
          {(adding || editing) && (
            <tr>
              <td />
              <td><Input value={form.condition} placeholder={t('physio.patients_medical_history_page.condition_2')} onChange={(event) => setForm({ ...form, condition: event.target.value })} /><FieldError errors={errors} name={editing ? 'editForm_condition' : 'form_condition'} /></td>
              <td><Input value={form.treatment} placeholder={t('physio.patients_medical_history_page.treatment_type')} onChange={(event) => setForm({ ...form, treatment: event.target.value })} /></td>
              <td><Input value={form.duration} placeholder={t('physio.patients_medical_history_page.duration')} onChange={(event) => setForm({ ...form, duration: event.target.value })} /></td>
              <td><Input value={form.clinic} placeholder={t('physio.patients_medical_history_page.clinic_facility')} onChange={(event) => setForm({ ...form, clinic: event.target.value })} /></td>
              <td><Textarea rows={3} value={form.notes} placeholder={t('physio.patients_medical_history_page.notes')} onChange={(event) => setForm({ ...form, notes: event.target.value })} /></td>
              <td><RowSave busy={save.isPending} onSave={() => save.mutate()} onCancel={() => { setAdding(false); setEditing(null); }} /></td>
            </tr>
          )}
          {rows.map((row, index) => (
            <tr key={row.id}>
              <td data-label="#">{index + 1}</td>
              <td data-label={t('physio.patients_medical_history_page.condition')}>{row.condition}</td>
              <td data-label={t('physio.patients_medical_history_page.treatment_type')}>{row.treatment_type ?? '—'}</td>
              <td data-label={t('physio.patients_medical_history_page.duration')}>{row.duration ?? '—'}</td>
              <td data-label={t('physio.patients_medical_history_page.clinic_facility')}>{row.clinic ?? '—'}</td>
              <td data-label={t('physio.patients_medical_history_page.notes')}>{row.notes ?? '—'}</td>
              <td><RowActions label={row.condition} onEdit={() => { setEditing(row.id); setAdding(false); setForm({ condition: row.condition, treatment: row.treatment_type ?? '', duration: row.duration ?? '', clinic: row.clinic ?? '', notes: row.notes ?? '' }); }} onDelete={() => remove.mutate(row.id)} /></td>
            </tr>
          ))}
          {rows.length === 0 && !adding && <tr><td colSpan={7}><EmptyState title={t('physio.patients_medical_history_page.no_rehab_records_yet')} size="compact" /></td></tr>}
        </tbody>
      </table>
    </SectionShell>
  
  );
}

function SurgicalSection({ rows, patientId, onSaved }: { rows: Surgery[]; patientId: string; onSaved: () => void }) {
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<string | null>(null);
  const [form, setForm] = useState({ name: '', date: '', hospital: '', surgeon: '', notes: '' });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const save = useMutation({
    mutationFn: async () => {
      const body = editing
        ? { editForm_surgery_name: form.name, editForm_surgery_date: form.date, editForm_hospital: form.hospital, editForm_surgeon: form.surgeon, editForm_surgical_notes: form.notes }
        : { form_surgery_name: form.name, form_surgery_date: form.date, form_hospital: form.hospital, form_surgeon: form.surgeon, form_surgical_notes: form.notes };
      const path = `/physio/patients/${encodeURIComponent(patientId)}/medical-history/surgical${editing ? `/${encodeURIComponent(editing)}` : ''}`;

      return editing ? api.put(path, body) : api.post(path, body);
    },
    onSuccess: () => { setAdding(false); setEditing(null); setErrors({}); onSaved(); },
    onError: (error) => setErrors(errorsOf(error)),
  });
  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/patients/${encodeURIComponent(patientId)}/medical-history/surgical/${encodeURIComponent(id)}`),
    onSuccess: onSaved,
  });

  return (
    <SectionShell id="surgical" heading="Surgical History" addLabel="+ Add record" onAdd={() => { setAdding(true); setEditing(null); setForm({ name: '', date: '', hospital: '', surgeon: '', notes: '' }); }}>
      <table>
        <thead><tr><th>#</th><th>{t('physio.patients_medical_history_page.surgery')}</th><th>{t('physio.patients_medical_history_page.date')}</th><th>{t('physio.patients_medical_history_page.hospital')}</th><th>{t('physio.patients_medical_history_page.surgeon')}</th><th>{t('physio.patients_medical_history_page.notes')}</th><th /></tr></thead>
        <tbody>
          {(adding || editing) && (
            <tr>
              <td />
              <td><Input value={form.name} placeholder={t('physio.patients_medical_history_page.surgery_name')} onChange={(event) => setForm({ ...form, name: event.target.value })} /><FieldError errors={errors} name={editing ? 'editForm_surgery_name' : 'form_surgery_name'} /></td>
              <td><DatePicker value={form.date} onChange={(value) => setForm({ ...form, date: value })} /></td>
              <td><Input value={form.hospital} placeholder={t('physio.patients_medical_history_page.hospital')} onChange={(event) => setForm({ ...form, hospital: event.target.value })} /></td>
              <td><Input value={form.surgeon} placeholder={t('physio.patients_medical_history_page.surgeon')} onChange={(event) => setForm({ ...form, surgeon: event.target.value })} /></td>
              <td><Textarea rows={3} value={form.notes} onChange={(event) => setForm({ ...form, notes: event.target.value })} /></td>
              <td><RowSave busy={save.isPending} onSave={() => save.mutate()} onCancel={() => { setAdding(false); setEditing(null); }} /></td>
            </tr>
          )}
          {rows.map((row, index) => (
            <tr key={row.id}>
              <td>{index + 1}</td>
              <td>{row.name}</td>
              <td>{row.date_label ?? '—'}</td>
              <td>{row.hospital ?? '—'}</td>
              <td>{row.surgeon ?? '—'}</td>
              <td>{row.notes ?? '—'}</td>
              <td><RowActions label={row.name} onEdit={() => { setEditing(row.id); setAdding(false); setForm({ name: row.name, date: row.date ?? '', hospital: row.hospital ?? '', surgeon: row.surgeon ?? '', notes: row.notes ?? '' }); }} onDelete={() => remove.mutate(row.id)} /></td>
            </tr>
          ))}
          {rows.length === 0 && !adding && <tr><td colSpan={7}><EmptyState title={t('physio.patients_medical_history_page.no_surgical_records_yet')} size="compact" /></td></tr>}
        </tbody>
      </table>
    </SectionShell>
  
  );
}

function MedicationSection({ rows, patientId, onSaved }: { rows: Medication[]; patientId: string; onSaved: () => void }) {
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<string | null>(null);
  const [form, setForm] = useState({ name: '', dosage: '', frequency: '', start: '', end: '' });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const save = useMutation({
    mutationFn: async () => {
      const body = editing
        ? { medEditForm_name: form.name, medEditForm_dosage: form.dosage, medEditForm_frequency: form.frequency, medEditForm_start_date: form.start, medEditForm_end_date: form.end }
        : { medForm_name: form.name, medForm_dosage: form.dosage, medForm_frequency: form.frequency, medForm_start_date: form.start, medForm_end_date: form.end };
      const path = `/physio/patients/${encodeURIComponent(patientId)}/medical-history/medications${editing ? `/${encodeURIComponent(editing)}` : ''}`;

      return editing ? api.put(path, body) : api.post(path, body);
    },
    onSuccess: () => { setAdding(false); setEditing(null); setErrors({}); onSaved(); },
    onError: (error) => setErrors(errorsOf(error)),
  });
  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/patients/${encodeURIComponent(patientId)}/medical-history/medications/${encodeURIComponent(id)}`),
    onSuccess: onSaved,
  });

  return (
    <SectionShell id="medications" heading="Chronic medication" addLabel="+ Add medication" onAdd={() => { setAdding(true); setEditing(null); setForm({ name: '', dosage: '', frequency: '', start: '', end: '' }); }}>
      <table>
        <thead><tr><th>#</th><th>{t('physio.patients_medical_history_page.chronic_medication')}</th><th>{t('physio.patients_medical_history_page.dosage')}</th><th>{t('physio.patients_medical_history_page.frequency')}</th><th>{t('physio.patients_medical_history_page.start')}</th><th>{t('physio.patients_medical_history_page.end')}</th><th /></tr></thead>
        <tbody>
          {(adding || editing) && (
            <tr>
              <td />
              <td><Input value={form.name} placeholder={t('physio.patients_medical_history_page.chronic_medication_name')} onChange={(event) => setForm({ ...form, name: event.target.value })} /><FieldError errors={errors} name={editing ? 'medEditForm_name' : 'medForm_name'} /></td>
              <td><Input value={form.dosage} placeholder={t('physio.patients_medical_history_page.dosage')} onChange={(event) => setForm({ ...form, dosage: event.target.value })} /></td>
              <td><Input value={form.frequency} placeholder={t('physio.patients_medical_history_page.frequency')} onChange={(event) => setForm({ ...form, frequency: event.target.value })} /></td>
              <td><DatePicker value={form.start} onChange={(value) => setForm({ ...form, start: value })} /></td>
              <td><DatePicker value={form.end} onChange={(value) => setForm({ ...form, end: value })} /><FieldError errors={errors} name={editing ? 'medEditForm_end_date' : 'medForm_end_date'} /></td>
              <td><RowSave busy={save.isPending} onSave={() => save.mutate()} onCancel={() => { setAdding(false); setEditing(null); }} /></td>
            </tr>
          )}
          {rows.map((row, index) => (
            <tr key={row.id}>
              <td>{index + 1}</td>
              <td>{row.name}</td>
              <td>{row.dosage ?? '—'}</td>
              <td>{row.frequency ?? '—'}</td>
              <td>{row.start_label ?? '—'}</td>
              <td>{row.end_label ?? '—'}</td>
              <td><RowActions label={row.name} onEdit={() => { setEditing(row.id); setAdding(false); setForm({ name: row.name, dosage: row.dosage ?? '', frequency: row.frequency ?? '', start: row.start_date ?? '', end: row.end_date ?? '' }); }} onDelete={() => remove.mutate(row.id)} /></td>
            </tr>
          ))}
          {rows.length === 0 && !adding && <tr><td colSpan={7}><EmptyState title={t('physio.patients_medical_history_page.no_medications_yet')} description={t('physio.patients_medical_history_page.chronic_medication_records_will_appear_here')} size="compact" /></td></tr>}
        </tbody>
      </table>
    </SectionShell>
  
  );
}

function DocumentsSection({ rows, categories, patientId, onSaved }: { rows: DocumentRow[]; categories: string[]; patientId: string; onSaved: () => void }) {
  const [open, setOpen] = useState(false);
  const [category, setCategory] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [editing, setEditing] = useState<DocumentRow | null>(null);
  const [stem, setStem] = useState('');
  const [editCategory, setEditCategory] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const upload = useMutation({
    mutationFn: async (event: FormEvent) => {
      event.preventDefault();
      const body = new FormData();
      if (file) {
        body.append('uploadFile', file);
      }
      if (category) {
        body.append('uploadCategory', category);
      }

      return api.post(`/physio/patients/${encodeURIComponent(patientId)}/medical-history/documents`, body);
    },
    onSuccess: () => { setOpen(false); setFile(null); setCategory(''); setErrors({}); onSaved(); },
    onError: (error) => setErrors(errorsOf(error)),
  });
  const save = useMutation({
    mutationFn: async () => api.put(`/physio/patients/${encodeURIComponent(patientId)}/medical-history/documents/${encodeURIComponent(editing?.id ?? '')}`, { editFileName: stem, editCategory }),
    onSuccess: () => { setEditing(null); onSaved(); },
    onError: (error) => setErrors(errorsOf(error)),
  });
  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/patients/${encodeURIComponent(patientId)}/medical-history/documents/${encodeURIComponent(id)}`),
    onSuccess: onSaved,
  });
  const download = async (row: DocumentRow) => {
    const response = await api.get<{ url: string }>(`/physio/patients/${encodeURIComponent(patientId)}/medical-history/documents/${encodeURIComponent(row.id)}/url`);
    window.open(response.data.url, '_blank', 'noopener');
  };

  return (
    <div id="history-panel-documents" role="tabpanel">
      <div>
        <div>
          <p>{t('physio.patients_medical_history_page.documents')}</p>
          <Button variant="primary" type="button" onClick={() => setOpen(true)}>{t('physio.patients_medical_history_page.upload')}</Button>
        </div>
        {open && (
          <form onSubmit={(event) => upload.mutate(event)}>
            <Input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
            <FieldError errors={errors} name="uploadFile" />
            <Select value={category} onChange={(event) => setCategory(event.target.value)}>
              <option value="">{t('physio.patients_medical_history_page.category')}</option>
              {categories.map((item) => <option key={item} value={item}>{item}</option>)}
            </Select>
            <FieldError errors={errors} name="uploadCategory" />
            <div>
              <Button variant="primary" type="submit" busy={upload.isPending} busyLabel="Uploading…">{t('physio.patients_medical_history_page.upload_2')}</Button>
              <Button variant="ghost" type="button" onClick={() => setOpen(false)}>{t('physio.patients_medical_history_page.cancel')}</Button>
            </div>
          </form>
        )}
        {rows.length === 0 ? <EmptyState title={t('physio.patients_medical_history_page.no_documents_uploaded_yet')} /> : (
          <div>
            <table>
              <thead><tr><th>{t('physio.patients_medical_history_page.file')}</th><th>{t('physio.patients_medical_history_page.category')}</th><th>{t('physio.patients_medical_history_page.type')}</th><th>{t('physio.patients_medical_history_page.size')}</th><th>{t('physio.patients_medical_history_page.date')}</th><th /></tr></thead>
              <tbody>
                {rows.map((row) => (
                  <tr key={row.id}>
                    <td>{editing?.id === row.id ? <Input value={stem} onChange={(event) => setStem(event.target.value)} /> : row.file_name}</td>
                    <td>{editing?.id === row.id ? (
                      <Select value={editCategory} onChange={(event) => setEditCategory(event.target.value)}>
                        <option value="">{t('physio.patients_medical_history_page.category')}</option>
                        {categories.map((item) => <option key={item} value={item}>{item}</option>)}
                      </Select>
                    ) : (row.category ?? '—')}</td>
                    <td>{row.file_type ?? '—'}</td>
                    <td>{row.size}</td>
                    <td>{row.date ?? '—'}</td>
                    <td>
                      {editing?.id === row.id ? <RowSave busy={save.isPending} onSave={() => save.mutate()} onCancel={() => setEditing(null)} /> : (
                        <div>
                          <Button variant="secondary" type="button" aria-label={`Download ${row.file_name}`} onClick={() => void download(row)}><DownloadIcon /></Button>
                          <Button variant="secondary" type="button" aria-label={`Edit ${row.file_name}`} onClick={() => { setEditing(row); setStem(row.stem); setEditCategory(row.category ?? ''); }}><PencilIcon /></Button>
                          <Button variant="danger" type="button" aria-label={`Delete ${row.file_name}`} onClick={() => remove.mutate(row.id)}><Trash2Icon /></Button>
                        </div>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  
  );
}

function SectionShell({ id, heading, addLabel, onAdd, children }: { id: string; heading: string; addLabel: string; onAdd: () => void; children: ReactNode }) {
  return (
    <div id={`history-panel-${id}`} role="tabpanel" aria-labelledby={`history-tab-${id}`}>
      <div>
        <div>
          <p>{heading}</p>
          <Button variant="primary" type="button" onClick={onAdd}>{addLabel}</Button>
        </div>
        <div>{children}</div>
      </div>
    </div>
  
  );
}

function RowSave({ busy, onSave, onCancel }: { busy: boolean; onSave: () => void; onCancel: () => void }) {
  return (
    <div>
      <Button variant="primary" type="button" onClick={onSave} busy={busy} busyLabel="Saving…">{t('physio.patients_medical_history_page.save')}</Button>
      <Button variant="ghost" type="button" onClick={onCancel}>{t('physio.patients_medical_history_page.cancel')}</Button>
    </div>
  
  );
}

function RowActions({ label, onEdit, onDelete }: { label: string; onEdit: () => void; onDelete: () => void }) {
  return (
    <div>
      <Button variant="secondary" type="button" aria-label={`Edit ${label}`} onClick={onEdit}><PencilIcon /></Button>
      <Button variant="danger" type="button" aria-label={`Delete ${label}`} onClick={onDelete}><Trash2Icon /></Button>
    </div>
  
  );
}
