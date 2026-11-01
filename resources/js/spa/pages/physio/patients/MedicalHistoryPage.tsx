import { useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import axios from 'axios';
import { ArrowDownTrayIcon, PencilIcon, TrashIcon } from '@heroicons/react/24/outline';
import { BusyButton } from '../../../components/loading/BusyButton';
import { Breadcrumb } from '../../../components/ui/Breadcrumb';
import { EmptyState } from '../../../components/ui/EmptyState';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { PanelLink } from '../../../lib/navigation/PanelLink';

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

  return message ? <p className="mh-field-error">{message}</p> : null;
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
  const refresh = () => queryClient.invalidateQueries({ queryKey: queryKeys.physio.medicalHistory(patientId) });

  if (patientId === '') {
    return <p className="mh-title">Choose a patient.</p>;
  }

  return (
    <div className="mh-page">
      <Breadcrumb truncate items={[{ label: 'Patients', url: '/physio-dashboard/patients' }, { label: data?.name || 'Patient', url: `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}` }, { label: 'Health Profile', url: null }]} />
      <div className="patient-mobile-context">
        <p className="patient-mobile-context__name">{data?.name}</p>
        <nav className="patient-mobile-record-nav" aria-label="Patient record sections">
          <PanelLink to={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`}>Overview</PanelLink>
          <PanelLink to={`/physio-dashboard/patients/medical-history?patient_id=${encodeURIComponent(patientId)}`} aria-current="page">History</PanelLink>
          <PanelLink to={`/physio-dashboard/patients/subjective-info?patient_id=${encodeURIComponent(patientId)}`}>Intake</PanelLink>
          <PanelLink to={`/physio-dashboard/patients/appointments?patient_id=${encodeURIComponent(patientId)}`}>Visits</PanelLink>
        </nav>
      </div>
      <p className="mh-title">Health Profile</p>
      <nav className="mh-tabs" role="tablist" aria-label="Medical history sections">
        {TABS.map((item) => (
          <button
            key={item.id}
            type="button"
            role="tab"
            id={`mh-tab-${item.id}`}
            className={`mh-tab${tab === item.id ? ' mh-tab--active' : ''}`}
            aria-selected={tab === item.id}
            aria-controls={`mh-panel-${item.id}`}
            onClick={() => setTab(item.id)}
          >
            {item.label}
          </button>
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
    <div id={`mh-panel-${panelId}`} className="mh-tab-panel" role="tabpanel" aria-labelledby={`mh-tab-${panelId}`}>
      <div className="mh-card">
        <div className="mh-card-head">
          <p className="mh-section-label">{heading}</p>
          <button type="button" className="mh-btn-primary" onClick={() => { setAdding(true); setEditing(null); setForm({ name: '', since: '', notes: '' }); }}>{addLabel}</button>
        </div>
        <div className="mh-table-wrap">
          <table className="patient-mobile-table mh-table">
            <thead>
              <tr>
                <th className="w-10">#</th>
                <th className="w-[180px]">{nameLabel}</th>
                <th className="w-[140px]">Since</th>
                <th>Notes</th>
                <th className="w-[190px]" />
              </tr>
            </thead>
            <tbody>
              {adding && (
                <EditNamedRow index={rows.length + 1} form={form} setForm={setForm} errors={errors} names={storeFields} busy={save.isPending} onSave={() => save.mutate()} onCancel={() => { setAdding(false); setErrors({}); }} />
              )}
              {rows.map((row, index) => editing === row.id ? (
                <EditNamedRow key={row.id} index={index + 1} form={form} setForm={setForm} errors={errors} names={editFields} busy={save.isPending} onSave={() => save.mutate()} onCancel={() => { setEditing(null); setErrors({}); }} />
              ) : deleting === row.id ? (
                <tr key={row.id} className="bg-red-50/80 dark:bg-red-950/20">
                  <td colSpan={4} className="text-red-600 dark:text-red-400 text-[13px]">Delete this record? This cannot be undone.</td>
                  <td>
                    <div className="pcd-row-actions">
                      <button type="button" className="pcd-btn pcd-btn--danger-solid pcd-btn--compact" onClick={() => remove.mutate(row.id)}><BusyButton idleLabel="Delete" busyLabel="Deleting…" busy={remove.isPending} /></button>
                      <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--compact" onClick={() => setDeleting(null)}>Cancel</button>
                    </div>
                  </td>
                </tr>
              ) : (
                <tr key={row.id}>
                  <td className="text-gray-500 dark:text-gray-400" data-label="#">{index + 1}</td>
                  <td data-label={nameLabel}>{row.name}</td>
                  <td data-label="Since">{row.since_label ?? '—'}</td>
                  <td data-label="Notes">{row.notes ? <span className="mh-notes-preview" title={row.notes}>{row.notes}</span> : <span className="mh-notes-preview mh-notes-preview--empty">—</span>}</td>
                  <td data-label="Actions">
                    <div className="pcd-row-actions">
                      <button type="button" className="pcd-icon-btn pcd-icon-btn--edit" aria-label={`Edit ${row.name}`} onClick={() => { setEditing(row.id); setAdding(false); setForm({ name: row.name, since: row.since ?? '', notes: row.notes ?? '' }); }}><PencilIcon className="pcd-icon" /></button>
                      <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label={`Delete ${row.name}`} onClick={() => setDeleting(row.id)}><TrashIcon className="pcd-icon" /></button>
                    </div>
                  </td>
                </tr>
              ))}
              {rows.length === 0 && !adding && (
                <tr><td colSpan={5} className="mh-empty-row"><EmptyState title={empty} size="compact" /></td></tr>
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
    <tr className="bg-gray-50/80 dark:bg-white/[0.03]">
      <td className="text-gray-500 dark:text-gray-400">{index}</td>
      <td>
        <div className="mh-field-stack">
          <input type="text" className="mh-inp" value={form.name} placeholder="Name" onChange={(event) => setForm({ ...form, name: event.target.value })} />
          <FieldError errors={errors} name={names[0]} />
        </div>
      </td>
      <td>
        <input type="date" className="mh-inp" value={form.since} onChange={(event) => setForm({ ...form, since: event.target.value })} />
        <FieldError errors={errors} name={names[1]} />
      </td>
      <td>
        <textarea rows={2} className="mh-inp mh-notes" value={form.notes} placeholder="Notes" onChange={(event) => setForm({ ...form, notes: event.target.value })} />
        <FieldError errors={errors} name={names[2]} />
      </td>
      <td>
        <div className="pcd-row-actions">
          <button type="button" className="pcd-btn pcd-btn--primary-sm pcd-btn--compact" onClick={onSave}><BusyButton idleLabel="Save" busyLabel="Saving…" busy={busy} /></button>
          <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--compact" onClick={onCancel}>Cancel</button>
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
      <table className="patient-mobile-table mh-table mh-table--rehab">
        <thead><tr><th>#</th><th>Condition</th><th>Treatment type</th><th>Duration</th><th>Clinic / facility</th><th>Notes</th><th /></tr></thead>
        <tbody>
          {(adding || editing) && (
            <tr>
              <td />
              <td><input className="mh-inp" value={form.condition} placeholder="Condition *" onChange={(event) => setForm({ ...form, condition: event.target.value })} /><FieldError errors={errors} name={editing ? 'editForm_condition' : 'form_condition'} /></td>
              <td><input className="mh-inp" value={form.treatment} placeholder="Treatment type" onChange={(event) => setForm({ ...form, treatment: event.target.value })} /></td>
              <td><input className="mh-inp" value={form.duration} placeholder="Duration" onChange={(event) => setForm({ ...form, duration: event.target.value })} /></td>
              <td><input className="mh-inp" value={form.clinic} placeholder="Clinic / facility" onChange={(event) => setForm({ ...form, clinic: event.target.value })} /></td>
              <td><textarea className="mh-inp mh-notes" rows={2} value={form.notes} placeholder="Notes" onChange={(event) => setForm({ ...form, notes: event.target.value })} /></td>
              <td><RowSave busy={save.isPending} onSave={() => save.mutate()} onCancel={() => { setAdding(false); setEditing(null); }} /></td>
            </tr>
          )}
          {rows.map((row, index) => (
            <tr key={row.id}>
              <td data-label="#">{index + 1}</td>
              <td data-label="Condition">{row.condition}</td>
              <td data-label="Treatment type">{row.treatment_type ?? '—'}</td>
              <td data-label="Duration">{row.duration ?? '—'}</td>
              <td data-label="Clinic / facility">{row.clinic ?? '—'}</td>
              <td data-label="Notes">{row.notes ?? '—'}</td>
              <td><RowActions label={row.condition} onEdit={() => { setEditing(row.id); setAdding(false); setForm({ condition: row.condition, treatment: row.treatment_type ?? '', duration: row.duration ?? '', clinic: row.clinic ?? '', notes: row.notes ?? '' }); }} onDelete={() => remove.mutate(row.id)} /></td>
            </tr>
          ))}
          {rows.length === 0 && !adding && <tr><td colSpan={7} className="mh-empty-row"><EmptyState title="No rehab records yet" size="compact" /></td></tr>}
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
      <table className="patient-mobile-table mh-table">
        <thead><tr><th>#</th><th>Surgery</th><th>Date</th><th>Hospital</th><th>Surgeon</th><th>Notes</th><th /></tr></thead>
        <tbody>
          {(adding || editing) && (
            <tr>
              <td />
              <td><input className="mh-inp" value={form.name} placeholder="Surgery name *" onChange={(event) => setForm({ ...form, name: event.target.value })} /><FieldError errors={errors} name={editing ? 'editForm_surgery_name' : 'form_surgery_name'} /></td>
              <td><input type="date" className="mh-inp" value={form.date} onChange={(event) => setForm({ ...form, date: event.target.value })} /></td>
              <td><input className="mh-inp" value={form.hospital} placeholder="Hospital" onChange={(event) => setForm({ ...form, hospital: event.target.value })} /></td>
              <td><input className="mh-inp" value={form.surgeon} placeholder="Surgeon" onChange={(event) => setForm({ ...form, surgeon: event.target.value })} /></td>
              <td><textarea className="mh-inp mh-notes" rows={2} value={form.notes} onChange={(event) => setForm({ ...form, notes: event.target.value })} /></td>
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
          {rows.length === 0 && !adding && <tr><td colSpan={7} className="mh-empty-row"><EmptyState title="No surgical records yet" size="compact" /></td></tr>}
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
      <table className="patient-mobile-table mh-table">
        <thead><tr><th>#</th><th>Chronic medication</th><th>Dosage</th><th>Frequency</th><th>Start</th><th>End</th><th /></tr></thead>
        <tbody>
          {(adding || editing) && (
            <tr>
              <td />
              <td><input className="mh-inp" value={form.name} placeholder="Chronic medication name *" onChange={(event) => setForm({ ...form, name: event.target.value })} /><FieldError errors={errors} name={editing ? 'medEditForm_name' : 'medForm_name'} /></td>
              <td><input className="mh-inp" value={form.dosage} placeholder="Dosage" onChange={(event) => setForm({ ...form, dosage: event.target.value })} /></td>
              <td><input className="mh-inp" value={form.frequency} placeholder="Frequency" onChange={(event) => setForm({ ...form, frequency: event.target.value })} /></td>
              <td><input type="date" className="mh-inp" value={form.start} onChange={(event) => setForm({ ...form, start: event.target.value })} /></td>
              <td><input type="date" className="mh-inp" value={form.end} onChange={(event) => setForm({ ...form, end: event.target.value })} /><FieldError errors={errors} name={editing ? 'medEditForm_end_date' : 'medForm_end_date'} /></td>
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
          {rows.length === 0 && !adding && <tr><td colSpan={7} className="mh-empty-row"><EmptyState title="No medications yet" description="Chronic medication records will appear here." size="compact" /></td></tr>}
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
    <div id="mh-panel-documents" className="mh-tab-panel" role="tabpanel">
      <div className="mh-card">
        <div className="mh-card-head">
          <p className="mh-section-label">Documents</p>
          <button type="button" className="mh-btn-primary" onClick={() => setOpen(true)}>+ Upload</button>
        </div>
        {open && (
          <form className="mh-field-stack" onSubmit={(event) => upload.mutate(event)}>
            <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
            <FieldError errors={errors} name="uploadFile" />
            <select className="mh-inp" value={category} onChange={(event) => setCategory(event.target.value)}>
              <option value="">Category</option>
              {categories.map((item) => <option key={item} value={item}>{item}</option>)}
            </select>
            <FieldError errors={errors} name="uploadCategory" />
            <div className="pcd-row-actions">
              <button type="submit" className="pcd-btn pcd-btn--primary-sm pcd-btn--compact"><BusyButton idleLabel="Upload" busyLabel="Uploading…" busy={upload.isPending} /></button>
              <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--compact" onClick={() => setOpen(false)}>Cancel</button>
            </div>
          </form>
        )}
        {rows.length === 0 ? <EmptyState title="No documents uploaded yet." /> : (
          <div className="mh-table-wrap">
            <table className="patient-mobile-table mh-table">
              <thead><tr><th>File</th><th>Category</th><th>Type</th><th>Size</th><th>Date</th><th /></tr></thead>
              <tbody>
                {rows.map((row) => (
                  <tr key={row.id}>
                    <td>{editing?.id === row.id ? <input className="mh-inp" value={stem} onChange={(event) => setStem(event.target.value)} /> : row.file_name}</td>
                    <td>{editing?.id === row.id ? (
                      <select className="mh-inp" value={editCategory} onChange={(event) => setEditCategory(event.target.value)}>
                        <option value="">Category</option>
                        {categories.map((item) => <option key={item} value={item}>{item}</option>)}
                      </select>
                    ) : (row.category ?? '—')}</td>
                    <td className="uppercase">{row.file_type ?? '—'}</td>
                    <td>{row.size}</td>
                    <td>{row.date ?? '—'}</td>
                    <td>
                      {editing?.id === row.id ? <RowSave busy={save.isPending} onSave={() => save.mutate()} onCancel={() => setEditing(null)} /> : (
                        <div className="pcd-row-actions">
                          <button type="button" className="pcd-icon-btn pcd-icon-btn--download" aria-label={`Download ${row.file_name}`} onClick={() => void download(row)}><ArrowDownTrayIcon className="pcd-icon" /></button>
                          <button type="button" className="pcd-icon-btn pcd-icon-btn--edit" aria-label={`Edit ${row.file_name}`} onClick={() => { setEditing(row); setStem(row.stem); setEditCategory(row.category ?? ''); }}><PencilIcon className="pcd-icon" /></button>
                          <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label={`Delete ${row.file_name}`} onClick={() => remove.mutate(row.id)}><TrashIcon className="pcd-icon" /></button>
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
    <div id={`mh-panel-${id}`} className="mh-tab-panel" role="tabpanel" aria-labelledby={`mh-tab-${id}`}>
      <div className="mh-card">
        <div className="mh-card-head">
          <p className="mh-section-label">{heading}</p>
          <button type="button" className="mh-btn-primary" onClick={onAdd}>{addLabel}</button>
        </div>
        <div className="mh-table-wrap">{children}</div>
      </div>
    </div>
  );
}

function RowSave({ busy, onSave, onCancel }: { busy: boolean; onSave: () => void; onCancel: () => void }) {
  return (
    <div className="pcd-row-actions">
      <button type="button" className="pcd-btn pcd-btn--primary-sm pcd-btn--compact" onClick={onSave}><BusyButton idleLabel="Save" busyLabel="Saving…" busy={busy} /></button>
      <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--compact" onClick={onCancel}>Cancel</button>
    </div>
  );
}

function RowActions({ label, onEdit, onDelete }: { label: string; onEdit: () => void; onDelete: () => void }) {
  return (
    <div className="pcd-row-actions">
      <button type="button" className="pcd-icon-btn pcd-icon-btn--edit" aria-label={`Edit ${label}`} onClick={onEdit}><PencilIcon className="pcd-icon" /></button>
      <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label={`Delete ${label}`} onClick={onDelete}><TrashIcon className="pcd-icon" /></button>
    </div>
  );
}
