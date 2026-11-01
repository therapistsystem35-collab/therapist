import { useState, type CSSProperties } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { BusyButton } from '../../../components/loading/BusyButton';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { EmptyState } from '../../../components/ui/EmptyState';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { PanelLink } from '../../../lib/navigation/PanelLink';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { toast } from '../../../lib/toast/toast';

type Point = { x: number; y: number; severity: string };
type SessionCard = { id: string; date: string | null; date_label: string; duration: number | null; pain_before: number | null; pain_after: number | null };
type Entry = { id: string; name: string; filled: boolean };
type CasePayload = {
  patient_id: string;
  case_id: string;
  patient_name: string;
  title: string;
  closed: boolean;
  status: string;
  status_label: string;
  injury_type: string | null;
  cause: string | null;
  diagnose: string | null;
  severity: string | null;
  severity_label: string | null;
  body_area: string | null;
  injury_date_label: string | null;
  end_date_label: string | null;
  notes: string | null;
  discharge_summary: string | null;
  assessment_completed: boolean;
  body_areas: string[];
  referral: { label: string; value: string }[];
  referral_form: { reffered_by: string | null; referred_date: string | null; note: string | null; pmh: string | null; family_history: string | null; general_health_status: string | null; referral_medication: string | null; diagnosis: string | null };
  activities: { label: string; value: string | null }[];
  activities_form: { personal: string | null; work: string | null; leisure: string | null; devices: string | null };
  pain_points: Point[];
  sessions: SessionCard[];
  assessments: Entry[];
  assignable_templates: { id: string; name: string }[];
  links: { profile: string; documents: string; patients: string };
  brief_enabled: boolean;
  usage: { used: number; limit: number; remaining: number; percent: number; enabled: boolean };
};
type SessionPayload = {
  id: string;
  date: string;
  date_label: string;
  duration: number | null;
  pain_before: number | null;
  pain_after: number | null;
  progression: string | null;
  notes: string | null;
  feedback: string | null;
  treatment: string | null;
  closed: boolean;
  exercises: { id: string; name: string; sets: number | null; reps: number | null; notes: string | null }[];
  templates: Entry[];
  payment: { total: string; count: number };
};
type BriefPayload = {
  status: string;
  failed_message: string;
  can_generate: boolean;
  generate_label: string;
  generate_busy_label: string;
  sections_en: { heading?: string; body?: string; lines?: string[] }[];
  at_limit: boolean;
  usage: CasePayload['usage'];
  history: { id: string; when: string; preview: string }[];
};
type ExerciseCard = { id: string; name: string };

function markerStyle(point: Point): CSSProperties {
  return { '--pm-left': `${point.x * 100}%`, '--pm-top': `${point.y * 100}%` } as CSSProperties;
}

