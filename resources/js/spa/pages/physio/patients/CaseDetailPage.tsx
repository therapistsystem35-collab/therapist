import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Field } from '@/components/common/Field';
import { Button, ButtonLink } from '@/components/common/Button';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { RowButton } from '@/components/common/RowButton';
import { Subsection } from '@/components/common/Subsection';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { EmptyState } from '@/components/common/EmptyState';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { TabLinks, Tabs } from '@/components/common/Tabs';
import { PainMapImage, type PainMapPoint } from '@/components/common/canvas/pain-map/PainMapImage';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queuePanelExport } from '../../../lib/api/queuePanelExport';
import { queryKeys } from '../../../lib/api/queryKeys';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { toast } from '../../../lib/toast/toast';
import { Meter } from '@/components/common/Meter';
import { DatePicker } from '@/components/common/DatePicker';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { t, tChoice } from '@/lib/i18n/t';
import { BriefDiff, BriefHistory, type BriefHistoryItem } from './CaseBriefExtras';
import { useCaseSuggestions } from './caseSuggestions';

type Point = PainMapPoint;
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
  exercises_without_dose: number;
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
  history: BriefHistoryItem[];
};
type ExerciseCard = { id: string; name: string };

export function CaseDetailPage() {
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const sessionId = params.get('session_id') ?? '';
  const [tab, setTab] = useState<'main' | 'sessions' | 'assessments'>('main');
  const [briefTab, setBriefTab] = useState<'brief' | 'diff' | 'history'>('brief');
  const [caseExporting, setCaseExporting] = useState(false);
  const [programExporting, setProgramExporting] = useState(false);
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
    title: data?.title ?? t('physio.patients_case_detail_page.case'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_case_detail_page.patients') },
      { url: data?.links.profile ?? null, label: data?.patient_name || t('physio.patients_case_detail_page.patient') },
      { url: null, label: data?.title || t('physio.patients_case_detail_page.case') },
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

  const suggestions = useCaseSuggestions(modal === 'info');

  async function exportCase() {
    setCaseExporting(true);
    await queuePanelExport('/physio-dashboard/exports/case-report', { patient_id: patientId, case_id: caseId, sections: ['cases'] });
    setCaseExporting(false);
  }

  async function exportProgram() {
    setProgramExporting(true);
    await queuePanelExport('/physio-dashboard/exports/exercise-program', { patient_id: patientId, case_id: caseId, session_id: sessionId });
    setProgramExporting(false);
    setModal(null);
  }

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
        {detail.isError ? <ErrorState onRetry={() => void detail.refetch()} retrying={detail.isFetching} /> : <Text tone="muted">{t('physio.patients_case_detail_page.loading_case')}</Text>}
      </Page>
    );
  }

  const filledActivities = data.activities.filter((field) => field.value);
  return (
    <Page>
      <Stack gap="6">

        <TabLinks
          label={t('physio.patients_case_detail_page.patient_record')}
          current="case"
          tabs={[
            { id: 'overview', label: t('physio.patients_case_detail_page.overview'), to: data.links.profile },
            { id: 'case', label: t('physio.patients_case_detail_page.case'), to: `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}` },
            { id: 'files', label: t('physio.patients_case_detail_page.files'), to: data.links.documents },
          ]}
        />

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
              >{t('physio.patients_case_detail_page.add_session')}</Button>
              <ButtonLink to={`${data.links.documents}${data.closed ? '' : '&action=upload'}`} variant="secondary">{t('physio.patients_case_detail_page.upload_doc')}</ButtonLink>
              <Button variant="secondary" type="button" disabled={caseExporting} busy={caseExporting} busyLabel={t('physio.case_export.queuing')} onClick={() => void exportCase()}>{t('physio.case_export.export_case')}</Button>
              {data.brief_enabled ? (
                <Button variant="secondary" type="button" onClick={() => setBriefOpen(true)}>{t('physio.patients_case_detail_page.case_brief')}</Button>
              ) : null}
            </Cluster>
          )}
        />

        <Tabs
          label={t('physio.patients_case_detail_page.case_detail_sections')}
          value={tab}
          onChange={(id) => setTab(id as 'main' | 'sessions' | 'assessments')}
          tabs={[
            { id: 'main', label: t('physio.patients_case_detail_page.main') },
            { id: 'sessions', label: t('physio.patients_case_detail_page.sessions'), hint: data.sessions.length ? String(data.sessions.length) : undefined },
            { id: 'assessments', label: t('physio.patients_case_detail_page.assessments'), hint: data.assessments.length ? String(data.assessments.length) : undefined },
          ]}
        >
        {tab === 'main' ? (
          <div className="grid gap-4 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            <Stack gap="4">
              <Card title={t('physio.patients_case_detail_page.case_info')}>
                <Stack gap="3">
                <DescriptionList
                  columns={2}
                  items={[
                    { label: t('physio.patients_case_detail_page.case_type'), value: data.injury_type || '—' },
                    { label: t('physio.patients_case_detail_page.cause'), value: data.cause || '—' },
                    {
                      label: t('physio.patients_case_detail_page.diagnosis'),
                      value: data.diagnose || 'No diagnosis yet',
                    },
                    { label: t('physio.patients_case_detail_page.status'), value: data.status_label },
                    { label: t('physio.patients_case_detail_page.severity'), value: data.severity_label || '—' },
                    { label: t('physio.patients_case_detail_page.body_area'), value: data.body_area || '—' },
                    {
                      label: t('physio.patients_case_detail_page.timeline'),
                      value: (
                        <span>
                          {data.injury_date_label ?? '—'}
                          {data.end_date_label ? <> → {data.end_date_label}</> : <>{t('physio.patients_case_detail_page.ongoing')}</>}
                        </span>
                      ),
                    },
                  ]}
                />
                {!data.assessment_completed && !data.diagnose ? (
                  <Alert tone="neutral">{t('physio.patients_case_detail_page.assign_and_fill_a_physical_examination')}</Alert>
                ) : null}
                </Stack>
              </Card>

              <Card title={t('physio.patients_case_detail_page.pain_map')}>
                <RowButton
                  leading={<PainMapImage variant="thumb" points={data.pain_points} alt={t('physio.patients_case_detail_page.pain_map_thumbnail')} />}
                  title={`${data.pain_points.length} point${data.pain_points.length === 1 ? '' : 's'}`}
                  onClick={() => {
                    setPoints(data.pain_points);
                    setModal('pain');
                  }}
                />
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
                  >{t('physio.patients_case_detail_page.edit_case')}</Button>
                ) : null}
                {!data.closed ? (
                  <Button
                    variant="secondary"
                    type="button"
                    onClick={() => {
                      setEndDate(new Date().toISOString().slice(0, 10));
                      setModal('close');
                    }}
                  >{t('physio.patients_case_detail_page.close_case')}</Button>
                ) : (
                  <Button variant="secondary" type="button" onClick={() => mutate.mutate({ method: 'post', path: `${base()}/reopen` })}>{t('physio.patients_case_detail_page.reopen_case')}</Button>
                )}
                {!data.closed ? (
                  <Button
                    variant="danger"
                    type="button"
                    onClick={() => {
                      setDeleteText('');
                      setModal('delete');
                    }}
                  >{t('physio.patients_case_detail_page.delete_case')}</Button>
                ) : null}
              </Cluster>
            </Stack>

            <Stack gap="4">
              <BlockCard
                title={t('physio.patients_case_detail_page.notes')}
                text={data.notes}
                empty="No notes yet"
                onEdit={data.closed ? undefined : () => { setNotes(data.notes ?? ''); setModal('notes'); }}
              />
              <BlockCard
                title={t('physio.patients_case_detail_page.referral')}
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
                title={t('physio.patients_case_detail_page.activities')}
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
                title={t('physio.patients_case_detail_page.discharge_summary')}
                text={data.discharge_summary}
                empty="No discharge summary"
                onEdit={data.closed ? undefined : () => { setDischarge(data.discharge_summary ?? ''); setModal('discharge'); }}
              />
            </Stack>
          </div>
        ) : null}

        {tab === 'sessions' ? (
          <div className="grid gap-4 lg:grid-cols-[16rem_minmax(0,1fr)]">
            <Card title={t('physio.patients_case_detail_page.sessions')}>
              {data.sessions.length === 0 ? (
                <EmptyState title={t('physio.patients_case_detail_page.no_sessions_yet')} description={t('physio.patients_case_detail_page.add_a_session_to_record_treatment_exercises')} size="compact" />
              ) : (
                <Stack gap="2">
                  {data.sessions.map((card) => {
                    const selected = sessionId === card.id;
                    return (
                      <RowButton
                        key={card.id}
                        selected={selected}
                        title={card.date_label}
                        meta={`${card.duration ? `${card.duration} min` : ''}${card.pain_before !== null || card.pain_after !== null
                          ? `${card.duration ? ' · ' : ''}Pain ${card.pain_before ?? '—'}→${card.pain_after ?? '—'}`
                          : ''}`}
                        onClick={() => selectSession(card.id)}
                      />
                    );
                  })}
                </Stack>
              )}
            </Card>

            {session.data ? (
              <Stack gap="4">
                <Card title={session.data.date_label}>
                  <Stack gap="4">
                    <Subsection
                      title={t('physio.patients_case_detail_page.treatment')}
                      actions={!data.closed ? (
                        <Button variant="secondary" size="sm" type="button" onClick={() => { setTreatment(session.data?.treatment ?? ''); setModal('treatment'); }}>{t('physio.patients_case_detail_page.edit')}</Button>
                      ) : undefined}
                    >
                      <Text preWrap>
                        {session.data.treatment || t('physio.patients_case_detail_page.no_treatment_notes')}
                      </Text>
                    </Subsection>

                    <Subsection
                      title={t('physio.patients_case_detail_page.exercises')}
                      actions={(
                        <Cluster>
                          {session.data.exercises.length > 0 ? (
                            <Button
                              variant="secondary"
                              size="sm"
                              type="button"
                              disabled={programExporting}
                              busy={programExporting}
                              busyLabel={t('physio.case_export.queuing')}
                              onClick={() => { if (session.data?.exercises_without_dose) setModal('program-pdf'); else void exportProgram(); }}
                            >{t('physio.case_export.download_pdf')}</Button>
                          ) : null}
                          {!data.closed ? (
                            <Button variant="secondary" size="sm" type="button" onClick={() => setModal('exercise')}>{t('physio.patients_case_detail_page.add')}</Button>
                          ) : null}
                        </Cluster>
                      )}
                    >
                      {session.data.exercises.length === 0 ? (
                        <EmptyState size="compact" title={t('physio.patients_case_detail_page.no_exercises_logged')} description={t('physio.patients_case_detail_page.add_an_exercise_to_this_session')} />
                      ) : (
                        <BoxList>
                          {session.data.exercises.map((row) => (
                            <BoxRow key={row.id}>
                              {row.name}
                              {row.sets ? t('physio.patients_case_detail_page.sets_sets', { sets: row.sets }) : ''}
                              {row.reps ? t('physio.patients_case_detail_page.reps_reps', { reps: row.reps }) : ''}
                            </BoxRow>
                          ))}
                        </BoxList>
                      )}
                    </Subsection>

                    <Subsection
                      title={t('physio.patients_case_detail_page.templates')}
                      actions={!data.closed ? (
                        <Button variant="secondary" size="sm" type="button" onClick={() => setModal('template')}>{t('physio.patients_case_detail_page.assign')}</Button>
                      ) : undefined}
                    >
                      {session.data.templates.length === 0 ? (
                        <Text tone="muted">{t('physio.patients_case_detail_page.no_templates_assigned')}</Text>
                      ) : (
                        <BoxList>
                          {session.data.templates.map((row) => (
                            <BoxRow key={row.id} trailing={<Badge tone={row.filled ? 'success' : 'neutral'}>{row.filled ? t('physio.patients_case_detail_page.filled') : t('physio.patients_case_detail_page.pending')}</Badge>}>
                              {row.name}
                            </BoxRow>
                          ))}
                        </BoxList>
                      )}
                    </Subsection>

                    <Subsection
                      title={t('physio.patients_case_detail_page.payment')}
                      actions={!data.closed ? (
                        <Button
                          variant="secondary"
                          size="sm"
                          type="button"
                          onClick={() => {
                            setAmount('');
                            setPayDate(session.data?.date ?? '');
                            setModal('payment');
                          }}
                        >{t('physio.patients_case_detail_page.record')}</Button>
                      ) : undefined}
                    >
                      <Text>
                        {session.data.payment.total} · {session.data.payment.count}{t('physio.patients_case_detail_page.payment_2')}{session.data.payment.count === 1 ? '' : 's'}
                      </Text>
                    </Subsection>

                    {!data.closed ? (
                      <Button
                        variant="danger"
                        type="button"
                        onClick={() => {
                          setDeleteText('');
                          setModal('delete-session');
                        }}
                      >{t('physio.patients_case_detail_page.delete_session')}</Button>
                    ) : null}
                  </Stack>
                </Card>
              </Stack>
            ) : data.sessions.length > 0 ? (
              <Card>
                <Text tone="muted">{t('physio.patients_case_detail_page.select_a_session_to_view_treatment_exercises')}</Text>
              </Card>
            ) : null}
          </div>
        ) : null}

        {tab === 'assessments' ? (
          <div>
            <Card
              title={t('physio.patients_case_detail_page.assessments')}
              actions={
                !data.closed ? (
                  <Button variant="secondary" type="button" onClick={() => setModal('case-template')}>{t('physio.patients_case_detail_page.assign_template')}</Button>
                ) : undefined
              }
            >
              {data.assessments.length === 0 ? (
                <EmptyState title={t('physio.patients_case_detail_page.no_assessments_yet')} description={t('physio.patients_case_detail_page.assign_a_case_template_to_start_an')} size="compact" />
              ) : (
                <BoxList>
                  {data.assessments.map((row) => (
                    <BoxRow key={row.id} trailing={<Badge tone={row.filled ? 'success' : 'neutral'}>{row.filled ? t('physio.patients_case_detail_page.done') : t('physio.patients_case_detail_page.pending')}</Badge>}>
                      {row.name}
                    </BoxRow>
                  ))}
                </BoxList>
              )}
            </Card>
          </div>
        ) : null}
        </Tabs>
      </Stack>

      <FormModal title={t('physio.patients_case_detail_page.add_session')} open={modal === 'session'} dialogId="add-session" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Grid>
            <Field id="session-date" label={t('physio.patients_case_detail_page.date')} error={errors.sessionForm_date}>
              <DatePicker id="session-date" value={sessionForm.date} onChange={(value) => setSessionForm({ ...sessionForm, date: value })} />
            </Field>
            <Field id="session-duration" label={t('physio.patients_case_detail_page.duration_minutes')}>
              <Input id="session-duration" value={sessionForm.duration} onChange={(event) => setSessionForm({ ...sessionForm, duration: event.target.value })} />
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions`, body: { sessionForm_date: sessionForm.date, sessionForm_duration: sessionForm.duration === '' ? null : Number(sessionForm.duration), sessionForm_pain_before: Number(sessionForm.pain_before), sessionForm_pain_after: Number(sessionForm.pain_after), sessionForm_notes: sessionForm.notes } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_session')}</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.case_info')} open={modal === 'info'} dialogId="edit-case" locked={mutate.isPending} onClose={() => setModal(null)} size="wide">
        <Stack gap="4">
          <Grid>
            <Field id="case-diagnose" label={t('physio.patients_case_detail_page.diagnosis')} full>
              <Input id="case-diagnose" value={info.diagnose} onChange={(event) => setInfo({ ...info, diagnose: event.target.value })} />
            </Field>
            <Field id="case-type" label={t('physio.patients_case_detail_page.case_type')}>
              <Input id="case-type" value={info.injury_type} suggestions={suggestions?.injury_types} onChange={(event) => setInfo({ ...info, injury_type: event.target.value })} />
            </Field>
            <Field id="case-cause" label={t('physio.patients_case_detail_page.cause')}>
              <Input id="case-cause" value={info.cause} suggestions={suggestions?.causes} onChange={(event) => setInfo({ ...info, cause: event.target.value })} />
            </Field>
            <Field id="case-status" label={t('physio.patients_case_detail_page.status')}>
              <Select id="case-status" value={info.status} onChange={(event) => setInfo({ ...info, status: event.target.value })}>
                <option value="active">{t('physio.patients_case_detail_page.active')}</option>
                <option value="on_hold">{t('physio.patients_case_detail_page.on_hold')}</option>
              </Select>
            </Field>
            <Field id="case-severity" label={t('physio.patients_case_detail_page.severity')}>
              <Select id="case-severity" value={info.severity} onChange={(event) => setInfo({ ...info, severity: event.target.value })}>
                <option value="">—</option>
                <option value="mild">{t('physio.patients_case_detail_page.mild')}</option>
                <option value="moderate">{t('physio.patients_case_detail_page.moderate')}</option>
                <option value="severe">{t('physio.patients_case_detail_page.severe')}</option>
              </Select>
            </Field>
            <Field id="case-body-area" label={t('physio.patients_case_detail_page.body_area')} error={errors.caseEdit_body_area} full>
              <Select id="case-body-area" value={info.body_area} onChange={(event) => setInfo({ ...info, body_area: event.target.value })}>
                {data.body_areas.map((area) => <option key={area} value={area}>{area}</option>)}
              </Select>
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/info`, body: { caseEdit_diagnose: info.diagnose, caseEdit_injury_type: info.injury_type, caseEdit_cause: info.cause, caseEdit_status: info.status, caseEdit_severity: info.severity || null, caseEdit_body_area: info.body_area, caseEdit_notes: data.notes, caseEdit_discharge_summary: data.discharge_summary } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_changes')}</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <TextModal title={t('physio.patients_case_detail_page.notes')} open={modal === 'notes'} value={notes} error={errors.caseFieldEdit_notes} busy={mutate.isPending} onChange={setNotes} onClose={() => setModal(null)} onSave={() => mutate.mutate({ method: 'put', path: `${base()}/notes`, body: { caseFieldEdit_notes: notes } })} />
      <FormModal title={t('physio.patients_case_detail_page.referral')} open={modal === 'referral'} dialogId="referral" locked={mutate.isPending} onClose={() => setModal(null)} size="wide">
        <Stack gap="4">
          <Grid>
            <Field id="referral-by" label={t('physio.patients_case_detail_page.referred_by')}>
              <Input id="referral-by" value={referral.reffered_by} onChange={(event) => setReferral({ ...referral, reffered_by: event.target.value })} />
            </Field>
            <Field id="referral-date" label={t('physio.patients_case_detail_page.date_of_referral')}>
              <DatePicker id="referral-date" value={referral.referred_date} onChange={(value) => setReferral({ ...referral, referred_date: value })} />
            </Field>
            <Field id="referral-note" label={t('physio.patients_case_detail_page.chief_complaint')} full>
              <Textarea id="referral-note" value={referral.note} onChange={(event) => setReferral({ ...referral, note: event.target.value })} />
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/referral`, body: { caseReferralEdit_reffered_by: referral.reffered_by, caseReferralEdit_referred_date: referral.referred_date, caseReferralEdit_note: referral.note, caseReferralEdit_pmh: referral.pmh, caseReferralEdit_family_history: referral.family_history, caseReferralEdit_general_health_status: referral.general_health_status, caseReferralEdit_referral_medication: referral.referral_medication, caseReferralEdit_diagnosis: referral.diagnosis } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_changes')}</Button>
          </Cluster>
        </Stack>
      </FormModal>
      <FormModal title={t('physio.patients_case_detail_page.activities')} open={modal === 'activities'} dialogId="activities" locked={mutate.isPending} onClose={() => setModal(null)} size="wide">
        <Stack gap="4">
          <Grid>
            <Field id="act-personal" label={t('physio.patients_case_detail_page.personal_activities')} full>
              <Textarea id="act-personal" value={activities.personal} onChange={(event) => setActivities({ ...activities, personal: event.target.value })} />
            </Field>
            <Field id="act-work" label={t('physio.patients_case_detail_page.work_activities')} full>
              <Textarea id="act-work" value={activities.work} onChange={(event) => setActivities({ ...activities, work: event.target.value })} />
            </Field>
            <Field id="act-leisure" label={t('physio.patients_case_detail_page.leisure_activities')} full>
              <Textarea id="act-leisure" value={activities.leisure} onChange={(event) => setActivities({ ...activities, leisure: event.target.value })} />
            </Field>
            <Field id="act-devices" label={t('physio.patients_case_detail_page.devices')} full>
              <Textarea id="act-devices" value={activities.devices} onChange={(event) => setActivities({ ...activities, devices: event.target.value })} />
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/activities`, body: { caseActivitiesEdit_activities_personal: activities.personal, caseActivitiesEdit_activities_work: activities.work, caseActivitiesEdit_activities_leisure: activities.leisure, caseActivitiesEdit_activities_devices: activities.devices } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_changes')}</Button>
          </Cluster>
        </Stack>
      </FormModal>
      <TextModal title={t('physio.patients_case_detail_page.discharge_summary')} open={modal === 'discharge'} value={discharge} error={errors.caseFieldEdit_discharge_summary} busy={mutate.isPending} onChange={setDischarge} onClose={() => setModal(null)} onSave={() => mutate.mutate({ method: 'put', path: `${base()}/discharge`, body: { caseFieldEdit_discharge_summary: discharge } })} />

      <FormModal title={t('physio.patients_case_detail_page.pain_map_2')} subtitle={t('physio.patients_case_detail_page.case_info_2')} open={modal === 'pain'} dialogId="pain-map" size="wide" locked={mutate.isPending} onClose={() => setModal(null)} dirty={!data.closed && JSON.stringify(points) !== JSON.stringify(data.pain_points)}>
        {data.closed ? <Text>{t('physio.patients_case_detail_page.this_case_is_closed_the_pain_map_is_read')}</Text> : (
          <SegmentedControl
            label={t('physio.patients_case_detail_page.severity')}
            value={severity}
            onChange={setSeverity}
            options={['mild', 'moderate', 'severe'].map((level) => ({ value: level, label: t(`physio.patients_case_detail_page.${level}`) }))}
          />
        )}
        <PainMapImage
          variant="full"
          points={points}
          alt={t('physio.patients_case_detail_page.pain_map_body_chart')}
          onPlace={data.closed ? undefined : (x, y) => setPoints((current) => [...current, { x, y, severity }])}
        />
        <Cluster>
          <Text tone="muted">{points.length}{t('physio.patients_case_detail_page.points')}</Text>
          {!data.closed ? (
            <>
              <Button variant="secondary" type="button" onClick={() => setPoints((current) => current.slice(0, -1))}>{t('physio.patients_case_detail_page.undo')}</Button>
              <Button variant="secondary" type="button" onClick={() => setPoints([])}>{t('physio.patients_case_detail_page.clear')}</Button>
              <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/pain-map`, body: { points } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_pain_map')}</Button>
            </>
          ) : null}
        </Cluster>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.treatment')} open={modal === 'treatment'} dialogId="treatment" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Field id="session-treatment" label={t('physio.patients_case_detail_page.treatment_notes')} error={errors.sessionTreatmentDraft}>
            <Textarea id="session-treatment" value={treatment} onChange={(event) => setTreatment(event.target.value)} />
          </Field>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending || sessionId === ''} onClick={() => mutate.mutate({ method: 'put', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/treatment`, body: { sessionTreatmentDraft: treatment } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_treatment')}</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.add_exercise')} open={modal === 'exercise'} dialogId="add-exercise" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          {exercises.data?.data.length ? (
            <Field id="select-exercise" label={t('physio.patients_case_detail_page.exercise')} error={errors.exerciseForm_exercise_id}>
              <Select id="select-exercise" value={exerciseId} onChange={(event) => setExerciseId(event.target.value)}>
                <option value="">{t('physio.patients_case_detail_page.select_an_exercise')}</option>
                {exercises.data.data.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
              </Select>
            </Field>
          ) : <Text tone="muted">{t('physio.patients_case_detail_page.no_active_exercises')}</Text>}
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending || exerciseId === ''} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/exercises`, body: { exerciseForm_exercise_id: exerciseId } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.adding')}>{t('physio.patients_case_detail_page.add_exercise')}</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.record_payment')} open={modal === 'payment'} dialogId="session-payment" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Grid>
            <Field id="payment-amount" label={t('physio.patients_case_detail_page.amount')} error={errors['paymentForm.amount']}>
              <Input id="payment-amount" value={amount} onChange={(event) => setAmount(event.target.value)} />
            </Field>
            <Field id="payment-date" label={t('physio.patients_case_detail_page.payment_date')}>
              <DatePicker id="payment-date" value={payDate} onChange={(value) => setPayDate(value)} />
            </Field>
          </Grid>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/sessions/${encodeURIComponent(sessionId)}/payment`, body: { paymentForm: { amount, transactionDate: payDate } } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.recording')}>{t('physio.patients_case_detail_page.record_payment')}</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.assign_template')} open={modal === 'template' || modal === 'case-template'} dialogId="assign-template" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Field id="select-template" label={t('physio.patients_case_detail_page.template')}>
            <Select id="select-template" value={templateId} onChange={(event) => setTemplateId(event.target.value)}>
              <option value="">{t('physio.patients_case_detail_page.select_a_template')}</option>
              {data.assignable_templates.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
            </Select>
          </Field>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending || templateId === ''} onClick={() => mutate.mutate({ method: 'post', path: modal === 'template' ? `${base()}/sessions/${encodeURIComponent(sessionId)}/templates` : `${base()}/templates`, body: { template_id: templateId } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.assigning')}>{t('physio.patients_case_detail_page.assign')}</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.close_case')} open={modal === 'close'} dialogId="close-case" locked={mutate.isPending} onClose={() => setModal(null)}>
        <Stack gap="4">
          <Field id="close-end-date" label={t('physio.patients_case_detail_page.end_date')} error={errors.closeCaseForm_end_date}>
            <DatePicker id="close-end-date" value={endDate} onChange={(value) => setEndDate(value)} />
          </Field>
          <Cluster>
            <Button variant="primary" type="button" disabled={mutate.isPending} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/close`, body: { closeCaseForm_end_date: endDate } })} busy={mutate.isPending} busyLabel={t('physio.patients_case_detail_page.closing')}>{t('physio.patients_case_detail_page.close_case')}</Button>
          </Cluster>
        </Stack>
      </FormModal>

      <ConfirmModal title={t('physio.patients_case_detail_page.delete_case_2')} open={modal === 'delete'} dialogId="delete-case" locked={mutate.isPending} onClose={() => setModal(null)}  onConfirm={() => mutate.mutate({ method: 'delete', path: base(), body: { confirm: deleteText } })} confirmDisabled={deleteText !== 'DELETE' || mutate.isPending} variant="danger">
        <p>{t('physio.patients_case_detail_page.type_delete_to_remove_this_case')}</p>
        <Input aria-label={t('physio.patients_case_detail_page.type_delete')} value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>
      <ConfirmModal title={t('physio.patients_case_detail_page.delete_session_2')} open={modal === 'delete-session'} dialogId="delete-session" locked={mutate.isPending} onClose={() => setModal(null)}  onConfirm={() => mutate.mutate({ method: 'delete', path: `${base()}/sessions/${encodeURIComponent(sessionId)}`, body: { confirm: deleteText } })} confirmDisabled={deleteText !== 'DELETE' || mutate.isPending} variant="danger">
        <p>{t('physio.patients_case_detail_page.type_delete_to_remove_this_session')}</p>
        <Input aria-label={t('physio.patients_case_detail_page.type_delete')} value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>

      <FormModal title={t('physio.patients_case_detail_page.case_brief')} subtitle={data.usage.enabled ? `${data.usage.used} of ${data.usage.limit}` : t('physio.patients_case_detail_page.not_enabled')} open={briefOpen} dialogId="case-brief" size="wide" locked={mutate.isPending} onClose={() => setBriefOpen(false)}>
        <Meter value={data.usage.percent} label={t('physio.patients_case_detail_page.case_brief_usage')} valueText={`${data.usage.used} of ${data.usage.limit}`} />
        <Tabs
          label={t('physio.patients_case_detail_page.case_brief')}
          value={briefTab}
          onChange={(id) => setBriefTab(id as 'brief' | 'diff' | 'history')}
          tabs={[
            { id: 'brief', label: t('physio.case_brief_history.tab_brief') },
            { id: 'diff', label: t('physio.case_brief_history.tab_diff') },
            { id: 'history', label: t('physio.case_brief_history.tab_history'), hint: brief.data?.history.length ? String(brief.data.history.length) : undefined },
          ]}
        >
          {briefTab === 'brief' ? (
            <>
              {brief.data?.failed_message ? <p role="alert">{brief.data.failed_message}</p> : null}
              {(brief.data?.sections_en ?? []).map((section, index) => (
                <article key={`${section.heading ?? 'section'}-${index}`}>
                  {section.heading ? <h3>{section.heading}</h3> : null}
                  {section.body ? <p>{section.body}</p> : null}
                </article>
              ))}
              <Button variant="primary" type="button" disabled={mutate.isPending || brief.data?.can_generate === false} onClick={() => mutate.mutate({ method: 'post', path: `${base()}/brief` })} busy={mutate.isPending} busyLabel={brief.data?.generate_busy_label ?? t('physio.patients_case_detail_page.starting')}>{brief.data?.generate_label ?? t('physio.patients_case_detail_page.start')}</Button>
            </>
          ) : null}
          {briefTab === 'diff' ? <BriefDiff patientId={patientId} caseId={caseId} /> : null}
          {briefTab === 'history' ? <BriefHistory patientId={patientId} caseId={caseId} items={brief.data?.history ?? []} /> : null}
        </Tabs>
      </FormModal>

      <ConfirmModal
        title={t('physio.case_export.program_title')}
        dialogId="program-pdf-confirm"
        open={modal === 'program-pdf'}
        locked={programExporting}
        onClose={() => setModal(null)}
        onConfirm={() => void exportProgram()}
        confirmLabel={t('physio.case_export.download')}
        busy={programExporting}
        busyLabel={t('physio.case_export.queuing')}
      >
        <p>{tChoice('physio.case_export.program_body', session.data?.exercises_without_dose ?? 0, { count: session.data?.exercises_without_dose ?? 0 })}</p>
      </ConfirmModal>

    </Page>
  );
}


function BlockCard({ title, text, empty, onEdit }: { title: string; text: string | null; empty: string; onEdit?: () => void }) {
  return (
    <Card
      title={title}
      actions={onEdit ? <Button variant="secondary" size="sm" type="button" onClick={onEdit}>{t('physio.patients_case_detail_page.edit')}</Button> : undefined}
    >
      {text ? <Text preWrap>{text}</Text> : <Text tone="muted">{empty}</Text>}
    </Card>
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
        {error ? <Text role="alert" tone="danger">{error}</Text> : null}
        <Button variant="primary" type="button" disabled={busy} onClick={onSave} busy={busy} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_changes')}</Button>
      </Stack>
    </FormModal>
  );
}
