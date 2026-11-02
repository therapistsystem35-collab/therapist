import { Textarea } from '../../../components/form/Textarea';
import { Select } from '../../../components/form/Select';
import { Input } from '../../../components/form/Input';
import { Field } from '../../../components/form/Field';
import { Button } from '../../../components/ui/Button';
import { useState, type CSSProperties } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { Alert } from '../../../components/ui/Alert';
import { Badge } from '../../../components/ui/Badge';
import { Card } from '../../../components/ui/Card';
import { DescriptionList } from '../../../components/ui/DescriptionList';
import { DetailHeader } from '../../../components/ui/DetailHeader';
import { EmptyState } from '../../../components/ui/EmptyState';
import { Cluster, Grid, Stack } from '../../../components/ui/layout';
import { Page } from '../../../components/ui/Page';
import { Tabs } from '../../../components/ui/Tabs';
import { PainMapStyles } from '../../../components/pain-map/PainMapStyles';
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
  usePageMeta({
    title: data?.title ?? 'Case',
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: 'Patients' },
      { url: data?.links.profile ?? null, label: data?.patient_name || 'Patient' },
      { url: null, label: data?.title || 'Case' },
    ],
  });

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
    return (
      <Page>
        <p className="text-control text-muted">{detail.isError ? 'This case could not be opened.' : 'Loading case…'}</p>
      </Page>
    );
  }

  const filledActivities = data.activities.filter((field) => field.value);
  const tabClass = (current: boolean) =>
    `-mb-px shrink-0 border-b-2 px-3 py-2 text-control ${current ? 'border-primary font-semibold text-primary' : 'border-transparent text-muted hover:text-foreground'}`;

  return (
    <Page>
      <Stack gap="6">

        <nav className="flex gap-1 overflow-x-auto border-b border-border" aria-label="Patient record">
          <PanelLink to={data.links.profile} className={tabClass(false)}>
            Overview
          </PanelLink>
          <a
            href={`/physio-dashboard/patients/case?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}`}
            aria-current="page"
            className={tabClass(true)}
          >
            Case
          </a>
          <PanelLink to={data.links.documents} className={tabClass(false)}>
            Files
          </PanelLink>
        </nav>

        <DetailHeader
          title={data.title}
          meta={data.patient_name}
          badges={(
            <Cluster>
              <Badge tone={data.closed ? 'neutral' : data.status === 'on_hold' ? 'warning' : 'success'}>{data.status_label}</Badge>
              {data.severity_label ? <Badge>{data.severity_label}</Badge> : null}
              {data.body_area ? <Badge>{data.body_area}</Badge> : null}
            </Cluster>
          )}
          actions={(
            <Cluster>
              <Button
                variant="primary"
                type="button"
                disabled={data.closed}
                onClick={() => {
                  setSessionForm({ date: new Date().toISOString().slice(0, 10), duration: '45', pain_before: '0', pain_after: '0', notes: '' });
                  setModal('session');
                }}
              >
                Add session
              </Button>
              <PanelLink
                to={`${data.links.documents}${data.closed ? '' : '&action=upload'}`}
                className="inline-flex h-control items-center justify-center rounded-control border border-border bg-surface px-[0.85rem] text-control font-medium text-foreground hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,var(--color-surface))]"
              >
                Upload doc
              </PanelLink>
              {data.brief_enabled ? (
                <Button variant="secondary" type="button" onClick={() => setBriefOpen(true)}>
                  Case brief
                </Button>
              ) : null}
            </Cluster>
          )}
        />

        <Tabs
          label="Case detail sections"
          value={tab}
          onChange={(id) => setTab(id as 'main' | 'sessions' | 'assessments')}
          tabs={[
            { id: 'main', label: 'Main' },
            { id: 'sessions', label: 'Sessions', hint: data.sessions.length ? String(data.sessions.length) : undefined },
            { id: 'assessments', label: 'Assessments', hint: data.assessments.length ? String(data.assessments.length) : undefined },
          ]}
        />

        {tab === 'main' ? (
          <div id="case-tab-panel-main" role="tabpanel" className="grid gap-4 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            <Stack gap="4">
              <Card title="Case info">
                <DescriptionList
                  columns={2}
                  items={[
                    { label: 'Case type', value: data.injury_type || '—' },
                    { label: 'Cause', value: data.cause || '—' },
                    {
                      label: 'Diagnosis',
                      value: data.diagnose || 'No diagnosis yet',
                    },
                    { label: 'Status', value: data.status_label },
                    { label: 'Severity', value: data.severity_label || '—' },
                    { label: 'Body area', value: data.body_area || '—' },
                    {
                      label: 'Timeline',
                      value: (
                        <span>
                          {data.injury_date_label ?? '—'}
                          {data.end_date_label ? <> → {data.end_date_label}</> : <> · Ongoing</>}
                        </span>
                      ),
                    },
                  ]}
                />
                {!data.assessment_completed && !data.diagnose ? (
                  <div className="mt-3">
                    <Alert tone="neutral">
                      Assign and fill a physical examination template first, then write the diagnosis here.
                    </Alert>
                  </div>
                ) : null}
              </Card>

              <Card title="Pain map">
                <button
                  type="button"
                  className="flex w-full items-center gap-3 rounded-control border border-border bg-surface px-3 py-2 text-start hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,var(--color-surface))]"
                  onClick={() => {
                    setPoints(data.pain_points);
                    setModal('pain');
                  }}
                >
                  <PainImage variant="thumb" points={data.pain_points} alt="Pain map thumbnail" />
                  <span className="text-control text-foreground">
                    {data.pain_points.length} point{data.pain_points.length === 1 ? '' : 's'}
                  </span>
                </button>
              </Card>

              <Cluster>
                {!data.closed ? (
                  <Button
                    variant="secondary"
                    type="button"
                    onClick={() => {
                      setInfo({
                        diagnose: data.diagnose ?? '',
                        injury_type: data.injury_type ?? '',
                        cause: data.cause ?? '',
                        status: data.status === 'on_hold' ? 'on_hold' : 'active',
                        severity: data.severity ?? '',
                        body_area: data.body_area ?? '',
                      });
                      setModal('info');
                    }}
                  >
                    Edit case
                  </Button>
                ) : null}
                {!data.closed ? (
                  <Button
                    variant="secondary"
                    type="button"
                    onClick={() => {
                      setEndDate(new Date().toISOString().slice(0, 10));
                      setModal('close');
                    }}
                  >
                    Close case
                  </Button>
                ) : (
                  <Button variant="secondary" type="button" onClick={() => mutate.mutate({ method: 'post', path: `${base()}/reopen` })}>
                    Reopen case
                  </Button>
                )}
                {!data.closed ? (
                  <Button
                    variant="danger"
                    type="button"
                    onClick={() => {
                      setDeleteText('');
                      setModal('delete');
                    }}
                  >
                    Delete case
                  </Button>
                ) : null}
              </Cluster>
            </Stack>

            <Stack gap="4">
              <BlockCard
                title="Notes"
                text={data.notes}
                empty="No notes yet"
                onEdit={data.closed ? undefined : () => { setNotes(data.notes ?? ''); setModal('notes'); }}
              />
              <BlockCard
                title="Referral"
                text={data.referral.map((field) => `${field.label}: ${field.value}`).join('\n') || null}
                empty="No referral details"
                onEdit={
                  data.closed
                    ? undefined
                    : () => {
                        setReferral({
                          reffered_by: data.referral_form.reffered_by ?? '',
                          referred_date: data.referral_form.referred_date ?? '',
                          note: data.referral_form.note ?? '',
                          pmh: data.referral_form.pmh ?? '',
                          family_history: data.referral_form.family_history ?? '',
                          general_health_status: data.referral_form.general_health_status ?? '',
                          referral_medication: data.referral_form.referral_medication ?? '',
                          diagnosis: data.referral_form.diagnosis ?? '',
                        });
                        setModal('referral');
                      }
                }
              />
              <BlockCard
                title="Activities"
                text={filledActivities.map((field) => `${field.label}:\n${field.value}`).join('\n\n') || null}
                empty="No activities recorded"
                onEdit={
                  data.closed
                    ? undefined
                    : () => {
                        setActivities({
                          personal: data.activities_form.personal ?? '',
                          work: data.activities_form.work ?? '',
                          leisure: data.activities_form.leisure ?? '',
                          devices: data.activities_form.devices ?? '',
                        });
                        setModal('activities');
                      }
                }
              />
              <BlockCard
                title="Discharge summary"
                text={data.discharge_summary}
                empty="No discharge summary"
                onEdit={data.closed ? undefined : () => { setDischarge(data.discharge_summary ?? ''); setModal('discharge'); }}
              />
            </Stack>
          </div>
        ) : null}

        {tab === 'sessions' ? (
          <div id="case-tab-panel-sessions" role="tabpanel" className="grid gap-4 lg:grid-cols-[16rem_minmax(0,1fr)]">
            <Card title="Sessions">
              {data.sessions.length === 0 ? (
                <EmptyState title="No sessions yet" description="Add a session to record treatment, exercises, and payment." size="compact" />
              ) : (
                <Stack gap="2">
                  {data.sessions.map((card) => {
                    const selected = sessionId === card.id;
                    return (
                      <button
                        key={card.id}
                        type="button"
                        className={`flex w-full flex-col items-start gap-1 rounded-control border px-3 py-2 text-start text-control ${selected ? 'border-primary bg-primary text-white' : 'border-border bg-surface text-foreground hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,var(--color-surface))]'}`}
                        onClick={() => selectSession(card.id)}
                      >
                        <span className="font-medium">{card.date_label}</span>
                        <span className={`text-label ${selected ? 'text-white/80' : 'text-muted'}`}>
                          {card.duration ? `${card.duration} min` : ''}
                          {card.pain_before !== null || card.pain_after !== null
                            ? `${card.duration ? ' · ' : ''}Pain ${card.pain_before ?? '—'}→${card.pain_after ?? '—'}`
                            : ''}
                        </span>
                      </button>
                    );
                  })}
                </Stack>
              )}
            </Card>

            {session.data ? (
              <Stack gap="4">
                <Card title={session.data.date_label}>
                  <Stack gap="4">
                    <div className="flex flex-col gap-2">
                      <div className="flex items-center justify-between gap-2">
                        <h3 className="text-control font-semibold text-foreground">Treatment</h3>
                        {!data.closed ? (
                          <Button variant="secondary" size="sm" type="button" onClick={() => { setTreatment(session.data?.treatment ?? ''); setModal('treatment'); }}>
                            Edit
                          </Button>
                        ) : null}
                      </div>
                      <p className="whitespace-pre-wrap text-control text-foreground">
                        {session.data.treatment || 'No treatment notes'}
                      </p>
                    </div>

                    <div className="flex flex-col gap-2">
                      <div className="flex items-center justify-between gap-2">
                        <h3 className="text-control font-semibold text-foreground">Exercises</h3>
                        {!data.closed ? (
                          <Button variant="secondary" size="sm" type="button" onClick={() => setModal('exercise')}>
                            Add
                          </Button>
                        ) : null}
                      </div>
                      {session.data.exercises.length === 0 ? (
                        <EmptyState size="compact" title="No exercises logged" description="Add an exercise to this session." />
                      ) : (
                        <ul className="flex flex-col gap-1">
                          {session.data.exercises.map((row) => (
                            <li key={row.id} className="rounded-control border border-border px-3 py-2 text-control">
                              {row.name}
                              {row.sets ? ` · ${row.sets} sets` : ''}
                              {row.reps ? ` · ${row.reps} reps` : ''}
                            </li>
                          ))}
                        </ul>
                      )}
                    </div>

                    <div className="flex flex-col gap-2">
                      <div className="flex items-center justify-between gap-2">
                        <h3 className="text-control font-semibold text-foreground">Templates</h3>
                        {!data.closed ? (
                          <Button variant="secondary" size="sm" type="button" onClick={() => setModal('template')}>
                            Assign
                          </Button>
                        ) : null}
                      </div>
                      {session.data.templates.length === 0 ? (
                        <p className="text-control text-muted">No templates assigned</p>
                      ) : (
                        <ul className="flex flex-col gap-1">
                          {session.data.templates.map((row) => (
                            <li key={row.id} className="flex items-center justify-between gap-2 rounded-control border border-border px-3 py-2 text-control">
                              <span>{row.name}</span>
                              <Badge tone={row.filled ? 'success' : 'neutral'}>{row.filled ? 'Filled' : 'Pending'}</Badge>
                            </li>
                          ))}
                        </ul>
                      )}
                    </div>

                    <div className="flex flex-col gap-2">
                      <div className="flex items-center justify-between gap-2">
                        <h3 className="text-control font-semibold text-foreground">Payment</h3>
                        {!data.closed ? (
                          <Button
                            variant="secondary"
                            size="sm"
                            type="button"
                            onClick={() => {
                              setAmount('');
                              setPayDate(session.data?.date ?? '');
                              setModal('payment');
                            }}
                          >
                            Record
                          </Button>
                        ) : null}
                      </div>
                      <p className="text-control text-foreground">
                        {session.data.payment.total} · {session.data.payment.count} payment
                        {session.data.payment.count === 1 ? '' : 's'}
                      </p>
                    </div>

                    {!data.closed ? (
                      <Button
                        variant="danger"
                        type="button"
                        onClick={() => {
                          setDeleteText('');
                          setModal('delete-session');
                        }}
                      >
                        Delete session
                      </Button>
                    ) : null}
                  </Stack>
                </Card>
              </Stack>
            ) : data.sessions.length > 0 ? (
              <Card>
                <p className="text-control text-muted">Select a session to view treatment, exercises, templates, and payment.</p>
              </Card>
            ) : null}
          </div>
        ) : null}

        {tab === 'assessments' ? (
          <div id="case-tab-panel-assessments" role="tabpanel">
            <Card
              title="Assessments"
              actions={
                !data.closed ? (
                  <Button variant="secondary" type="button" onClick={() => setModal('case-template')}>
                    Assign template
                  </Button>
                ) : undefined
              }
            >
              {data.assessments.length === 0 ? (
                <EmptyState title="No assessments yet" description="Assign a case template to start an assessment." size="compact" />
              ) : (
                <ul className="flex flex-col gap-2">
                  {data.assessments.map((row) => (
                    <li key={row.id} className="flex items-center justify-between gap-3 rounded-control border border-border px-3 py-2">
                      <span className="text-control text-foreground">{row.name}</span>
                      <Badge tone={row.filled ? 'success' : 'neutral'}>{row.filled ? 'Done' : 'Pending'}</Badge>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
          </div>
        ) : null}
      </Stack>

      <FormModal title="Add session" open={modal === 'session'} dialogId="add-session" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Grid>
            <Field id="session-date" label="Date" error={errors.sessionForm_date}>
              <Input id="session-date" type="date" value={sessionForm.date} onChange={(event) => setSessionForm({ ...sessionForm, date: event.target.value })} />
            </Field>
            <Field id="session-duration" label="Duration (minutes)">
              <Input id="session-duration" value={sessionForm.duration} onChange={(event) => setSessionForm({ ...sessionForm, duration: event.target.value })} />
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions`, body: { sessionForm_date: sessionForm.date, sessionForm_duration: sessionForm.duration === '' ? null : Number(sessionForm.duration), sessionForm_pain_before: Number(sessionForm.pain_before), sessionForm_pain_after: Number(sessionForm.pain_after), sessionForm_notes: sessionForm.notes } })} busy={mutate.isPending} busyLabel="Saving…">Save session</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title="Case info" open={modal === 'info'} dialogId="edit-case" locked={mutate.isPending} onClose={() => setModal(null)} size="wide">
        <Stack gap="4">
          <Grid>
            <Field id="case-diagnose" label="Diagnosis" full>
              <Input id="case-diagnose" value={info.diagnose} onChange={(event) => setInfo({ ...info, diagnose: event.target.value })} />
            </Field>
            <Field id="case-type" label="Case type">
              <Input id="case-type" value={info.injury_type} onChange={(event) => setInfo({ ...info, injury_type: event.target.value })} />
            </Field>
            <Field id="case-cause" label="Cause">
              <Input id="case-cause" value={info.cause} onChange={(event) => setInfo({ ...info, cause: event.target.value })} />
            </Field>
            <Field id="case-status" label="Status">
              <Select id="case-status" value={info.status} onChange={(event) => setInfo({ ...info, status: event.target.value })}>
                <option value="active">Active</option>
                <option value="on_hold">On hold</option>
              </Select>
            </Field>
            <Field id="case-severity" label="Severity">
              <Select id="case-severity" value={info.severity} onChange={(event) => setInfo({ ...info, severity: event.target.value })}>
                <option value="">—</option>
                <option value="mild">Mild</option>
                <option value="moderate">Moderate</option>
                <option value="severe">Severe</option>
              </Select>
            </Field>
            <Field id="case-body-area" label="Body area" error={errors.caseEdit_body_area} full>
              <Select id="case-body-area" value={info.body_area} onChange={(event) => setInfo({ ...info, body_area: event.target.value })}>
                {data.body_areas.map((area) => <option key={area} value={area}>{area}</option>)}
              </Select>
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/info`, body: { caseEdit_diagnose: info.diagnose, caseEdit_injury_type: info.injury_type, caseEdit_cause: info.cause, caseEdit_status: info.status, caseEdit_severity: info.severity || null, caseEdit_body_area: info.body_area, caseEdit_notes: data.notes, caseEdit_discharge_summary: data.discharge_summary } })} busy={mutate.isPending} busyLabel="Saving…">Save changes</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <TextModal title="Notes" open={modal === 'notes'} value={notes} error={errors.caseFieldEdit_notes} busy={mutate.isPending} onChange={setNotes} onClose={() => setModal(null)} onSave={() => mutate.mutate({ method: 'put', path: `${base()}/notes`, body: { caseFieldEdit_notes: notes } })} />
      <FormModal title="Referral" open={modal === 'referral'} dialogId="referral" locked={mutate.isPending} onClose={() => setModal(null)} size="wide">
        <Stack gap="4">
          <Grid>
            <Field id="referral-by" label="Referred by">
              <Input id="referral-by" value={referral.reffered_by} onChange={(event) => setReferral({ ...referral, reffered_by: event.target.value })} />
            </Field>
            <Field id="referral-date" label="Date of referral">
              <Input id="referral-date" type="date" value={referral.referred_date} onChange={(event) => setReferral({ ...referral, referred_date: event.target.value })} />
            </Field>
            <Field id="referral-note" label="Chief complaint" full>
              <Textarea id="referral-note" value={referral.note} onChange={(event) => setReferral({ ...referral, note: event.target.value })} />
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/referral`, body: { caseReferralEdit_reffered_by: referral.reffered_by, caseReferralEdit_referred_date: referral.referred_date, caseReferralEdit_note: referral.note, caseReferralEdit_pmh: referral.pmh, caseReferralEdit_family_history: referral.family_history, caseReferralEdit_general_health_status: referral.general_health_status, caseReferralEdit_referral_medication: referral.referral_medication, caseReferralEdit_diagnosis: referral.diagnosis } })} busy={mutate.isPending} busyLabel="Saving…">Save changes</Button>
          </Cluster>
        </Stack>
      </FormModal>
      <FormModal title="Activities" open={modal === 'activities'} dialogId="activities" locked={mutate.isPending} onClose={() => setModal(null)} size="wide">
        <Stack gap="4">
          <Grid>
            <Field id="act-personal" label="Personal activities" full>
              <Textarea id="act-personal" value={activities.personal} onChange={(event) => setActivities({ ...activities, personal: event.target.value })} />
            </Field>
            <Field id="act-work" label="Work activities" full>
              <Textarea id="act-work" value={activities.work} onChange={(event) => setActivities({ ...activities, work: event.target.value })} />
            </Field>
            <Field id="act-leisure" label="Leisure activities" full>
              <Textarea id="act-leisure" value={activities.leisure} onChange={(event) => setActivities({ ...activities, leisure: event.target.value })} />
            </Field>
            <Field id="act-devices" label="Devices" full>
              <Textarea id="act-devices" value={activities.devices} onChange={(event) => setActivities({ ...activities, devices: event.target.value })} />
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/activities`, body: { caseActivitiesEdit_activities_personal: activities.personal, caseActivitiesEdit_activities_work: activities.work, caseActivitiesEdit_activities_leisure: activities.leisure, caseActivitiesEdit_activities_devices: activities.devices } })} busy={mutate.isPending} busyLabel="Saving…">Save changes</Button>
          </Cluster>
        </Stack>
      </FormModal>
      <TextModal title="Discharge summary" open={modal === 'discharge'} value={discharge} error={errors.caseFieldEdit_discharge_summary} busy={mutate.isPending} onChange={setDischarge} onClose={() => setModal(null)} onSave={() => mutate.mutate({ method: 'put', path: `${base()}/discharge`, body: { caseFieldEdit_discharge_summary: discharge } })} />

      <PainMapStyles />
      <FormModal title="Pain Map" subtitle="Case Info" open={modal === 'pain'} dialogId="pain-map" size="wide" locked={mutate.isPending} onClose={() => setModal(null)}>
        {data.closed ? <p>This case is closed — the pain map is read-only.</p> : (
          <div>
            {['mild', 'moderate', 'severe'].map((level) => (
              <Button variant="secondary" key={level} type="button" onClick={() => setSeverity(level)}>{level}</Button>
            ))}
          </div>
        )}
        <div>
          <div onClick={(event) => {
            if (data.closed) return;
            const rect = event.currentTarget.getBoundingClientRect();
            setPoints((current) => [...current, { x: (event.clientX - rect.left) / rect.width, y: (event.clientY - rect.top) / rect.height, severity }]);
          }}>
            <PainImage variant="full" points={points} alt="Pain map body chart" />
          </div>
          <div>
            <span>{points.length} points</span>
            {!data.closed ? (
              <span>
                <Button variant="secondary" type="button" onClick={() => setPoints((current) => current.slice(0, -1))}>Undo</Button>
                <Button variant="secondary" type="button" onClick={() => setPoints([])}>Clear</Button>
                <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/pain-map`, body: { points } })} busy={mutate.isPending} busyLabel="Saving…">Save pain map</Button>
              </span>
            ) : null}
          </div>
        </div>
      </FormModal>

      <FormModal title="Treatment" open={modal === 'treatment'} dialogId="treatment" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Field id="session-treatment" label="Treatment notes" error={errors.sessionTreatmentDraft}>
            <Textarea id="session-treatment" value={treatment} onChange={(event) => setTreatment(event.target.value)} />
          </Field>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending || sessionId === ''} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/treatment`, body: { sessionTreatmentDraft: treatment } })} busy={mutate.isPending} busyLabel="Saving…">Save treatment</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title="Add exercise" open={modal === 'exercise'} dialogId="add-exercise" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          {exercises.data?.data.length ? (
            <Field id="exercise-id" label="Exercise" error={errors.exerciseForm_exercise_id}>
              <Select id="exercise-id" value={exerciseId} onChange={(event) => setExerciseId(event.target.value)}>
                <option value="">Select an exercise</option>
                {exercises.data.data.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
              </Select>
            </Field>
          ) : <p className="text-control text-muted">No active exercises.</p>}
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending || exerciseId === ''} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/exercises`, body: { exerciseForm_exercise_id: exerciseId } })} busy={mutate.isPending} busyLabel="Adding…">Add exercise</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title="Record payment" open={modal === 'payment'} dialogId="session-payment" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Grid>
            <Field id="payment-amount" label="Amount" error={errors['paymentForm.amount']}>
              <Input id="payment-amount" value={amount} onChange={(event) => setAmount(event.target.value)} />
            </Field>
            <Field id="payment-date" label="Payment date">
              <Input id="payment-date" type="date" value={payDate} onChange={(event) => setPayDate(event.target.value)} />
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/payment`, body: { paymentForm: { amount, transactionDate: payDate } } })} busy={mutate.isPending} busyLabel="Recording…">Record payment</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title="Assign template" open={modal === 'template' || modal === 'case-template'} dialogId="assign-template" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Field id="template-id" label="Template">
            <Select id="template-id" value={templateId} onChange={(event) => setTemplateId(event.target.value)}>
              <option value="">Select a template</option>
              {data.assignable_templates.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
            </Select>
          </Field>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending || templateId === ''} onClick={() => mutate.mutate({ method: 'post', path: modal === 'template' ? `${base()}/sessions/${encodeURIComponent(sessionId)}/templates` : `${base()}/templates`, body: { template_id: templateId } })} busy={mutate.isPending} busyLabel="Assigning…">Assign</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title="Close case" open={modal === 'close'} dialogId="close-case" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Field id="close-end-date" label="End date" error={errors.closeCaseForm_end_date}>
            <Input id="close-end-date" type="date" value={endDate} onChange={(event) => setEndDate(event.target.value)} />
          </Field>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/close`, body: { closeCaseForm_end_date: endDate } })} busy={mutate.isPending} busyLabel="Closing…">Close case</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <ConfirmModal title="Delete case?" open={modal === 'delete'} dialogId="delete-case" locked={mutate.isPending} onClose={() => setModal(null)}  onConfirm={() => mutate.mutate({ method: 'delete', path: base(), body: { confirm: deleteText } })} confirmDisabled={deleteText !== 'DELETE' || mutate.isPending} variant="danger">
        <p>Type DELETE to remove this case.</p>
        <Input aria-label="Type DELETE" value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>
      <ConfirmModal title="Delete session?" open={modal === 'delete-session'} dialogId="delete-session" locked={mutate.isPending} onClose={() => setModal(null)}  onConfirm={() => mutate.mutate({ method: 'delete', path: `${base()}/sessions/${encodeURIComponent(sessionId)}`, body: { confirm: deleteText } })} confirmDisabled={deleteText !== 'DELETE' || mutate.isPending} variant="danger">
        <p>Type DELETE to remove this session.</p>
        <Input aria-label="Type DELETE" value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>

      <FormModal title="Case brief" subtitle={data.usage.enabled ? `${data.usage.used} of ${data.usage.limit}` : 'Not enabled'} open={briefOpen} dialogId="case-brief" size="wide" locked={mutate.isPending} onClose={() => setBriefOpen(false)}>
        <div role="meter" aria-valuenow={data.usage.percent} aria-valuemin={0} aria-valuemax={100}>
          <span style={{ width: `${data.usage.percent}%` }} />
        </div>
        {brief.data?.failed_message ? <p role="alert">{brief.data.failed_message}</p> : null}
        {(brief.data?.sections_en ?? []).map((section, index) => (
          <article key={`${section.heading ?? 'section'}-${index}`}>
            {section.heading ? <h3>{section.heading}</h3> : null}
            {section.body ? <p>{section.body}</p> : null}
          </article>
        ))}
        {brief.data?.history.length ? (
          <ul>{brief.data.history.map((item) => <li key={item.id}>{item.when} — {item.preview}</li>)}</ul>
        ) : null}
        <Button variant="primary" type="button" disabled={mutate.isPending || brief.data?.can_generate === false} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/brief` })} busy={mutate.isPending} busyLabel={brief.data?.generate_busy_label ?? 'Starting…'}>{brief.data?.generate_label ?? 'Start'}</Button>
      </FormModal>

    </Page>
  );
}