export function CaseDetailPage() {
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const sessionId = params.get('session_id') ?? '';
  const [tab, setTab] = useState<'main' | 'sessions' | 'assessments'>('main');
  const [modal, setModal] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [points, setPoints] = useState<Point[]>([]);
  const [severity, setSeverity] = useState('mild');
  const [notes, setNotes] = useState('');
  const [referral, setReferral] = useState({ reffered_by: '', referred_date: '', note: '', pmh: '', family_history: '', general_health_status: '', referral_medication: '', diagnosis: '' });
  const [activities, setActivities] = useState({ personal: '', work: '', leisure: '', devices: '' });
  const [discharge, setDischarge] = useState('');
  const [info, setInfo] = useState({ diagnose: '', injury_type: '', cause: '', status: 'active', severity: '', body_area: '' });
  const [sessionForm, setSessionForm] = useState({ date: '', duration: '45', pain_before: '0', pain_after: '0', notes: '' });
  const [treatment, setTreatment] = useState('');
  const [exerciseId, setExerciseId] = useState('');
  const [amount, setAmount] = useState('');
  const [payDate, setPayDate] = useState('');
  const [templateId, setTemplateId] = useState('');
  const [deleteText, setDeleteText] = useState('');
  const [endDate, setEndDate] = useState('');
  const [briefOpen, setBriefOpen] = useState(false);

  const detail = useQuery({
    queryKey: queryKeys.physio.caseDetail(patientId, caseId),
    enabled: patientId !== '' && caseId !== '',
    queryFn: async () => (await api.get<CasePayload>(`/physio/patients/${encodeURIComponent(patientId)}/cases/${encodeURIComponent(caseId)}`)).data,
  });
  const session = useQuery({
    queryKey: queryKeys.physio.caseSession(patientId, caseId, sessionId),
    enabled: patientId !== '' && caseId !== '' && sessionId !== '',
    queryFn: async () => (await api.get<SessionPayload>(`/physio/patients/${encodeURIComponent(patientId)}/cases/${encodeURIComponent(caseId)}/sessions/${encodeURIComponent(sessionId)}`)).data,
  });
  const brief = useQuery({
    queryKey: queryKeys.physio.caseBrief(patientId, caseId),
    enabled: briefOpen && patientId !== '' && caseId !== '',
    queryFn: async () => (await api.get<BriefPayload>(`/physio/patients/${encodeURIComponent(patientId)}/cases/${encodeURIComponent(caseId)}/brief`)).data,
  });
  const exercises = useQuery({
    queryKey: queryKeys.physio.exercises({ page: 1, q: '', library_source: 'all', body_area: 'all', target_muscle: 'all', difficulty: 'all', active_status: 'active', sort: 'name' }),
    enabled: modal === 'exercise',
    queryFn: async () => (await api.get<{ data: ExerciseCard[] }>('/physio/exercises?active_status=active')).data,
  });

  const data = detail.data;
  usePageMeta({ title: data?.title ?? 'Case' });

  function base() {
    return `/physio/patients/${encodeURIComponent(patientId)}/cases/${encodeURIComponent(caseId)}`;
  }

  function saved(message: string) {
    toast({ title: message, status: 'success' });
    setErrors({});
    setModal(null);
    void queryClient.invalidateQueries({ queryKey: queryKeys.physio.caseDetail(patientId, caseId) });
    if (sessionId !== '') {
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.caseSession(patientId, caseId, sessionId) });
    }
  }

  function failed(error: unknown) {
    setErrors(axiosFieldErrors(error));
    toast({ title: axiosMessage(error), status: 'danger' });
  }

  const mutate = useMutation({
    mutationFn: async (action: { method: 'post' | 'put' | 'delete'; path: string; body?: object }) =>
      (await api.request<{ data?: { message?: string; id?: string; redirect?: string } }>({ method: action.method, url: action.path, data: action.body })).data,
    onSuccess: (result, action) => {
      const message = result.data?.message ?? 'Saved.';
      if (result.data?.redirect) {
        toast({ title: message, status: 'success' });
        navigate(result.data.redirect);
        return;
      }
      if (result.data?.id && action.path.endsWith('/sessions')) {
        setParams((current) => {
          const next = new URLSearchParams(current);
          next.set('session_id', result.data?.id ?? '');
          return next;
        });
        setTab('sessions');
      }
      saved(message);
    },
    onError: failed,
  });

  function selectSession(id: string) {
    setParams((current) => {
      const next = new URLSearchParams(current);
      if (current.get('session_id') === id) {
        next.delete('session_id');
      } else {
        next.set('session_id', id);
      }
      return next;
    });
    setTab('sessions');
  }

  if (!data) {
    return <p className="pcd-case-info-hint">{detail.isError ? 'This case could not be opened.' : 'Loading case…'}</p>;
  }

  const filledActivities = data.activities.filter((field) => field.value);

  return (
    <div className="cd-page-stack">
      <header className="pcd-page-header">
        <h1 className="pcd-page-title text-xl! md:text-2xl!">{data.title}</h1>
        <div className="pcd-header-actions">
          <button type="button" className="pcd-btn pcd-btn--primary" disabled={data.closed} onClick={() => { setSessionForm({ date: new Date().toISOString().slice(0, 10), duration: '45', pain_before: '0', pain_after: '0', notes: '' }); setModal('session'); }}>Add session</button>
          <PanelLink to={`${data.links.documents}${data.closed ? '' : '&action=upload'}`} className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit">Upload doc</PanelLink>
          {data.brief_enabled ? <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue" onClick={() => setBriefOpen(true)}>Case brief</button> : null}
        </div>
      </header>
      <nav className="pcd-record-nav" aria-label="Patient record">
        <PanelLink to={data.links.profile}>Overview</PanelLink>
        <a href={`/physio-dashboard/patients/case?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}`} aria-current="page">Case</a>
        <PanelLink to={data.links.documents}>Files</PanelLink>
      </nav>
      <nav className="pcd-tabs" role="tablist" aria-label="Case detail sections">
        {(['main', 'sessions', 'assessments'] as const).map((key) => (
          <button key={key} type="button" role="tab" id={`pcd-tab-${key}`} className={`pcd-tab${tab === key ? ' pcd-tab--active' : ''}`} aria-selected={tab === key} onClick={() => setTab(key)}>
            {key === 'main' ? 'Main' : key === 'sessions' ? 'Sessions' : 'Assessments'}
          </button>
        ))}
      </nav>

      {tab === 'main' ? (
        <div id="pcd-tab-panel-main" className="pcd-tab-panel" role="tabpanel">
          <section id="case-info-section" className="pcd-case-info-section" aria-label="Case info">
            <div className="pcd-case-facts" role="list">
              <Fact label="Case type" value={data.injury_type} />
              <Fact label="Cause" value={data.cause} />
              <div className="pcd-case-fact pcd-case-fact--diagnosis" role="listitem">
                <span className="pcd-case-fact__k">Diagnosis</span>
                {data.diagnose ? <span className="pcd-case-fact__v pcd-case-fact__v--pre">{data.diagnose}</span> : <span className="pcd-case-fact__v is-empty">No diagnosis yet</span>}
                {!data.assessment_completed && !data.diagnose ? <p className="pcd-case-info-hint">Assign and fill a physical examination template first, then write the diagnosis here.</p> : null}
              </div>
              <Fact label="Status" value={data.status_label} />
              <Fact label="Severity" value={data.severity_label} />
              <Fact label="Body area" value={data.body_area} />
              <div className="pcd-case-fact" role="listitem">
                <span className="pcd-case-fact__k">Timeline</span>
                <span className="pcd-case-fact__v">{data.injury_date_label ?? '—'}{data.end_date_label ? <><span className="pcd-case-fact__sep">→</span> {data.end_date_label}</> : <><span className="pcd-case-fact__sep">·</span> <span className="pcd-meta-line__ongoing">Ongoing</span></>}</span>
              </div>
            </div>
            <div className="pcd-case-notes-grid">
              <Block title="Notes" text={data.notes} empty="No notes yet" onEdit={data.closed ? undefined : () => { setNotes(data.notes ?? ''); setModal('notes'); }} />
              <Block title="Referral" text={data.referral.map((field) => `${field.label}: ${field.value}`).join('\n') || null} empty="No referral details" onEdit={data.closed ? undefined : () => { setReferral({ reffered_by: data.referral_form.reffered_by ?? '', referred_date: data.referral_form.referred_date ?? '', note: data.referral_form.note ?? '', pmh: data.referral_form.pmh ?? '', family_history: data.referral_form.family_history ?? '', general_health_status: data.referral_form.general_health_status ?? '', referral_medication: data.referral_form.referral_medication ?? '', diagnosis: data.referral_form.diagnosis ?? '' }); setModal('referral'); }} />
              <Block title="Activities" text={filledActivities.map((field) => `${field.label}:\n${field.value}`).join('\n\n') || null} empty="No activities recorded" onEdit={data.closed ? undefined : () => { setActivities({ personal: data.activities_form.personal ?? '', work: data.activities_form.work ?? '', leisure: data.activities_form.leisure ?? '', devices: data.activities_form.devices ?? '' }); setModal('activities'); }} />
              <Block title="Discharge summary" text={data.discharge_summary} empty="No discharge summary" onEdit={data.closed ? undefined : () => { setDischarge(data.discharge_summary ?? ''); setModal('discharge'); }} />
            </div>
            <button type="button" className="pcd-pain-map-thumb" onClick={() => { setPoints(data.pain_points); setModal('pain'); }}>
              <PainImage variant="thumb" points={data.pain_points} alt="Pain map thumbnail" />
              <span>{data.pain_points.length} point{data.pain_points.length === 1 ? '' : 's'}</span>
            </button>
            <div className="pcd-header-actions">
              {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => { setInfo({ diagnose: data.diagnose ?? '', injury_type: data.injury_type ?? '', cause: data.cause ?? '', status: data.status === 'on_hold' ? 'on_hold' : 'active', severity: data.severity ?? '', body_area: data.body_area ?? '' }); setModal('info'); }}>Edit case</button> : null}
              {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => { setEndDate(new Date().toISOString().slice(0, 10)); setModal('close'); }}>Close case</button> : <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => mutate.mutate({ method: 'post', path: `${base()}/reopen` })}>Reopen case</button>}
              {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => { setDeleteText(''); setModal('delete'); }}>Delete case</button> : null}
            </div>
          </section>
        </div>
      ) : null}

      {tab === 'sessions' ? (
        <div id="pcd-tab-panel-sessions" className="pcd-tab-panel" role="tabpanel">
          {data.sessions.length === 0 ? <EmptyState title="No sessions yet" description="Add a session to record treatment, exercises, and payment." /> : (
            <div className="pcd-session-carousel">
              {data.sessions.map((card) => (
                <button key={card.id} type="button" className={`pcd-session-card${card.id === sessionId ? ' is-selected' : ''}`} onClick={() => selectSession(card.id)}>
                  <span className="pcd-session-card__date">{card.date_label}</span>
                  <span>{card.duration ? `${card.duration} min` : ''}{card.pain_before !== null || card.pain_after !== null ? ` · Pain ${card.pain_before ?? '—'}→${card.pain_after ?? '—'}` : ''}</span>
                </button>
              ))}
            </div>
          )}
          {session.data ? (
            <section className="pcd-session-panel" aria-label="Session">
              <h2 className="pcd-page-title">{session.data.date_label}</h2>
              <div className="pcd-case-block">
                <p className="pcd-case-block__label">Treatment</p>
                {session.data.treatment ? <p className="pcd-case-fact__v pcd-case-fact__v--pre">{session.data.treatment}</p> : <p className="pcd-case-fact__v is-empty">No treatment notes</p>}
                {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => { setTreatment(session.data?.treatment ?? ''); setModal('treatment'); }}>Edit treatment</button> : null}
              </div>
              <div className="pcd-case-block">
                <p className="pcd-case-block__label">Exercises</p>
                {session.data.exercises.length === 0 ? <EmptyState size="compact" title="No exercises logged" description="Add an exercise to this session." /> : (
                  <ul>{session.data.exercises.map((row) => <li key={row.id}>{row.name}{row.sets ? ` · ${row.sets} sets` : ''}{row.reps ? ` · ${row.reps} reps` : ''}</li>)}</ul>
                )}
                {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setModal('exercise')}>Add exercise</button> : null}
              </div>
              <div className="pcd-case-block">
                <p className="pcd-case-block__label">Templates</p>
                {session.data.templates.length === 0 ? <p className="pcd-case-fact__v is-empty">No templates assigned</p> : (
                  <ul>{session.data.templates.map((row) => <li key={row.id}>{row.name} · {row.filled ? 'Filled' : 'Pending'}</li>)}</ul>
                )}
                {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setModal('template')}>Assign template</button> : null}
              </div>
              <div className="pcd-case-block">
                <p className="pcd-case-block__label">Payment</p>
                <p>{session.data.payment.total} · {session.data.payment.count} payment{session.data.payment.count === 1 ? '' : 's'}</p>
                {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => { setAmount(''); setPayDate(session.data?.date ?? ''); setModal('payment'); }}>Record payment</button> : null}
              </div>
              {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => { setDeleteText(''); setModal('delete-session'); }}>Delete session</button> : null}
            </section>
          ) : null}
        </div>
      ) : null}

      {tab === 'assessments' ? (
        <div id="pcd-tab-panel-assessments" className="pcd-tab-panel" role="tabpanel">
          {data.assessments.length === 0 ? <EmptyState title="No assessments yet" description="Assign a case template to start an assessment." /> : (
            <ul>{data.assessments.map((row) => <li key={row.id}>{row.name} · {row.filled ? 'Done' : 'Pending'}</li>)}</ul>
          )}
          {!data.closed ? <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setModal('case-template')}>Assign template</button> : null}
        </div>
      ) : null}

      <FormModal title="Add session" open={modal === 'session'} dialogId="add-session" locked={mutate.isPending} onClose={() => setModal(null)}>
        <label htmlFor="session-date">Date</label>
        <input id="session-date" type="date" className="tm-input" value={sessionForm.date} onChange={(event) => setSessionForm({ ...sessionForm, date: event.target.value })} />
        {errors.sessionForm_date ? <p className="tm-error" role="alert">{errors.sessionForm_date}</p> : null}
        <label htmlFor="session-duration">Duration (minutes)</label>
        <input id="session-duration" className="tm-input" value={sessionForm.duration} onChange={(event) => setSessionForm({ ...sessionForm, duration: event.target.value })} />
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions`, body: { sessionForm_date: sessionForm.date, sessionForm_duration: sessionForm.duration === '' ? null : Number(sessionForm.duration), sessionForm_pain_before: Number(sessionForm.pain_before), sessionForm_pain_after: Number(sessionForm.pain_after), sessionForm_notes: sessionForm.notes } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Save session" busyLabel="Saving…" />
        </button>
      </FormModal>

      <FormModal title="Case info" open={modal === 'info'} dialogId="edit-case" locked={mutate.isPending} onClose={() => setModal(null)}>
        <input className="tm-input" aria-label="Diagnosis" value={info.diagnose} onChange={(event) => setInfo({ ...info, diagnose: event.target.value })} />
        <input className="tm-input" aria-label="Case type" value={info.injury_type} onChange={(event) => setInfo({ ...info, injury_type: event.target.value })} />
        <input className="tm-input" aria-label="Cause" value={info.cause} onChange={(event) => setInfo({ ...info, cause: event.target.value })} />
        <select className="tm-input" aria-label="Status" value={info.status} onChange={(event) => setInfo({ ...info, status: event.target.value })}>
          <option value="active">Active</option>
          <option value="on_hold">On hold</option>
        </select>
        <select className="tm-input" aria-label="Severity" value={info.severity} onChange={(event) => setInfo({ ...info, severity: event.target.value })}>
          <option value="">—</option>
          <option value="mild">Mild</option>
          <option value="moderate">Moderate</option>
          <option value="severe">Severe</option>
        </select>
        <select className="tm-input" aria-label="Body area" value={info.body_area} onChange={(event) => setInfo({ ...info, body_area: event.target.value })}>
          {data.body_areas.map((area) => <option key={area} value={area}>{area}</option>)}
        </select>
        {errors.caseEdit_body_area ? <p className="tm-error" role="alert">{errors.caseEdit_body_area}</p> : null}
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/info`, body: { caseEdit_diagnose: info.diagnose, caseEdit_injury_type: info.injury_type, caseEdit_cause: info.cause, caseEdit_status: info.status, caseEdit_severity: info.severity || null, caseEdit_body_area: info.body_area, caseEdit_notes: data.notes, caseEdit_discharge_summary: data.discharge_summary } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Save changes" busyLabel="Saving…" />
        </button>
      </FormModal>

      <TextModal title="Notes" open={modal === 'notes'} value={notes} error={errors.caseFieldEdit_notes} busy={mutate.isPending} onChange={setNotes} onClose={() => setModal(null)} onSave={() => mutate.mutate({ method: 'put', path: `${base()}/notes`, body: { caseFieldEdit_notes: notes } })} />
      <FormModal title="Referral" open={modal === 'referral'} dialogId="referral" locked={mutate.isPending} onClose={() => setModal(null)}>
        <input className="tm-input" aria-label="Referred by" value={referral.reffered_by} onChange={(event) => setReferral({ ...referral, reffered_by: event.target.value })} />
        <input className="tm-input" type="date" aria-label="Date of referral" value={referral.referred_date} onChange={(event) => setReferral({ ...referral, referred_date: event.target.value })} />
        <textarea className="tm-input" aria-label="Chief complaint" value={referral.note} onChange={(event) => setReferral({ ...referral, note: event.target.value })} />
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/referral`, body: { caseReferralEdit_reffered_by: referral.reffered_by, caseReferralEdit_referred_date: referral.referred_date, caseReferralEdit_note: referral.note, caseReferralEdit_pmh: referral.pmh, caseReferralEdit_family_history: referral.family_history, caseReferralEdit_general_health_status: referral.general_health_status, caseReferralEdit_referral_medication: referral.referral_medication, caseReferralEdit_diagnosis: referral.diagnosis } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Save changes" busyLabel="Saving…" />
        </button>
      </FormModal>
      <FormModal title="Activities" open={modal === 'activities'} dialogId="activities" locked={mutate.isPending} onClose={() => setModal(null)}>
        <textarea className="tm-input" aria-label="Personal activities" value={activities.personal} onChange={(event) => setActivities({ ...activities, personal: event.target.value })} />
        <textarea className="tm-input" aria-label="Work activities" value={activities.work} onChange={(event) => setActivities({ ...activities, work: event.target.value })} />
        <textarea className="tm-input" aria-label="Leisure activities" value={activities.leisure} onChange={(event) => setActivities({ ...activities, leisure: event.target.value })} />
        <textarea className="tm-input" aria-label="Devices" value={activities.devices} onChange={(event) => setActivities({ ...activities, devices: event.target.value })} />
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/activities`, body: { caseActivitiesEdit_activities_personal: activities.personal, caseActivitiesEdit_activities_work: activities.work, caseActivitiesEdit_activities_leisure: activities.leisure, caseActivitiesEdit_activities_devices: activities.devices } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Save changes" busyLabel="Saving…" />
        </button>
      </FormModal>
      <TextModal title="Discharge summary" open={modal === 'discharge'} value={discharge} error={errors.caseFieldEdit_discharge_summary} busy={mutate.isPending} onChange={setDischarge} onClose={() => setModal(null)} onSave={() => mutate.mutate({ method: 'put', path: `${base()}/discharge`, body: { caseFieldEdit_discharge_summary: discharge } })} />

      <FormModal title="Pain Map" subtitle="Case Info" open={modal === 'pain'} dialogId="pain-map" modalClass="tm-modal--wide" locked={mutate.isPending} onClose={() => setModal(null)}>
        {data.closed ? <p className="pcd-case-info-hint">This case is closed — the pain map is read-only.</p> : (
          <div className="pcd-pain-map-editor__severities">
            {['mild', 'moderate', 'severe'].map((level) => (
              <button key={level} type="button" className={`pcd-pain-map-severity-btn pcd-pain-map-severity-btn--${level}${severity === level ? ' is-active' : ''}`} onClick={() => setSeverity(level)}>{level}</button>
            ))}
          </div>
        )}
        <div className="pcd-pain-map-editor">
          <div className={`pcd-pain-map-editor__canvas${data.closed ? ' is-readonly' : ''}`} onClick={(event) => {
            if (data.closed) return;
            const rect = event.currentTarget.getBoundingClientRect();
            setPoints((current) => [...current, { x: (event.clientX - rect.left) / rect.width, y: (event.clientY - rect.top) / rect.height, severity }]);
          }}>
            <PainImage variant="full" points={points} alt="Pain map body chart" />
          </div>
          <div className="pcd-pain-map-editor__actions">
            <span className="pcd-pain-map-editor__count">{points.length} points</span>
            {!data.closed ? (
              <span>
                <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setPoints((current) => current.slice(0, -1))}>Undo</button>
                <button type="button" className="pcd-btn pcd-btn--secondary" onClick={() => setPoints([])}>Clear</button>
                <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/pain-map`, body: { points } })}>
                  <BusyButton busy={mutate.isPending} idleLabel="Save pain map" busyLabel="Saving…" />
                </button>
              </span>
            ) : null}
          </div>
        </div>
      </FormModal>

      <FormModal title="Treatment" open={modal === 'treatment'} dialogId="treatment" locked={mutate.isPending} onClose={() => setModal(null)}>
        <textarea className="tm-input" value={treatment} onChange={(event) => setTreatment(event.target.value)} />
        {errors.sessionTreatmentDraft ? <p className="tm-error" role="alert">{errors.sessionTreatmentDraft}</p> : null}
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending || sessionId === ''} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/treatment`, body: { sessionTreatmentDraft: treatment } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Save treatment" busyLabel="Saving…" />
        </button>
      </FormModal>

      <FormModal title="Add exercise" open={modal === 'exercise'} dialogId="add-exercise" locked={mutate.isPending} onClose={() => setModal(null)}>
        {exercises.data?.data.length ? (
          <select className="tm-input" aria-label="Exercise" value={exerciseId} onChange={(event) => setExerciseId(event.target.value)}>
            <option value="">Select an exercise</option>
            {exercises.data.data.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
          </select>
        ) : <p className="pcd-case-info-hint">No active exercises.</p>}
        {errors.exerciseForm_exercise_id ? <p className="tm-error" role="alert">{errors.exerciseForm_exercise_id}</p> : null}
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending || exerciseId === ''} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/exercises`, body: { exerciseForm_exercise_id: exerciseId } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Add exercise" busyLabel="Adding…" />
        </button>
      </FormModal>

      <FormModal title="Record payment" open={modal === 'payment'} dialogId="session-payment" locked={mutate.isPending} onClose={() => setModal(null)}>
        <input className="tm-input" aria-label="Amount" value={amount} onChange={(event) => setAmount(event.target.value)} />
        {errors['paymentForm.amount'] ? <p className="tm-error" role="alert">{errors['paymentForm.amount']}</p> : null}
        <input className="tm-input" type="date" aria-label="Payment date" value={payDate} onChange={(event) => setPayDate(event.target.value)} />
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/payment`, body: { paymentForm: { amount, transactionDate: payDate } } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Record payment" busyLabel="Recording…" />
        </button>
      </FormModal>

      <FormModal title="Assign template" open={modal === 'template' || modal === 'case-template'} dialogId="assign-template" locked={mutate.isPending} onClose={() => setModal(null)}>
        <select className="tm-input" aria-label="Template" value={templateId} onChange={(event) => setTemplateId(event.target.value)}>
          <option value="">Select a template</option>
          {data.assignable_templates.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
        </select>
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending || templateId === ''} onClick={() => mutate.mutate({ method: 'post', path: modal === 'template' ? `${base()}/sessions/${encodeURIComponent(sessionId)}/templates` : `${base()}/templates`, body: { template_id: templateId } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Assign" busyLabel="Assigning…" />
        </button>
      </FormModal>

      <FormModal title="Close case" open={modal === 'close'} dialogId="close-case" locked={mutate.isPending} onClose={() => setModal(null)}>
        <input className="tm-input" type="date" aria-label="End date" value={endDate} onChange={(event) => setEndDate(event.target.value)} />
        {errors.closeCaseForm_end_date ? <p className="tm-error" role="alert">{errors.closeCaseForm_end_date}</p> : null}
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/close`, body: { closeCaseForm_end_date: endDate } })}>
          <BusyButton busy={mutate.isPending} idleLabel="Close case" busyLabel="Closing…" />
        </button>
      </FormModal>

      <ConfirmModal title="Delete case?" open={modal === 'delete'} dialogId="delete-case" locked={mutate.isPending} onClose={() => setModal(null)} footer={<button type="button" className="tm-btn tm-btn--danger" disabled={deleteText !== 'DELETE' || mutate.isPending} onClick={() => mutate.mutate({ method: 'delete', path: base(), body: { confirm: deleteText } })}>Delete case</button>}>
        <p className="tm-confirm-text">Type DELETE to remove this case.</p>
        <input className="tm-input" aria-label="Type DELETE" value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>
      <ConfirmModal title="Delete session?" open={modal === 'delete-session'} dialogId="delete-session" locked={mutate.isPending} onClose={() => setModal(null)} footer={<button type="button" className="tm-btn tm-btn--danger" disabled={deleteText !== 'DELETE' || mutate.isPending} onClick={() => mutate.mutate({ method: 'delete', path: `${base()}/sessions/${encodeURIComponent(sessionId)}`, body: { confirm: deleteText } })}>Delete session</button>}>
        <p className="tm-confirm-text">Type DELETE to remove this session.</p>
        <input className="tm-input" aria-label="Type DELETE" value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>

      <FormModal title="Case brief" subtitle={data.usage.enabled ? `${data.usage.used} of ${data.usage.limit}` : 'Not enabled'} open={briefOpen} dialogId="case-brief" modalClass="tm-modal--wide" locked={mutate.isPending} onClose={() => setBriefOpen(false)}>
        <div className="pcd-usage-meter" role="meter" aria-valuenow={data.usage.percent} aria-valuemin={0} aria-valuemax={100}>
          <span style={{ width: `${data.usage.percent}%` }} />
        </div>
        {brief.data?.failed_message ? <p className="tm-error" role="alert">{brief.data.failed_message}</p> : null}
        {(brief.data?.sections_en ?? []).map((section, index) => (
          <article key={`${section.heading ?? 'section'}-${index}`}>
            {section.heading ? <h3>{section.heading}</h3> : null}
            {section.body ? <p>{section.body}</p> : null}
          </article>
        ))}
        {brief.data?.history.length ? (
          <ul>{brief.data.history.map((item) => <li key={item.id}>{item.when} — {item.preview}</li>)}</ul>
        ) : null}
        <button type="button" className="tm-btn tm-btn--primary" disabled={mutate.isPending || brief.data?.can_generate === false} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/brief` })}>
          <BusyButton busy={mutate.isPending} idleLabel={brief.data?.generate_label ?? 'Start'} busyLabel={brief.data?.generate_busy_label ?? 'Starting…'} />
        </button>
      </FormModal>
    </div>
  );
}

