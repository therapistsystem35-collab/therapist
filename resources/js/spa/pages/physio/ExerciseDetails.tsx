import { useEffect, useState, type ReactNode } from 'react';
import { ArrowUpTrayIcon, BoltIcon, ChevronDownIcon, MapPinIcon, SignalIcon, WrenchScrewdriverIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { Breadcrumb } from '../../components/ui/Breadcrumb';
import { Icon } from '../../components/ui/Icon';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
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
type Usage = {
  rows: { id: string; patient_name: string; date: string | null; injury_title: string | null; injury_body_area: string | null; sets: number | null; reps: number | null; weight_label: string; duration_label: string; notes: string | null }[];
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
  const [overviewOpen, setOverviewOpen] = useState(true);
  const [galleryOpen, setGalleryOpen] = useState(true);
  const [usageOpen, setUsageOpen] = useState(true);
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
    queryFn: async () => (await api.get<{ data: Usage }>(`/physio/exercises/${encodeURIComponent(id)}/usage`, { params: { page, search: debounced, patient_id: patientId, injury_id: injuryId, date_preset: preset, date_from: from, date_to: to } })).data.data,
    enabled: id !== '',
  });
  const data = detail.data;
  usePageMeta({ title: data?.name || 'Exercise', breadcrumbs: [{ url: '/physio-dashboard/exercises', label: 'Exercises' }, { url: null, label: data?.name || 'Exercise details' }] });
  usePageStyles({ page: ['css/filament/Physio/Pages/exercises.css', 'css/filament/Physio/Pages/exercise-details.css'], bundles: physioBundleStyles('ExerciseDetails') });
  useEffect(() => { if (data) setFields(data.edit); }, [data]);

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
    onError: (error) => { setErrors(axiosFieldErrors(error)); toast({ title: axiosMessage(error), status: 'danger' }); },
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
    onSuccess: () => { setUploadOpen(false); setFile(null); toast({ title: 'Attachment uploaded', status: 'success' }); refresh(); },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });
  const dropDocument = useMutation({
    mutationFn: async (documentId: string) => api.delete(`/physio/exercises/${encodeURIComponent(id)}/documents/${encodeURIComponent(documentId)}`),
    onSuccess: () => { setRemoveDoc(null); refresh(); },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });

  if (!id || detail.isError) {
    return <p className="exercise-details-block__empty">Exercise not found.</p>;
  }
  if (!data || !fields) return null;

  const filtersActive = debounced !== '' || patientId !== '' || injuryId !== '' || preset !== 'all';
  const pages = usage.data ? Array.from({ length: usage.data.pagination.last_page }, (_, index) => index + 1).filter((number) => Math.abs(number - usage.data.pagination.current_page) <= 2) : [];

  return (
    <div className="exercise-details-page exercise-details-page--with-usage exercises-page">
      <Breadcrumb truncate items={[{ url: '/physio-dashboard/exercises', label: 'Exercises' }, { url: null, label: data.name || 'Exercise details' }]} />
      <header className="exercise-details-header">
        <div className="exercise-details-header-top">
          <p className="exercise-details-eyebrow">Exercise library</p>
          {(data.can_edit || data.can_delete) && (
            <div className="exercise-details-header-actions">
              {data.can_edit && <button type="button" className="exercise-details-edit-btn pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" onClick={() => { setErrors({}); setFields(data.edit); setEditing(true); }}><Icon name="pencil" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Edit</span></button>}
              {data.can_delete && <button type="button" className="exercise-details-delete-btn pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit" onClick={() => setDeleting(true)}><Icon name="trash" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Delete</span></button>}
            </div>
          )}
        </div>
        <div className="exercise-details-title-row">
          <h1 className="exercise-details-title">{data.name || dash}</h1>
          {data.is_default && <span className="exercise-details-library-badge exercise-details-library-badge--default">Default library</span>}
          {!data.is_default && !data.is_active && <span className="exercise-details-library-badge exercise-details-library-badge--inactive">Inactive</span>}
        </div>
      </header>

      <section className="exercise-details-overview" aria-labelledby="exercise-overview-heading">
        <SectionHead id="exercise-overview-heading" title="Exercise overview" lead="Key attributes, purpose, and how to perform this movement." open={overviewOpen} onToggle={() => setOverviewOpen((open) => !open)} controls="exercise-overview-body" label="Toggle exercise overview" />
        <div id="exercise-overview-body" className={`ed-section-collapse${overviewOpen ? ' ed-section-collapse--open' : ''}`} inert={!overviewOpen} role="region" aria-labelledby="exercise-overview-heading">
          <div className="ed-section-collapse__inner">
            <div className="exercise-details-section__body">
              <ul className="exercise-details-meta" aria-label="Exercise attributes">
                <Meta icon={<MapPinIcon className="size-4" />} label="Body area" value={data.body_area_label || dash} />
                <Meta icon={<SignalIcon className="size-4" />} label="Difficulty" value={data.difficulty_label || dash} />
                <Meta icon={<BoltIcon className="size-4" />} label="Target muscle" value={data.target_muscle_label || dash} />
                <Meta icon={<WrenchScrewdriverIcon className="size-4" />} label="Equipment" value={data.equipment_needed.trim() || dash} />
              </ul>
              <div className="exercise-details-overview__body">
                {data.video_url && <article className="exercise-details-block"><h3 className="exercise-details-block__title">Video</h3><a href={data.video_url} target="_blank" rel="noopener noreferrer" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue">Watch exercise video</a></article>}
                <article className="exercise-details-block"><h3 className="exercise-details-block__title">Description</h3>{data.desc.trim() ? <p className="exercise-details-block__text">{data.desc}</p> : <p className="exercise-details-block__empty">No description provided.</p>}</article>
                <article className="exercise-details-block exercise-details-block--flow">
                  <h3 className="exercise-details-block__title">Exercise flow</h3>
                  {data.instruction_steps.length > 1 ? <ol className="exercise-details-flow">{data.instruction_steps.map((step, index) => <li key={`${index}-${step}`} className="exercise-details-flow__step"><span className="exercise-details-flow__index" aria-hidden="true">{index + 1}</span><p className="exercise-details-flow__text">{step}</p></li>)}</ol> : data.instruction_steps.length === 1 ? <p className="exercise-details-block__text exercise-details-block__text--pre">{data.instruction_steps[0]}</p> : <p className="exercise-details-block__empty">No instructions provided.</p>}
                </article>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section className="exercise-details-gallery" aria-labelledby="exercise-gallery-heading">
        <div className="exercise-details-section__head">
          <button type="button" className="exercise-details-section__toggle" aria-expanded={galleryOpen} aria-controls="exercise-gallery-body" onClick={() => setGalleryOpen((open) => !open)}>
            <div className="exercise-details-gallery__intro"><h2 id="exercise-gallery-heading" className="exercise-details-gallery__title">Attachments</h2><p className="exercise-details-gallery__lead">Images, PDFs, and supporting documents (up to 5).</p></div>
          </button>
          <div className="exercise-details-section__actions">
            {data.can_edit && <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" onClick={() => { setGalleryOpen(true); setUploadOpen(true); }}><ArrowUpTrayIcon className="pcd-icon pcd-icon--sm" aria-hidden="true" /><span className="pcd-btn__label">Upload attachment</span></button>}
            <button type="button" className={`exercise-details-section__chevron${galleryOpen ? ' exercise-details-section__chevron--open' : ''}`} aria-expanded={galleryOpen} aria-controls="exercise-gallery-body" aria-label="Toggle attachments" onClick={() => setGalleryOpen((open) => !open)}><ChevronDownIcon className="pcd-icon pcd-icon--sm" /></button>
          </div>
        </div>
        <div id="exercise-gallery-body" className={`ed-section-collapse${galleryOpen ? ' ed-section-collapse--open' : ''}`} inert={!galleryOpen}>
          <div className="ed-section-collapse__inner"><div className="exercise-details-section__body"><div className="exercise-details-gallery__body">
            {data.documents.length === 0 ? <p className="exercise-details-block__empty">No attachments yet.</p> : (
              <div className="exercise-details-gallery__grid">
                {data.documents.map((document) => {
                  const category = document.category.toUpperCase();
                  const meta = document.file_size ? `${category} · ${document.file_size}` : category;
                  return (
                    <article key={document.id} className={`exercise-details-gallery__frame${document.is_image ? ' exercise-details-gallery__frame--image' : ''}${document.is_pdf ? ' exercise-details-gallery__frame--pdf' : ''}${!document.is_image && !document.is_pdf ? ' exercise-details-gallery__frame--document' : ''}`}>
                      <button type="button" className="exercise-details-gallery__open" onClick={() => setPreview(document)}>{document.is_image ? <img src={document.url} alt={`${data.name} demonstration image`} /> : <span>{document.file_name}</span>}</button>
                      <p className="exercise-details-gallery__meta">{meta}</p>
                      {data.can_edit && <button type="button" className="exercise-details-gallery__remove" onClick={() => setRemoveDoc(document)}>Remove</button>}
                    </article>
                  );
                })}
              </div>
            )}
          </div></div></div>
        </div>
      </section>

      <section className="exercise-details-session-usage" aria-labelledby="physio-session-usage-heading">
        <SectionHead id="physio-session-usage-heading" title="Session usage" lead="Workout session records for this exercise across your patients (injury therapist matches your account)." open={usageOpen} onToggle={() => setUsageOpen((open) => !open)} controls="exercise-session-usage-body" label="Toggle session usage" flush />
        <div id="exercise-session-usage-body" className={`ed-section-collapse${usageOpen ? ' ed-section-collapse--open' : ''}`} inert={!usageOpen}>
          <div className="ed-section-collapse__inner"><div className="exercise-details-section__body">
            <section className="exercises-filters physio-exercise-details__usage-filters" aria-label="Filter session usage">
              <div className="physio-exercise-details__usage-filters-row">
                <div className="filter-search physio-exercise-details__usage-search"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z" /></svg><input type="search" placeholder="Search patient or case name…" value={search} autoComplete="off" onChange={(event) => { setSearch(event.target.value); setPage(1); }} /></div>
                <label className="exercises-filters__field"><span className="exercises-filters__label">Patient</span><select className="filter-select" value={patientId} onChange={(event) => { setPatientId(event.target.value); setPage(1); }}><option value="">All patients</option>{usage.data?.patient_filter_options.map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}</select></label>
                <label className="exercises-filters__field"><span className="exercises-filters__label">Case</span><select className="filter-select" value={injuryId} onChange={(event) => { setInjuryId(event.target.value); setPage(1); }}><option value="">All cases</option>{usage.data?.injury_filter_options.map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}</select></label>
                <label className="exercises-filters__field"><span className="exercises-filters__label">Date</span><select className="filter-select" value={preset} onChange={(event) => { setPreset(event.target.value); setPage(1); }}><option value="all">All time</option><option value="7d">Last 7 days</option><option value="30d">Last 30 days</option><option value="90d">Last 90 days</option><option value="custom">Custom range</option></select></label>
              </div>
              {preset === 'custom' && <div className="exercises-filters__grid physio-exercise-details__usage-custom-dates"><label className="exercises-filters__field"><span className="exercises-filters__label">From</span><input type="date" className="filter-select" value={from} onChange={(event) => { setFrom(event.target.value); setPage(1); }} /></label><label className="exercises-filters__field"><span className="exercises-filters__label">To</span><input type="date" className="filter-select" value={to} onChange={(event) => { setTo(event.target.value); setPage(1); }} /></label></div>}
              {filtersActive && <div className="exercises-filters__foot"><button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--section-edit exercises-filters__clear" onClick={() => { setSearch(''); setPatientId(''); setInjuryId(''); setPreset('all'); setFrom(''); setTo(''); setPage(1); }}><span className="pcd-btn__label">Reset filters</span></button><p className="exercises-filters__summary">Filters active — page <strong>{usage.data?.pagination.current_page ?? 1}</strong> of <strong>{usage.data?.pagination.last_page ?? 1}</strong></p></div>}
            </section>
            {usage.isLoading && <p className="physio-exercise-details__usage-empty">Loading session usage…</p>}
            {!usage.isLoading && usage.data && usage.data.stats.total === 0 && !filtersActive && <p className="physio-exercise-details__usage-empty">This exercise is not used in any of your patients&apos; workout sessions yet.</p>}
            {!usage.isLoading && usage.data && usage.data.stats.total === 0 && filtersActive && <p className="physio-exercise-details__usage-empty">No rows match the current filters.</p>}
            {(usage.data?.rows.length ?? 0) > 0 && (
              <div className="physio-exercise-details__table-wrap">
                <table className="physio-exercise-details__table">
                  <thead><tr><th scope="col">Patient</th><th scope="col">Session date</th><th scope="col">Case</th><th scope="col">Sets</th><th scope="col">Reps</th><th scope="col">Weight</th><th scope="col">Duration</th><th scope="col">Notes</th></tr></thead>
                  <tbody>
                    {usage.data?.rows.map((row) => (
                      <tr key={row.id}>
                        <td data-label="Patient"><span className="physio-exercise-details__patient-name">{row.patient_name}</span></td>
                        <td data-label="Session date">{row.date || dash}</td>
                        <td data-label="Case"><span className="physio-exercise-details__case-title">{row.injury_title || dash}</span>{row.injury_body_area && <span className="physio-exercise-details__case-area">{row.injury_body_area}</span>}</td>
                        <td data-label="Sets">{row.sets ?? dash}</td>
                        <td data-label="Reps">{row.reps ?? dash}</td>
                        <td data-label="Weight">{row.weight_label}</td>
                        <td data-label="Duration">{row.duration_label}</td>
                        <td data-label="Notes" className="physio-exercise-details__notes-cell">{row.notes || dash}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            {(usage.data?.pagination.last_page ?? 1) > 1 && (
              <section className="physio-exercise-details__pagination" aria-label="Session usage pagination">
                <div className="physio-exercise-details__pagination-wrap">
                  <p className="physio-exercise-details__pagination-info">Showing <strong>{usage.data?.pagination.from}</strong>–<strong>{usage.data?.pagination.to}</strong> of <strong>{usage.data?.pagination.total.toLocaleString()}</strong></p>
                  <div className="physio-exercise-details__pagination-controls" role="navigation" aria-label="Page navigation">
                    <button type="button" className="physio-exercise-details__page-btn physio-exercise-details__page-btn--arrow" aria-label="Previous page" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}><ChevronDownIcon className="rotate-90" /></button>
                    {pages.map((number) => <button key={number} type="button" className={`physio-exercise-details__page-btn${number === page ? ' physio-exercise-details__page-btn--active' : ''}`} aria-current={number === page ? 'page' : undefined} onClick={() => setPage(number)}>{number}</button>)}
                    <button type="button" className="physio-exercise-details__page-btn physio-exercise-details__page-btn--arrow" aria-label="Next page" disabled={page >= (usage.data?.pagination.last_page ?? 1)} onClick={() => setPage((current) => current + 1)}><ChevronDownIcon className="-rotate-90" /></button>
                  </div>
                </div>
              </section>
            )}
          </div></div>
        </div>
      </section>

      <ExerciseFormModal idPrefix="physio-details-edit" fields={fields} onChange={setFields} options={data.catalog} legacy={data.legacy} errors={errors} busy={save.isPending} title="Edit exercise" subtitle="Update this exercise." dialogId="physio-exercise-details-edit" open={editing} onClose={() => setEditing(false)} submitLabel="Save changes" busyLabel="Saving…" onSubmit={() => save.mutate()} />
      <ConfirmModal title="Delete exercise?" subtitle={`Remove ${data.name} from your library.`} dialogId="physio-delete-exercise" open={deleting} locked={remove.isPending} onClose={() => setDeleting(false)} footer={<><button type="button" className="tm-btn tm-btn--cancel" disabled={remove.isPending} onClick={() => setDeleting(false)}>Cancel</button><button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => remove.mutate()}><BusyButton busy={remove.isPending} idleLabel="Delete exercise" busyLabel="Deleting…" /></button></>}>
        <p className="tm-confirm-text">This cannot be undone. Exercises already used in a session stay on those sessions and cannot be deleted.</p>
      </ConfirmModal>
      <FormModal title="Upload attachment" subtitle="PDF, JPEG, PNG, or WebP up to 20 MB." dialogId="physio-upload-exercise-document" open={uploadOpen} locked={upload.isPending} onClose={() => { if (!upload.isPending) setUploadOpen(false); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (!upload.isPending && event.currentTarget.reportValidity()) upload.mutate(); }}>
          <div className="tm-form-body"><div className="tm-field tm-field--full"><label htmlFor="physio-upload-file" className="tm-label">File <span className="tm-required">*</span></label><input id="physio-upload-file" type="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" className="tm-input" onChange={(event) => setFile(event.target.files?.[0] ?? null)} /></div></div>
          <div className="tm-footer"><button type="button" className="tm-btn tm-btn--cancel" disabled={upload.isPending} onClick={() => setUploadOpen(false)}>Cancel</button><button type="submit" className="tm-btn tm-btn--primary" disabled={upload.isPending}><BusyButton busy={upload.isPending} idleLabel="Upload" busyLabel="Uploading…" /></button></div>
        </form>
      </FormModal>
      <ConfirmModal title="Remove attachment?" subtitle={removeDoc?.file_name ?? ''} dialogId="physio-delete-exercise-document" open={removeDoc !== null} locked={dropDocument.isPending} onClose={() => setRemoveDoc(null)} footer={<><button type="button" className="tm-btn tm-btn--cancel" onClick={() => setRemoveDoc(null)}>Cancel</button><button type="button" className="tm-btn tm-btn--danger" disabled={dropDocument.isPending} onClick={() => removeDoc && dropDocument.mutate(removeDoc.id)}><BusyButton busy={dropDocument.isPending} idleLabel="Remove" busyLabel="Removing…" /></button></>} />
      <FormModal title={preview?.file_name ?? 'Attachment'} dialogId="physio-exercise-attachment" open={preview !== null} onClose={() => setPreview(null)}>
        {preview?.is_image ? <img src={preview.url} alt={preview.file_name} /> : <a href={preview?.url} target="_blank" rel="noopener noreferrer">{preview?.file_name}</a>}
      </FormModal>
    </div>
  );
}

function Meta({ icon, label, value }: { icon: ReactNode; label: string; value: string }) {
  return <li className="exercise-details-meta__item"><span className="exercise-details-meta__icon" aria-hidden="true">{icon}</span><span className="exercise-details-meta__copy"><span className="exercise-details-meta__label">{label}</span><span className="exercise-details-meta__value">{value}</span></span></li>;
}

function SectionHead({ id, title, lead, open, onToggle, controls, label, flush = false }: { id: string; title: string; lead: string; open: boolean; onToggle: () => void; controls: string; label: string; flush?: boolean }) {
  return (
    <div className={`exercise-details-section__head${flush ? ' exercise-details-section__head--flush' : ''}`}>
      <button type="button" className="exercise-details-section__toggle" aria-expanded={open} aria-controls={controls} onClick={onToggle}>
        <div className="exercise-details-overview__intro"><h2 id={id} className={flush ? 'exercise-details-session-usage__title' : 'exercise-details-overview__title'}>{title}</h2><p className={flush ? 'exercise-details-session-usage__lead' : 'exercise-details-overview__lead'}>{lead}</p></div>
      </button>
      <button type="button" className={`exercise-details-section__chevron${open ? ' exercise-details-section__chevron--open' : ''}`} aria-expanded={open} aria-controls={controls} aria-label={label} onClick={onToggle}><ChevronDownIcon className="pcd-icon pcd-icon--sm" /></button>
    </div>
  );
}