function BlockCard({ title, text, empty, onEdit }: { title: string; text: string | null; empty: string; onEdit?: () => void }) {
  return (
    <Card
      title={title}
      actions={onEdit ? <Button variant="secondary" size="sm" type="button" onClick={onEdit}>Edit</Button> : undefined}
    >
      {text ? <p className="whitespace-pre-wrap text-control text-foreground">{text}</p> : <p className="text-control text-muted">{empty}</p>}
    </Card>
  );
}

function PainImage({ variant, points, alt }: { variant: 'thumb' | 'full'; points: Point[]; alt: string }) {
  const base = variant === 'thumb' ? '/Images/pain_image-thumb' : '/Images/pain_image';
  return (
    <div className={variant === 'thumb' ? 'pcd-pain-map-thumb__canvas' : 'pcd-pain-map-editor__canvas'}>
      <picture className="pcd-pain-map-picture">
        <source srcSet={`${base}.avif`} type="image/avif" />
        <source srcSet={`${base}.webp`} type="image/webp" />
        <img
          className={variant === 'thumb' ? 'pcd-pain-map-thumb__image' : 'pcd-pain-map-editor__image'}
          src={variant === 'thumb' ? `${base}.webp` : '/Images/pain_image.png'}
          alt={alt}
          width={variant === 'thumb' ? 220 : 1103}
          height={variant === 'thumb' ? 195 : 976}
        />
      </picture>
      <div className={variant === 'thumb' ? 'pcd-pain-map-thumb__markers' : 'pcd-pain-map-editor__markers'} aria-hidden="true">
        {points.map((point, index) => (
          <span
            key={`${point.x}-${point.y}-${index}`}
            className={`pcd-pain-map-marker pcd-pain-map-marker--${point.severity}`}
            style={markerStyle(point)}
          />
        ))}
      </div>
    </div>
  );
}

function TextModal({
  title,
  open,
  value,
  error,
  busy,
  onChange,
  onClose,
  onSave,
}: {
  title: string;
  open: boolean;
  value: string;
  error?: string;
  busy: boolean;
  onChange: (value: string) => void;
  onClose: () => void;
  onSave: () => void;
}) {
  return (
    <FormModal title={title} open={open} dialogId={title} locked={busy} onClose={onClose}>
      <Stack gap="3">
        <Textarea value={value} onChange={(event) => onChange(event.target.value)} />
        {error ? <p role="alert" className="text-control text-danger">{error}</p> : null}
        <Button variant="primary" type="button" disabled={busy} onClick={onSave} busy={busy} busyLabel="Saving…">
          Save changes
        </Button>
      </Stack>
    </FormModal>
  );
}