function Fact({ label, value }: { label: string; value: string | null }) {
  return (
    <div className="pcd-case-fact" role="listitem">
      <span className="pcd-case-fact__k">{label}</span>
      <span className={`pcd-case-fact__v${value ? '' : ' is-empty'}`}>{value || '—'}</span>
    </div>
  );
}

function Block({ title, text, empty, onEdit }: { title: string; text: string | null; empty: string; onEdit?: () => void }) {
  return (
    <div className="pcd-case-block">
      <div className="pcd-case-block__head">
        <p className="pcd-case-block__label">{title}</p>
        {onEdit ? <button type="button" className="pcd-case-block__view" onClick={onEdit}>Edit</button> : null}
      </div>
      {text ? <p className="pcd-case-fact__v pcd-case-fact__v--pre">{text}</p> : <p className="pcd-case-fact__v is-empty">{empty}</p>}
    </div>
  );
}

function PainImage({ variant, points, alt }: { variant: 'thumb' | 'full'; points: Point[]; alt: string }) {
  const base = variant === 'thumb' ? '/Images/pain_image-thumb' : '/Images/pain_image';
  return (
    <div className="pcd-pain-map-editor__canvas-wrap">
      <picture className="pcd-pain-map-picture">
        <source srcSet={`${base}.avif`} type="image/avif" />
        <source srcSet={`${base}.webp`} type="image/webp" />
        <img src={variant === 'thumb' ? `${base}.webp` : '/Images/pain_image.png'} alt={alt} className="pcd-pain-map-editor__image" width={variant === 'thumb' ? 220 : 1103} height={variant === 'thumb' ? 195 : 976} />
      </picture>
      <div className="pcd-pain-map-editor__markers" aria-hidden="true">
        {points.map((point, index) => <span key={`${point.x}-${point.y}-${index}`} className={`pcd-pain-map-marker pcd-pain-map-marker--${point.severity}`} style={markerStyle(point)} />)}
      </div>
    </div>
  );
}

function TextModal({ title, open, value, error, busy, onChange, onClose, onSave }: { title: string; open: boolean; value: string; error?: string; busy: boolean; onChange: (value: string) => void; onClose: () => void; onSave: () => void }) {
  return (
    <FormModal title={title} open={open} dialogId={title} locked={busy} onClose={onClose}>
      <textarea className="tm-input" value={value} onChange={(event) => onChange(event.target.value)} />
      {error ? <p className="tm-error" role="alert">{error}</p> : null}
      <button type="button" className="tm-btn tm-btn--primary" disabled={busy} onClick={onSave}>
        <BusyButton busy={busy} idleLabel="Save changes" busyLabel="Saving…" />
      </button>
    </FormModal>
  );
}
